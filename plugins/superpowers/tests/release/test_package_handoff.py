"""Exercise the real package handoff, with no Docker, browser or network."""
import hashlib
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[4]
SHARD = 'scripts/release/integration.sh'
SUITE = 'scripts/integration/suite.sh'


class HandoffTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.work = Path(tmp.name)
        self.log = self.work / 'commands'
        self.hashes = self.work / 'archives.sha256'
        self.env = dict(PATH=str(self.work) + os.pathsep + os.environ['PATH'],
                        SOURCE_DATE_EPOCH='1700000000', RELEASE_DEPS_READY='1',
                        RELEASE_ARCHIVE_HASHES=str(self.hashes), COMMANDS=str(self.log),
                        PYTHON=sys.executable, RELEASE_GLPI_VERSION='12.0.3',
                        RELEASE_ASSET_DIR=str(self.work / 'package'))
        for name in ('docker', 'node', 'npx', 'npm', 'python3'):
            stub = self.work / name
            stub.write_text(r'''#!/bin/bash
printf '%s %s\n' "${0##*/}" "$*" >> "$COMMANDS"
case "${0##*/}:$*" in
    python3:*) exec "$PYTHON" "$@" ;;
    docker:*'bin/console --version') echo 'GLPI CLI 12.0.3' ;;
esac
''')
            stub.chmod(0o755)

    def integration(self, *args, success=True):
        result = subprocess.run(['bash', *args], cwd=ROOT, env=self.env, text=True,
                                capture_output=True, timeout=30)
        self.assertEqual(result.returncode == 0, success, result.stdout + result.stderr)
        return result.stdout + result.stderr

    def test_shards_and_module_suite_use_the_same_verified_package(self):
        out = Path(self.env['RELEASE_ASSET_DIR'])
        subprocess.run([sys.executable, 'scripts/release/release.py', 'build', '--out', out],
                       cwd=ROOT, env=self.env, check=True, timeout=30)
        archive, = out.glob('*.tar.gz')
        digest = hashlib.sha256(archive.read_bytes()).hexdigest()
        for args in ((SHARD,), (SUITE, '--ci')):
            with self.subTest(script=args[0]):
                self.log.write_text('')
                self.hashes.write_text(f'{digest}  {archive}\n')
                self.assertIn(f'{digest}  {archive}', self.integration(*args))
                commands = self.log.read_text()
                self.assertNotIn('.py build ', commands)
                self.assertIn('release.py verify --out ' + str(out), commands)
                for action in ('install', 'activate', 'deactivate', 'uninstall'):
                    self.assertIn(f'plugin:{action} superpowers', commands)
                self.hashes.write_text('0' * 64 + f'  {archive}\n')
                self.assertIn('Archive differs', self.integration(*args, success=False))

    def test_standalone_suite_builds_once_in_its_own_workspace(self):
        self.integration(SUITE)
        commands = self.log.read_text()
        self.assertEqual(commands.count('release.py build --out '), 1)
        self.assertIn('release.py verify --out ', commands)
        self.assertFalse(Path(self.env['RELEASE_ASSET_DIR']).exists())
