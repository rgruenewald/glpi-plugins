#!/usr/bin/env python3
"""Offline, deterministic GLPI package and catalog builder. Python 3.11+."""
import argparse
from datetime import datetime, timezone
import gzip
import hashlib
import io
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[2]
REPOSITORY = "https://github.com/rgruenewald/glpi-superpowers"
PLUGIN = "plugins/superpowers"
RAW_PLUGIN = "https://raw.githubusercontent.com/rgruenewald/glpi-superpowers/main/" + PLUGIN
LOGO_URL = RAW_PLUGIN + "/public/img/logo.png"
PACKAGE_PATHS = ("setup.php", "hook.php", "src", "bin/migrate.php", "inc", "front", "ajax", "templates", "locales", "public", "sql", "README.md", "composer.json")
SHARED_PATHS = ("LICENSE", "SECURITY.md")
SEMVER = r"[0-9]+\.[0-9]+\.[0-9]+"
# One Composer-style range term as used in the GLPI directory compatibility field.
COMPATIBILITY_TERM = re.compile(r"~[0-9]+\.[0-9]+(?:\.[0-9]+)?")


def glpi_version(value, label):
    if not re.fullmatch(SEMVER, value):
        raise ValueError("Missing or invalid GLPI " + label + " version: " + repr(value))
    return tuple(map(int, value.split(".")))


def directory_compatibility(min_glpi, max_glpi):
    """Scalar GLPI directory compatibility for the setup.php GLPI bounds.

    The directory imports nested <compatibility><min>/<max> as empty text, so the
    published field must stay one scalar string such as "~11.0.0 || ~12.0.0".
    Tilde ranges describe GLPI release lines: "~11.0.0" is >= 11.0.0 < 11.1.0 and
    "~11.0" is >= 11.0 < 12.0. The 99 bounds used in setup.php mark the end of a
    patch, minor or major line. A range that cannot be stated without widening or
    narrowing the advertised support fails instead of being approximated.
    """
    low = glpi_version(min_glpi, "minimum")
    high = glpi_version(max_glpi, "maximum")
    if low > high:
        raise ValueError("Invalid GLPI compatibility range")
    if low[0] == high[0]:
        if high[1] == 99 and high[2] == 99 and low[2] == 0:
            # Through the end of the major line, starting at a minor line start.
            # A 99 minor with a lower patch bound does not prove the whole line.
            return "~" + str(low[0]) + "." + str(low[1])
        if high[1] == low[1] and high[2] == 99:
            return "~" + min_glpi
        raise ValueError("GLPI range is not a whole patch or minor line: " + min_glpi + " .. " + max_glpi)
    if low[1] == 99 or low[2] != 0 or high[2] != 99:
        raise ValueError("GLPI range is not a whole release line: " + min_glpi + " .. " + max_glpi)
    # One advertised line per endpoint major. Intermediate majors stay unclaimed,
    # because setup.php bounds alone do not prove support for them.
    upper = "~%d.0" % high[0] if high[1] == 99 else "~%d.%d.0" % (high[0], high[1])
    return "~" + min_glpi + " || " + upper


def compatibility_text(text):
    """Canonical form of a published scalar compatibility string."""
    terms = [term.strip() for term in text.split("||")]
    if not terms or not all(COMPATIBILITY_TERM.fullmatch(term) for term in terms) or len(set(terms)) != len(terms):
        raise ValueError("Invalid GLPI compatibility: " + repr(text))
    return " || ".join(terms)


def check(root=ROOT, tag=None):
    plugin = root / PLUGIN
    version = (plugin / "VERSION").read_text().strip()
    if not re.fullmatch(SEMVER, version):
        raise ValueError("Only stable X.Y.Z releases are supported")
    setup = (plugin / "setup.php").read_text()
    if "function plugin_version_superpowers(" not in setup:
        raise ValueError("Wrong plugin identity")
    meta = {"version": version}
    for key, constant in (("version", "VERSION"), ("min_glpi", "MIN_GLPI"), ("max_glpi", "MAX_GLPI")):
        match = re.search(r"define\('PLUGIN_SUPERPOWERS_" + constant + r"', '([^']+)'\)", setup)
        if not match or not re.fullmatch(SEMVER, match[1]):
            raise ValueError("Missing or invalid plugin constant: " + constant)
        if key == "version" and match[1] != version:
            raise ValueError("VERSION and setup.php disagree")
        meta[key] = match[1]
    meta["compatibility"] = directory_compatibility(meta["min_glpi"], meta["max_glpi"])
    manifest = json.loads((root / ".release-please-manifest.json").read_text())
    if manifest != {PLUGIN: version}:
        raise ValueError("Release Please manifest and VERSION disagree")
    if tag is not None and tag != "v" + version:
        raise ValueError("Tag must match v" + version)
    composer = plugin / "composer.json"
    if composer.exists() and any(not (name == "php" or name.startswith("ext-")) for name in json.loads(composer.read_text()).get("require", {})):
        raise ValueError("Runtime Composer dependencies require an explicit packaging design")
    packaged = package_files(root)
    required = {"src/Modules.php", "src/LegacyMigration.php", "public/css/superpowers.css",
                "locales/superpowers.pot", "locales/superpowers.de.po", "locales/superpowers.en.po",
                "locales/superpowers.de.mo", "locales/superpowers.en.mo"}
    if missing := required - packaged.keys():
        raise ValueError("Missing runtime files: " + ", ".join(sorted(missing)))
    return meta


