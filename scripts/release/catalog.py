#!/usr/bin/env python3
"""Build the directory catalog only from public, checksum-verified release assets."""
import argparse
import copy
import hashlib
import importlib.util
import json
from pathlib import Path
import re
import subprocess
import tempfile
import xml.etree.ElementTree as ET

REPO = "rgruenewald/glpi-superpowers"
BASE = "https://github.com/" + REPO
SEMVER = r"[0-9]+\.[0-9]+\.[0-9]+"
# Immutable release XML may use either former repository name.
LEGACY_BASES = (
    "https://github.com/rgruenewald/glpi-ticket-email-client",
    "https://github.com/rgruenewald/glpi-plugins",
)
ROOT = Path(__file__).resolve().parents[2]
# Reuse the package builder's compatibility rules instead of duplicating them.
_release_spec = importlib.util.spec_from_file_location("ticketmailer_release", Path(__file__).resolve().with_name("release.py"))
release_module = importlib.util.module_from_spec(_release_spec)
_release_spec.loader.exec_module(release_module)


def compatibility(entry, tag):
    """Normalize published compatibility to the directory's scalar field.

    Immutable older assets still carry nested <min>/<max>, which the directory
    imports as empty text. Such entries are rewritten to the equivalent scalar
    range and keep their published GLPI lines.
    """
    node = entry.find("compatibility")
    if node is None:
        raise ValueError("Missing release compatibility: " + tag)
    if node.attrib:
        raise ValueError("Invalid release compatibility (unexpected attributes): " + tag)
    children = list(node)
    text = (node.text or "").strip()
    try:
        if children:
            if text or [child.tag for child in children] != ["min", "max"] or any(child.attrib for child in children):
                raise ValueError("Unexpected nested compatibility")
            return release_module.directory_compatibility((children[0].text or "").strip(), (children[1].text or "").strip())
        return release_module.compatibility_text(text)
    except ValueError as error:
        raise ValueError("Invalid release compatibility (" + str(error) + "): " + tag)


def assemble(releases, assets):
    """assets(tag) returns the three published asset bodies; never use working-tree metadata."""
    entries = {}
    catalog = None
    for release in releases:
        if release["draft"] or release["prerelease"]:
            continue
        tag = release["tag_name"]
        if not re.fullmatch("v" + SEMVER, tag):
            continue
        version = tag[1:]
        archive = "ticketmailer-" + version + ".tar.gz"
        bodies = assets(tag)
        checksums = {}
        for line in bodies["SHA256SUMS"].decode().splitlines():
            match = re.fullmatch(r"([a-f0-9]{64})  ([^/\s]+)", line)
            if not match or match[2] in checksums:
                raise ValueError("Invalid release checksums: " + tag)
            checksums[match[2]] = match[1]
        for name in (archive, "ticketmailer.xml"):
            if hashlib.sha256(bodies[name]).hexdigest() != checksums.get(name):
                raise ValueError("Release checksum mismatch: " + tag)
        root = ET.fromstring(bodies["ticketmailer.xml"])
        versions = root.findall("versions/version")
        if root.tag != "root" or root.findtext("key") != "ticketmailer" or len(versions) != 1:
            raise ValueError("Unexpected release catalog: " + tag)
        entry = versions[0]
        asset = "/releases/download/" + tag + "/" + archive
        allowed_urls = {base + asset for base in (BASE, *LEGACY_BASES)}
        if entry.findtext("num") != version or entry.findtext("download_url") not in allowed_urls:
            raise ValueError("Release identity mismatch: " + tag)
        entry.find("download_url").text = BASE + asset
        bounds = compatibility(entry, tag)
        entry.find("compatibility").clear()
        entry.find("compatibility").text = bounds
        license_text = root.findtext("license") or entry.findtext("license")
        if not license_text or version in entries:
            raise ValueError("Missing license or duplicate version: " + tag)
        entries[version] = copy.deepcopy(entry)
        for license_node in entries[version].findall("license"):
            entries[version].remove(license_node)
        # GitHub returns newest releases first. Preserve their published plugin metadata.
        if catalog is None:
            catalog = copy.deepcopy(root)
            if catalog.find("license") is None:
                ET.SubElement(catalog, "license").text = license_text
            if catalog.find("tags") is None:
                tags = ET.SubElement(ET.SubElement(catalog, "tags"), "en")
                for tag_text in ("email", "ticket", "SMTP"):
                    ET.SubElement(tags, "tag").text = tag_text
    if catalog is None:
        raise ValueError("No published stable releases")
    # Directory presentation follows the current repository layout, not old raw URLs.
    logo = catalog.find("logo")
    if logo is None:
        logo = ET.Element("logo")
        state = catalog.find("state")
        catalog.insert(list(catalog).index(state) + 1 if state is not None else 0, logo)
    logo.text = release_module.LOGO_URL
    for field, url in (("readme", release_module.RAW_PLUGIN + "/README.md"),
                       ("homepage", BASE), ("issues", BASE + "/issues"), ("download", BASE + "/releases")):
        node = catalog.find(field)
        if node is not None:
            node.text = url
    # Older immutable releases used a language attribute. The Directory expects
    # language child elements; normalize only the copied catalog presentation.
    for field in ("short", "long"):
        description = catalog.find("description/" + field)
        if description is None:
            raise ValueError("Missing catalog description: " + field)
        if not list(description) and description.get("lang") and description.text:
            language = description.attrib.pop("lang")
            content = description.text
            description.text = None
            ET.SubElement(description, language).text = content
        if not any(child.text and child.text.strip() for child in description):
            raise ValueError("Missing translated catalog description: " + field)
    versions = catalog.find("versions")
    versions.clear()
    for version in sorted(entries, key=lambda v: tuple(map(int, v.split("."))), reverse=True):
        versions.append(entries[version])
    ET.indent(catalog)
    return ET.tostring(catalog, encoding="utf-8", xml_declaration=True) + b"\n"


def refresh(output=None):
    pages = subprocess.check_output(["gh", "api", "--paginate", "--slurp", "repos/" + REPO + "/releases"], text=True)
    releases = [release for page in json.loads(pages) for release in page]

    def download(tag):
        with tempfile.TemporaryDirectory() as directory:
            names = ["SHA256SUMS", "ticketmailer.xml", "ticketmailer-" + tag[1:] + ".tar.gz"]
            command = ["gh", "release", "download", tag, "--repo", REPO, "--dir", directory]
            for name in names:
                command.extend(["--pattern", name])
            subprocess.run(command, check=True)
            return {name: (Path(directory) / name).read_bytes() for name in names}

    content = assemble(releases, download)
    # No partial catalog if any release is missing or invalid.
    targets = [output] if output is not None else [ROOT / "catalog/ticketmailer.xml", ROOT / "ticketmailer.xml"]
    for target in targets:
        target.parent.mkdir(parents=True, exist_ok=True)
        temporary = target.with_suffix(target.suffix + ".tmp")
        temporary.write_bytes(content)
        temporary.replace(target)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, help="write one preview instead of both repository catalogs")
    args = parser.parse_args()
    refresh(args.output)
