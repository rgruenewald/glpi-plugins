"""Offline coverage of the published-release-only directory catalog."""
import copy
import hashlib
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[4]
spec = importlib.util.spec_from_file_location("catalog", ROOT / "scripts/release/catalog.py")
catalog = importlib.util.module_from_spec(spec)
spec.loader.exec_module(catalog)


class CatalogTest(unittest.TestCase):
    def setUp(self):
        self.releases = [dict(tag_name="v3.2.0", draft=False, prerelease=False),
                         dict(tag_name="v3.1.0", draft=False, prerelease=False),
                         dict(tag_name="v3.0.0", draft=False, prerelease=False)]
        self.bodies = {}
        for release in self.releases:
            tag = release["tag_name"]
            # Published compatibility is fixture data, not the current catalog head.
            # Synthetic bounds exercise normalization without claiming actual GLPI 11 support.
            self.publish_legacy(tag, "11.0.0", "11.0.99" if tag == "v3.2.0" else "11.99.99")

    def document(self, version):
        """Single-release catalog asset built from the published metadata fields."""
        root = ET.fromstring(catalog.release_module.catalog({"version": version, "compatibility": "~12.0.0"}))
        root.find("versions/version/download_url").text = (catalog.BASE + "/releases/download/v" + version
                                                           + "/superpowers-" + version + ".tar.gz")
        return root

    def publish(self, tag, document):
        bodies = {"superpowers.xml": ET.tostring(document),
                  "superpowers-" + tag[1:] + ".tar.gz": b"package fixture"}
        self.bodies[tag] = bodies
        self.rehash(tag)

    def publish_legacy(self, tag, min_glpi, max_glpi):
        document = self.document(tag[1:])
        node = document.find("versions/version/compatibility")
        node.clear()
        ET.SubElement(node, "min").text = min_glpi
        ET.SubElement(node, "max").text = max_glpi
        self.publish(tag, document)

    def rehash(self, tag):
        bodies = self.bodies[tag]
        bodies["SHA256SUMS"] = "".join(hashlib.sha256(data).hexdigest() + "  " + name + "\n"
                                      for name, data in bodies.items() if name != "SHA256SUMS").encode()

    def build(self):
        return catalog.assemble(self.releases, self.bodies.__getitem__)

    def test_directory_descriptions_accept_legacy_and_language_children(self):
        for legacy in (True, False):
            with self.subTest(legacy=legacy):
                for tag, bodies in self.bodies.items():
                    root = ET.fromstring(bodies["superpowers.xml"])
                    for field in ("short", "long"):
                        node = root.find("description/" + field)
                        node.clear()
                        if legacy:
                            node.set("lang", "en")
                            node.text = field + " description"
                        else:
                            ET.SubElement(node, "en").text = field + " description"
                            ET.SubElement(node, "de").text = "Deutsche Beschreibung"
                    bodies["superpowers.xml"] = ET.tostring(root)
                    self.rehash(tag)
                original = copy.deepcopy(self.bodies)
                result = ET.fromstring(self.build())
                for field in ("short", "long"):
                    node = result.find("description/" + field)
                    self.assertEqual(node.findtext("en"), field + " description")
                    self.assertNotIn("lang", node.attrib)
                    if not legacy:
                        self.assertEqual(node.findtext("de"), "Deutsche Beschreibung")
                self.assertEqual(self.bodies, original)

    def test_extra_sbom_checksums_are_accepted_but_whitespace_names_are_not(self):
        tag = "v3.2.0"
        self.bodies[tag]["superpowers.spdx.json"] = b"SBOM fixture"
        self.rehash(tag)
        self.build()
        self.bodies[tag]["bad name.json"] = b"bad name"
        self.rehash(tag)
        with self.assertRaises(ValueError):
            self.build()

    def test_directory_license_and_required_tags(self):
        for legacy in (True, False):
            with self.subTest(legacy=legacy):
                for tag, bodies in self.bodies.items():
                    root = ET.fromstring(bodies["superpowers.xml"])
                    for node in root.findall("license"):
                        root.remove(node)
                    entry = root.find("versions/version")
                    for node in entry.findall("license"):
                        entry.remove(node)
                    ET.SubElement(entry if legacy else root, "license").text = "GPL v3+"
                    bodies["superpowers.xml"] = ET.tostring(root)
                    self.rehash(tag)
                result = ET.fromstring(self.build())
                self.assertEqual(result.findtext("license"), "GPL v3+")
                self.assertTrue(result.findall("tags/en/tag"))
                for entry in result.findall("versions/version"):
                    self.assertEqual([node.tag for node in entry],
                                     ["num", "compatibility", "download_url"])

    def test_missing_legacy_logo_gets_a_directory_logo(self):
        tag = self.releases[0]["tag_name"]
        root = ET.fromstring(self.bodies[tag]["superpowers.xml"])
        root.remove(root.find("logo"))
        self.bodies[tag]["superpowers.xml"] = ET.tostring(root)
        self.rehash(tag)
        result = ET.fromstring(self.build())
        self.assertEqual(result.findtext("logo"), catalog.release_module.LOGO_URL)
        self.assertTrue((ROOT / "plugins/superpowers/public/img/logo.png").is_file())

    def test_history_is_sorted_and_normalizes_published_compatibility(self):
        original = copy.deepcopy(self.bodies)
        self.releases.reverse()
        versions = ET.fromstring(self.build()).findall("versions/version")
        self.assertEqual([v.findtext("num") for v in versions], ["3.2.0", "3.1.0", "3.0.0"])
        # Legacy nested bounds become one scalar range and keep their GLPI lines.
        self.assertEqual([v.findtext("compatibility") for v in versions],
                         ["~11.0.0", "~11.0", "~11.0"])
        for version in versions:
            self.assertEqual(list(version.find("compatibility")), [])
        self.assertEqual(self.bodies, original)

    def test_scalar_compatibility_is_canonicalized(self):
        for text, expected in ((" ~11.0.0||~12.0.0 ", "~11.0.0 || ~12.0.0"),
                               ("~11.0.0", "~11.0.0")):
            with self.subTest(text=text):
                document = self.document("3.1.0")
                document.find("versions/version/compatibility").text = text
                self.publish("v3.1.0", document)
                versions = ET.fromstring(self.build()).findall("versions/version")
                self.assertEqual(versions[1].findtext("compatibility"), expected)

    def test_invalid_published_compatibility_is_rejected(self):
        for text in (">=11.0.0", "~11", "~11.0.0 || ~11.0.0", ""):
            with self.subTest(text=text):
                document = self.document("3.1.0")
                document.find("versions/version/compatibility").text = text
                self.publish("v3.1.0", document)
                with self.assertRaises(ValueError):
                    self.build()
        for min_glpi, max_glpi in (("12.0.0", "11.0.0"), ("11.0.0", "12.0.50")):
            with self.subTest(min_glpi=min_glpi, max_glpi=max_glpi):
                self.publish_legacy("v3.1.0", min_glpi, max_glpi)
                with self.assertRaises(ValueError):
                    self.build()

    def test_frozen_ticketmailer_history_is_unchanged_and_not_downloaded(self):
        target = ROOT / "catalog/ticketmailer.xml"
        self.assertEqual(target.read_bytes(), (ROOT / "ticketmailer.xml").read_bytes())
        catalog = ET.parse(target)
        readme = catalog.findtext('readme').split('/main/', 1)[1]
        self.assertIn('Ticketmailer', (ROOT / readme).read_text())
        logo = catalog.findtext('logo').split('/main/', 1)[1]
        self.assertEqual(hashlib.sha256((ROOT / logo).read_bytes()).hexdigest(),
                         '3aca6d9a3544473e50378ddffcd39df29f606d4f430292eda84b7995d17e279d')
        self.assertEqual(hashlib.sha256(target.read_bytes()).hexdigest(),
                         "c3f4123a7b124135b4765a8b734c18a45e23d8eb03d9e89d1c9ea31d327ec83a")
        entries = ET.parse(target).getroot().findall("versions/version")
        self.releases += [dict(tag_name="v" + entry.findtext("num"), draft=False, prerelease=False) for entry in entries]
        self.assertEqual(len(ET.fromstring(self.build()).findall("versions/version")), 3)

    def test_drafts_prereleases_and_nonstable_tags_are_not_downloaded(self):
        self.releases += [dict(tag_name="superpowers-v0.1.0", draft=False, prerelease=False),
                          dict(tag_name="v9.0.0", draft=True, prerelease=False),
                          dict(tag_name="v8.0.0", draft=False, prerelease=True),
                          dict(tag_name="v7.0.0-rc1", draft=False, prerelease=False)]
        self.assertEqual(len(ET.fromstring(self.build()).findall("versions/version")), 3)

    def test_superpowers_rejects_ticketmailer_repository_urls(self):
        for name in ("glpi-ticket-email-client", "glpi-plugins"):
            with self.subTest(name=name):
                with patch.object(catalog, "BASE", "https://github.com/rgruenewald/" + name):
                    self.publish_legacy("v3.2.0", "11.0.0", "11.0.99")
                with self.assertRaisesRegex(ValueError, "identity mismatch"):
                    self.build()

    def test_tampered_xml_and_archive_are_rejected(self):
        for name in ("superpowers.xml", "superpowers-3.1.0.tar.gz"):
            with self.subTest(name=name):
                original = self.bodies["v3.1.0"][name]
                self.bodies["v3.1.0"][name] += b"tampered"
                with self.assertRaises(ValueError):
                    self.build()
                self.bodies["v3.1.0"][name] = original

    def test_wrong_version_download_and_invalid_bounds_are_rejected(self):
        original = self.bodies["v3.1.0"]["superpowers.xml"]
        for path, value in (("num", "9.0.0"), ("download_url", "https://example.com/evil"),
                            ("compatibility", ">=10.0.0")):
            with self.subTest(path=path):
                root = ET.fromstring(original)
                root.find("versions/version/" + path).text = value
                self.bodies["v3.1.0"]["superpowers.xml"] = ET.tostring(root)
                self.rehash("v3.1.0")
                with self.assertRaises(ValueError):
                    self.build()

    def test_missing_assets_duplicate_versions_and_empty_history_fail(self):
        original = self.bodies["v3.1.0"].pop("superpowers-3.1.0.tar.gz")
        with self.assertRaises(KeyError):
            self.build()
        with self.assertRaises(ValueError):
            catalog.assemble([], self.bodies.__getitem__)
        self.bodies["v3.1.0"]["superpowers-3.1.0.tar.gz"] = original
        self.releases = [self.releases[1], self.releases[1]]
        with self.assertRaises(ValueError):
            self.build()

    def test_checked_in_catalog_is_not_part_of_the_install_package(self):
        spec = importlib.util.spec_from_file_location("release", ROOT / "scripts/release/release.py")
        release = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(release)
        self.assertNotIn("superpowers.xml", release.package_files(ROOT))

    def test_refresh_writes_only_superpowers_catalog_unless_output_is_explicit(self):
        with tempfile.TemporaryDirectory() as tmp, patch.object(catalog, "ROOT", Path(tmp)), \
                patch.object(catalog.subprocess, "check_output", return_value="[]"), \
                patch.object(catalog, "assemble", side_effect=[b"history", b"preview"]):
            catalog.refresh()
            preview = Path(tmp) / "preview.xml"
            catalog.refresh(preview)
            self.assertEqual(preview.read_bytes(), b"preview")
            self.assertEqual((Path(tmp) / "catalog/superpowers.xml").read_bytes(), b"history")
            self.assertEqual(set(Path(tmp).rglob("*.xml")), {preview, Path(tmp) / "catalog/superpowers.xml"})

    def test_preview_cannot_overwrite_historical_catalogs(self):
        with patch.object(catalog.subprocess, "check_output") as request:
            for path in ("catalog/ticketmailer.xml", "ticketmailer.xml"):
                with self.assertRaisesRegex(ValueError, "history is frozen"):
                    catalog.refresh(ROOT / path)
            request.assert_not_called()

    def test_local_catalog_scripts_gate_refresh_and_notification(self):
        catalog_script = ROOT / "scripts/release/catalog.py"
        notify_script = ROOT / "scripts/release/notify-catalog.sh"
        self.assertTrue(catalog_script.is_file())
        self.assertTrue(notify_script.is_file())

        notify = notify_script.read_text()
        self.assertIn('"plugin=superpowers"', notify)
        self.assertIn("--dry-run", notify)
        self.assertIn("GLPI_CATALOG_TOKEN", notify)
        self.assertIn("--fail-with-body", notify)
        self.assertNotIn("--retry", notify)


if __name__ == "__main__":
    unittest.main()
