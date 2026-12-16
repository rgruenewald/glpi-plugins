"""Offline contract tests for the release tooling (stdlib only)."""
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import shutil
import subprocess
import tarfile
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[4]
spec = importlib.util.spec_from_file_location("release", ROOT / "scripts/release/release.py")
release = importlib.util.module_from_spec(spec)
spec.loader.exec_module(release)


class LocalReleasePublisherTest(unittest.TestCase):
    def test_publish_script_exists_and_defaults_to_dry_run(self):
        pub_path = ROOT / "scripts/release/publish.py"
        self.assertTrue(pub_path.is_file())
        self.assertTrue(os.access(pub_path, os.X_OK))

        spec_pub = importlib.util.spec_from_file_location("publish", pub_path)
        if spec_pub is None or spec_pub.loader is None:
            self.fail("Could not load publish.py")
        publish_mod = importlib.util.module_from_spec(spec_pub)
        spec_pub.loader.exec_module(publish_mod)

        notes = publish_mod.extract_notes("2.6.2", ROOT / release.PLUGIN / "CHANGELOG.md")
        self.assertIn("Bug Fixes", notes)

        # Dry run with skip-ci and allow-dirty returns verified assets without publishing
        with tempfile.TemporaryDirectory() as tmp, patch.object(publish_mod, "check_gh_auth", return_value=(False, "offline")):
            res = publish_mod.plan_or_publish(
                root=ROOT,
                out=Path(tmp),
                publish=False,
                skip_ci=True,
                allow_dirty=True,
            )
        self.assertFalse(res["published"])
        version = (ROOT / release.PLUGIN / "VERSION").read_text().strip()
        self.assertEqual(res["version"], version)
        self.assertIn(f"superpowers-{version}.tar.gz", res["assets"])
        self.assertIn("superpowers.xml", res["assets"])
        self.assertIn("SHA256SUMS", res["assets"])

    def test_no_github_actions_workflows_exist(self):
        self.assertFalse((ROOT / ".github/workflows").exists())