def files(root, paths):
    if root.is_symlink():
        raise ValueError("Symlinked package root: " + str(root))
    result = []
    for name in paths:
        path = root / name
        if not path.exists() or path.is_symlink() or path.parent.is_symlink():
            raise ValueError("Missing or symlinked package path: " + name)
        candidates = [path] if path.is_file() else sorted(path.rglob("*"))
        for item in candidates:
            if item.is_symlink() or not (item.is_dir() or item.is_file()):
                raise ValueError("Unsafe runtime path: " + str(item))
            if item.is_file():
                result.append(item.relative_to(root).as_posix())
    return sorted(result)


def package_files(root, plugin_path=PLUGIN, paths=PACKAGE_PATHS, shared=SHARED_PATHS):
    """Map archive-relative paths to plugin sources and shared notices."""
    plugin = root / plugin_path
    if plugin.parent.is_symlink():
        raise ValueError("Symlinked plugins directory")
    entries = {name: plugin / name for name in files(plugin, paths)}
    entries.update({name: root / name for name in files(root, shared)})
    return entries


def catalog(meta):
    root = ET.Element("root")
    def add(parent, key, value, **attrs):
        element = ET.SubElement(parent, key, attrs)
        element.text = value
        return element
    add(root, "name", "GLPI Superpowers")
    add(root, "key", "superpowers")
    add(root, "state", "stable")
    add(root, "logo", LOGO_URL)
    desc = ET.SubElement(root, "description")
    add(ET.SubElement(desc, "short"), "en", "Optional ticket mail, workspace, agent notifications and knowledge base features.")
    add(ET.SubElement(desc, "long"), "en", "Enable modules individually for audited ticket emails via GLPI SMTP, ticket workspace customization, queued agent notifications and a simpler knowledge base reading view. All modules are off by default.")
    langs = ET.SubElement(root, "langs")
    for lang in ("en_GB", "de_DE"):
        add(langs, "lang", lang)
    for key, url in (("homepage", REPOSITORY), ("download", REPOSITORY + "/releases"), ("issues", REPOSITORY + "/issues"), ("readme", RAW_PLUGIN + "/README.md")):
        add(root, key, url)
    add(ET.SubElement(root, "authors"), "author", "Ronny Gruenewald")
    version = ET.SubElement(ET.SubElement(root, "versions"), "version")
    add(version, "num", meta["version"])
    # A scalar field only: the directory imports nested min/max children as empty text.
    add(version, "compatibility", meta["compatibility"])
    add(version, "download_url", REPOSITORY + "/releases/download/v" + meta["version"] + "/superpowers-" + meta["version"] + ".tar.gz")
    add(root, "license", "GPL v3+")
    tags = ET.SubElement(ET.SubElement(root, "tags"), "en")
    for tag in ("email", "ticket", "SMTP"):
        add(tags, "tag", tag)
    ET.indent(root)
    return ET.tostring(root, encoding="utf-8", xml_declaration=True) + b"\n"


def sbom(root, meta, epoch):
    """SPDX 2.3 runtime file inventory, not a scan of GLPI or dev packages."""
    inventory = []
    relationships = [{"spdxElementId": "SPDXRef-DOCUMENT", "relationshipType": "DESCRIBES", "relatedSpdxElement": "SPDXRef-superpowers"}]
    # The creation timestamp is part of the document identity, too.
    digest = hashlib.sha256(str(epoch).encode())
    for index, (name, source) in enumerate(sorted(package_files(root).items())):
        checksum = hashlib.sha256(source.read_bytes()).hexdigest()
        digest.update((name + "\0" + checksum + "\n").encode())
        identifier = "SPDXRef-File-" + str(index)
        inventory.append({"SPDXID": identifier, "fileName": "./superpowers/" + name,
                          "checksums": [{"algorithm": "SHA256", "checksumValue": checksum}],
                          "licenseConcluded": "NOASSERTION", "copyrightText": "NOASSERTION"})
        relationships.append({"spdxElementId": "SPDXRef-superpowers", "relationshipType": "CONTAINS", "relatedSpdxElement": identifier})
    document = {
        "spdxVersion": "SPDX-2.3", "dataLicense": "CC0-1.0", "SPDXID": "SPDXRef-DOCUMENT",
        "name": "superpowers-" + meta["version"],
        "documentNamespace": REPOSITORY + "/spdx/" + meta["version"] + "/" + digest.hexdigest(),
        "creationInfo": {"creators": ["Tool: superpowers-release.py"],
                         "created": datetime.fromtimestamp(epoch, timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")},
        "packages": [{"SPDXID": "SPDXRef-superpowers", "name": "superpowers", "versionInfo": meta["version"],
                      "downloadLocation": REPOSITORY + "/releases/download/v" + meta["version"] + "/superpowers-" + meta["version"] + ".tar.gz",
                      "filesAnalyzed": False, "licenseDeclared": "GPL-3.0-or-later", "licenseConcluded": "NOASSERTION",
                      "copyrightText": "NOASSERTION"}],
        "files": inventory, "relationships": relationships,
    }
    return (json.dumps(document, sort_keys=True, indent=2) + "\n").encode()


def write_checksums(out):
    names = sorted(p.name for p in out.iterdir() if p.is_file() and p.name != "SHA256SUMS")
    (out / "SHA256SUMS").write_text("".join(hashlib.sha256((out / n).read_bytes()).hexdigest() + "  " + n + "\n" for n in names))


def write_archive(archive, entries, epoch):
    # USTAR, sorted paths, fixed metadata, no gzip filename or wall-clock timestamp.
    with archive.open("wb") as raw, gzip.GzipFile(filename="", mode="wb", fileobj=raw, mtime=epoch, compresslevel=9) as compressed:
        with tarfile.open(fileobj=compressed, mode="w", format=tarfile.USTAR_FORMAT) as tar:
            for name, path in sorted(entries.items()):
                data = path.read_bytes()
                info = tarfile.TarInfo(name)
                info.size = len(data)
                info.mtime = epoch
                info.mode = 0o644
                info.uid = info.gid = 0
                info.uname = info.gname = ""
                tar.addfile(info, io.BytesIO(data))


def check_archive(tar, members, expected):
    if [m.name for m in members] != sorted(expected):
        raise ValueError("Unexpected, duplicate, unsorted or missing archive members")
    for member in members:
        if not member.isfile() or member.mode != 0o644 or member.uid or member.gid:
            raise ValueError("Unsafe archive entry")
        if tar.extractfile(member).read() != expected[member.name].read_bytes():
            raise ValueError("Archive content differs: " + member.name)


def prepare_output(out, version):
    out.mkdir(parents=True, exist_ok=True)
    expected = {"superpowers-" + version + ".tar.gz", "superpowers.xml", "superpowers.spdx.json", "SHA256SUMS"}
    if any(p.name not in expected or p.is_symlink() or not p.is_file() for p in out.iterdir()):
        raise ValueError("Output directory must be empty or contain only this release")


def build(root, out, epoch):
    meta = check(root)
    if epoch < 0:
        raise ValueError("SOURCE_DATE_EPOCH must be non-negative")
    prepare_output(out, meta["version"])
    archive = out / ("superpowers-" + meta["version"] + ".tar.gz")
    write_archive(archive, {"superpowers/" + n: source for n, source in package_files(root).items()}, epoch)
    (out / "superpowers.xml").write_bytes(catalog(meta))
    (out / "superpowers.spdx.json").write_bytes(sbom(root, meta, epoch))
    write_checksums(out)
    verify(root, out)
    return archive


def verify(root, out):
    meta = check(root)
    archive = out / ("superpowers-" + meta["version"] + ".tar.gz")
    expected_names = {archive.name, "superpowers.xml", "superpowers.spdx.json", "SHA256SUMS"}
    if {p.name for p in out.iterdir()} != expected_names:
        raise ValueError("Unexpected or missing release assets")
    checksums = "".join(hashlib.sha256((out / n).read_bytes()).hexdigest() + "  " + n + "\n" for n in sorted(expected_names - {"SHA256SUMS"}))
    if (out / "SHA256SUMS").read_text() != checksums:
        raise ValueError("Release checksum mismatch")
    if (out / "superpowers.xml").read_bytes() != catalog(meta):
        raise ValueError("Catalog differs from current release metadata")
    expected = {"superpowers/" + n: source for n, source in package_files(root).items()}
    with tarfile.open(archive, "r:gz") as tar:
        members = tar.getmembers()
        if not members or (out / "superpowers.spdx.json").read_bytes() != sbom(root, meta, members[0].mtime):
            raise ValueError("SBOM differs from packaged runtime inventory")
        check_archive(tar, members, expected)
    return meta


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices=("check", "build", "verify"))
    parser.add_argument("--tag")
    parser.add_argument("--out", type=Path, default=ROOT / "dist")
    args = parser.parse_args()
    try:
        meta = check(ROOT, args.tag)
        if args.command == "build":
            epoch = os.environ.get("SOURCE_DATE_EPOCH")
            if epoch is None:
                epoch = subprocess.check_output(["git", "show", "-s", "--format=%ct", "HEAD"], cwd=ROOT, text=True).strip()
            build(ROOT, args.out, int(epoch))
        elif args.command == "verify":
            verify(ROOT, args.out)
        print(json.dumps(meta, sort_keys=True))
    except (ValueError, OSError, subprocess.CalledProcessError, tarfile.TarError) as error:
        parser.exit(1, str(error) + "\n")


if __name__ == "__main__":
    main()