class ReleaseTest(unittest.TestCase):
    def test_release_please_updates_canonical_version_file(self):
        config = json.loads((ROOT / "release-please-config.json").read_text())
        self.assertEqual(list(config["packages"]), [release.PLUGIN])
        package = config["packages"][release.PLUGIN]
        self.assertEqual(package["release-type"], "simple")
        self.assertEqual(package["version-file"], "VERSION")
        self.assertTrue((ROOT / release.PLUGIN / package["version-file"]).is_file())
        self.assertEqual(package["component"], "superpowers")
        self.assertFalse(package["include-component-in-tag"])
        self.assertTrue(package["include-v-in-tag"])
        self.assertIn("setup.php", package["extra-files"])
        self.assertIn("x-release-please-version", (ROOT / release.PLUGIN / "setup.php").read_text())

    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.root = Path(self.tmp.name) / "source"
        self.root.mkdir()
        self.plugin = self.root / release.PLUGIN
        self.plugin.mkdir(parents=True)
        for name in release.PACKAGE_PATHS + ("VERSION", "CHANGELOG.md"):
            src = ROOT / release.PLUGIN / name
            if src.is_dir():
                shutil.copytree(src, self.plugin / name)
            else:
                (self.plugin / name).parent.mkdir(exist_ok=True)
                shutil.copyfile(src, self.plugin / name)
        for name in release.SHARED_PATHS + ("composer.json", ".release-please-manifest.json", "release-please-config.json"):
            shutil.copyfile(ROOT / name, self.root / name)
        self.out = Path(self.tmp.name) / "out"

    def tearDown(self):
        self.tmp.cleanup()

    def make_run(self):
        run = Path(self.tmp.name) / 'run'
        package = run / 'package'
        release.build(self.root, package, 1700000000)
        hashes = {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in package.iterdir()}
        (run / 'summary.json').write_text(json.dumps({
            'mode': 'all', 'status': 'passed', 'release_assets': hashes,
        }))
        return run

    def test_publisher_stages_only_current_verified_bytes(self):
        spec = importlib.util.spec_from_file_location('publish', ROOT / 'scripts/release/publish.py')
        publisher = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(publisher)
        run = self.make_run()
        with (patch.object(publisher, 'run_local_ci', return_value=run),
              patch.object(publisher, 'check_gh_auth', return_value=(False, 'offline')),
              patch.object(publisher.release, 'build', side_effect=AssertionError('unexpected rebuild'))):
            publisher.plan_or_publish(self.root, self.out, allow_dirty=True)
            self.assertEqual({p.name: p.read_bytes() for p in self.out.iterdir()},
                             {p.name: p.read_bytes() for p in (run / 'package').iterdir()})
            # Even a valid, re-checksummed package built with another epoch is not the tested one.
            release.build(self.root, run / 'package', 1700000001)
            with self.assertRaisesRegex(ValueError, 'CI asset changed'):
                publisher.plan_or_publish(self.root, self.out, allow_dirty=True)

    def test_checked_in_versions_agree(self):
        meta = release.check(self.root)
        self.assertEqual(meta["version"], (ROOT / release.PLUGIN / "VERSION").read_text().strip())
        self.assertEqual(meta["min_glpi"], "12.0.0")
        self.assertEqual(meta["max_glpi"], "12.0.99")
        self.assertEqual(meta["compatibility"], "~12.0.0")

    def test_directory_compatibility_is_one_scalar_line_range(self):
        # Whole patch, minor and major lines, from the historical setup.php bounds.
        for min_glpi, max_glpi, expected in (("11.0.0", "11.0.99", "~11.0.0"),
                                             ("11.0.0", "11.99.99", "~11.0"),
                                             ("11.0.0", "12.0.99", "~11.0.0 || ~12.0.0"),
                                             ("11.0.0", "12.99.99", "~11.0.0 || ~12.0")):
            with self.subTest(min_glpi=min_glpi, max_glpi=max_glpi):
                text = release.directory_compatibility(min_glpi, max_glpi)
                self.assertEqual(text, expected)
                # Never the nested min/max shape the directory imports as empty text.
                self.assertNotIn("<", text)
                self.assertEqual(release.compatibility_text(text), text)

    def test_directory_compatibility_rejects_inexpressible_or_invalid_ranges(self):
        for min_glpi, max_glpi in (("12.0.0", "11.0.0"), ("11.0.0", "12.0.50"),
                                   ("11.0.0", "11.1.50"), ("11.0.5", "11.99.99"),
                                   ("11.0.0", "11.99.50"), ("11.0.0", "11.99.0"),
                                   ("11.0.5", "12.0.99"), ("11.99.0", "12.0.99"),
                                   ("eleven", "12.0.99")):
            with self.subTest(min_glpi=min_glpi, max_glpi=max_glpi):
                with self.assertRaises(ValueError):
                    release.directory_compatibility(min_glpi, max_glpi)
        for text in (">=11.0.0", "~11", "~11.0.0 ||", "~11.0.0 || ~11.0.0", ""):
            with self.subTest(text=text):
                with self.assertRaises(ValueError):
                    release.compatibility_text(text)

    def test_rejects_version_drift_and_wrong_tag(self):
        (self.plugin / "VERSION").write_text("9.9.9\n")
        with self.assertRaises(ValueError):
            release.check(self.root)
        shutil.copyfile(ROOT / release.PLUGIN / "VERSION", self.plugin / "VERSION")
        with self.assertRaises(ValueError):
            release.check(self.root, "v0.0.1")

    def test_manifest_contains_only_superpowers(self):
        path = self.root / ".release-please-manifest.json"
        manifest = json.loads(path.read_text())
        for invalid in ({}, {**manifest, "plugins/other": "9.9.9"}, {release.PLUGIN: "9.9.9"}):
            path.write_text(json.dumps(invalid))
            with self.assertRaisesRegex(ValueError, "manifest"):
                release.check(self.root)

    def test_migration_script_cannot_escape_through_symlink(self):
        (self.plugin / 'bin').rename(self.root / 'elsewhere')
        (self.plugin / 'bin').symlink_to(self.root / 'elsewhere')
        with self.assertRaises(ValueError):
            release.check(self.root)

    def test_build_is_byte_reproducible_and_validates(self):
        first = release.build(self.root, self.out, 1700000000)
        before = {p.name: p.read_bytes() for p in self.out.iterdir()}
        second = release.build(self.root, self.out, 1700000000)
        self.assertEqual(before, {p.name: p.read_bytes() for p in self.out.iterdir()})
        self.assertEqual(first, second)
        release.verify(self.root, self.out)
        with tarfile.open(first) as archive:
            names = archive.getnames()
            self.assertIn("superpowers/setup.php", names)
            self.assertIn("superpowers/LICENSE", names)
            self.assertTrue(any(n.startswith("superpowers/src/") for n in names))
            for path in ("hook.php", "bin/migrate.php", "public/css/superpowers.css",
                         "locales/superpowers.pot", "locales/superpowers.de.po", "locales/superpowers.en.po",
                         "locales/superpowers.de.mo", "locales/superpowers.en.mo"):
                self.assertIn("superpowers/" + path, names)
            metadata = json.load(archive.extractfile("superpowers/composer.json"))
            self.assertEqual("superpowers/superpowers", metadata["name"])
            self.assertNotIn("require-dev", metadata)
            self.assertTrue(all(n.startswith("superpowers/") for n in names))
            self.assertFalse(any("tests/" in n or "vendor/" in n or "/.git" in n for n in names))
            self.assertTrue(all(m.uid == m.gid == 0 and m.mode == 0o644 for m in archive.getmembers()))

    def test_required_module_and_translation_files_cannot_be_omitted(self):
        for name in ("src/Modules.php", "src/LegacyMigration.php", "locales/superpowers.de.mo"):
            with self.subTest(path=name):
                (self.plugin / name).unlink()
                with self.assertRaisesRegex(ValueError, "Missing runtime files"):
                    release.check(self.root)
                shutil.copyfile(ROOT / release.PLUGIN / name, self.plugin / name)

    def test_rejects_symlink_and_missing_runtime_file(self):
        target = self.plugin / "inc/unsafe.php"
        target.symlink_to("/etc/passwd")
        with self.assertRaises(ValueError):
            release.build(self.root, self.out, 1700000000)
        target.unlink()
        (self.plugin / "hook.php").unlink()
        with self.assertRaises(ValueError):
            release.build(self.root, self.out, 1700000000)

    def test_sbom_namespace_changes_with_document_timestamp(self):
        meta = release.check(self.root)
        first = json.loads(release.sbom(self.root, meta, 1700000000))
        second = json.loads(release.sbom(self.root, meta, 1700000001))
        self.assertNotEqual(first["documentNamespace"], second["documentNamespace"])

    def test_sbom_inventory_and_tampering(self):
        release.build(self.root, self.out, 1700000000)
        path = self.out / "superpowers.spdx.json"
        document = json.loads(path.read_text())
        self.assertEqual(document["spdxVersion"], "SPDX-2.3")
        self.assertEqual({item["fileName"] for item in document["files"]},
                         {"./superpowers/" + name for name in release.package_files(self.root)})
        document["files"][0]["checksums"][0]["checksumValue"] = "0" * 64
        path.write_text(json.dumps(document))
        release.write_checksums(self.out)
        with self.assertRaisesRegex(ValueError, "SBOM differs"):
            release.verify(self.root, self.out)

    def test_rejects_changed_archive(self):
        archive = release.build(self.root, self.out, 1700000000)
        with archive.open("ab") as stream:
            stream.write(b"changed")
        with self.assertRaises(ValueError):
            release.verify(self.root, self.out)

    def test_rejects_unexpected_archive_member_even_with_new_checksum(self):
        archive = release.build(self.root, self.out, 1700000000)
        with tarfile.open(archive, "w:gz") as stream:
            member = tarfile.TarInfo("../unsafe")
            member.size = 4
            stream.addfile(member, io.BytesIO(b"test"))
        release.write_checksums(self.out)
        with self.assertRaises(ValueError):
            release.verify(self.root, self.out)

    def test_catalog_contains_exact_version_and_download(self):
        release.build(self.root, self.out, 1700000000)
        import xml.etree.ElementTree as ET
        catalog = ET.parse(self.out / "superpowers.xml").getroot()
        self.assertEqual(catalog.findtext("name"), "GLPI Superpowers")
        self.assertEqual(catalog.findtext("key"), "superpowers")
        for field in ("short", "long"):
            node = catalog.find("description/" + field)
            self.assertTrue(node.findtext("en"))
            self.assertNotIn("lang", node.attrib)
        self.assertEqual(catalog.findtext("license"), "GPL v3+")
        self.assertTrue(catalog.findall("tags/en/tag"))
        version = catalog.find("versions/version")
        self.assertEqual([child.tag for child in version],
                         ["num", "compatibility", "download_url"])
        self.assertEqual(version.findtext("num"), release.check(ROOT)["version"])
        self.assertTrue(version.findtext("download_url").endswith("/v" + release.check(ROOT)["version"] + "/superpowers-" + release.check(ROOT)["version"] + ".tar.gz"))
        compatibility = version.find("compatibility")
        self.assertEqual(list(compatibility), [])
        self.assertEqual(compatibility.text, "~12.0.0")
        self.assertEqual(compatibility.text, release.compatibility_text(compatibility.text))

    def test_publish_rechecks_candidate_after_ci_and_before_network(self):
        spec_pub = importlib.util.spec_from_file_location('publisher_drift', ROOT / 'scripts/release/publish.py')
        publisher = importlib.util.module_from_spec(spec_pub)
        spec_pub.loader.exec_module(publisher)
        subprocess.run(['git', 'init', '-q'], cwd=self.root, check=True)
        subprocess.run(['git', 'config', 'user.name', 'Test'], cwd=self.root, check=True)
        subprocess.run(['git', 'config', 'user.email', 'test@example.com'], cwd=self.root, check=True)
        subprocess.run(['git', 'add', '.'], cwd=self.root, check=True)
        subprocess.run(['git', 'commit', '-qm', 'initial'], cwd=self.root, check=True)
        original_run = subprocess.run
        original_notes = publisher.extract_notes

        def no_network(cmd, *args, **kwargs):
            if cmd[0] == 'gh':
                self.fail('Publication reached GitHub with changed candidate')
            return original_run(cmd, *args, **kwargs)

        for stage in ('after_ci', 'before_create'):
            for mutation in ('untracked', 'tracked', 'head'):
                with self.subTest(stage=stage, mutation=mutation):
                    def change():
                        if mutation == 'untracked':
                            (self.root / 'new.py').write_text('unverified')
                        elif mutation == 'tracked':
                            with (self.plugin / 'hook.php').open('a') as handle:
                                handle.write('\n// unverified change\n')
                        else:
                            original_run(['git', 'commit', '--allow-empty', '-qm', 'concurrent'],
                                         cwd=self.root, check=True)

                    def ci(*args):
                        run = self.make_run()
                        if stage == 'after_ci': change()
                        return run

                    def notes(*args):
                        result = original_notes(*args)
                        if stage == 'before_create': change()
                        return result

                    with patch.object(publisher, 'check_gh_auth', return_value=(True, 'test')):
                        with patch.object(publisher, 'run_local_ci', side_effect=ci):
                            with patch.object(publisher, 'extract_notes', side_effect=notes):
                                with patch.object(publisher.subprocess, 'run', side_effect=no_network):
                                    with self.assertRaisesRegex(ValueError, 'candidate changed'):
                                        publisher.plan_or_publish(self.root, self.out, publish=True)
                    if (self.root / 'new.py').exists(): (self.root / 'new.py').unlink()
                    original_run(['git', 'restore', release.PLUGIN + '/hook.php'], cwd=self.root, check=True)

    def test_publish_rejects_dirty_working_tree_and_skip_ci(self):
        spec_pub = importlib.util.spec_from_file_location("publish", ROOT / "scripts/release/publish.py")
        if spec_pub is None or spec_pub.loader is None:
            self.fail("Could not load publish.py")
        publish_mod = importlib.util.module_from_spec(spec_pub)
        spec_pub.loader.exec_module(publish_mod)

        subprocess.run(["git", "init", "-q"], cwd=self.root, check=True)
        subprocess.run(["git", "config", "user.name", "Test"], cwd=self.root, check=True)
        subprocess.run(["git", "config", "user.email", "test@example.com"], cwd=self.root, check=True)
        subprocess.run(["git", "add", "."], cwd=self.root, check=True)
        subprocess.run(["git", "commit", "-qm", "initial"], cwd=self.root, check=True)

        is_clean, _ = publish_mod.check_git_status(self.root)
        self.assertTrue(is_clean)
        (self.root / "untracked.txt").write_text("untracked")
        is_clean_dirty, _ = publish_mod.check_git_status(self.root)
        self.assertFalse(is_clean_dirty)
        with self.assertRaises(ValueError):
            publish_mod.plan_or_publish(self.root, publish=True, skip_ci=True, allow_dirty=True)

        (self.root / "untracked.txt").unlink()
        with self.assertRaises(ValueError):
            publish_mod.plan_or_publish(self.root, publish=True, skip_ci=True)


if __name__ == "__main__":
    unittest.main()
