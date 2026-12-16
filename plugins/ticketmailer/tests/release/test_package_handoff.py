"""Exercise the real package handoff, with no Docker, browser or network."""
import hashlib
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[4]
MAIL = 'scripts/release/integration.sh'
BOTH = 'scripts/integration/suite.sh'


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
                        RELEASE_ASSET_DIR=str(self.work / 'package'),
                        SUPERPOWERS_ASSET_DIR=str(self.work / 'superpowers'))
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

    def test_isolated_and_combined_use_identical_prebuilt_archives(self):
        archives = []
        for builder, key in [('release', 'RELEASE_ASSET_DIR'), ('plugins', 'SUPERPOWERS_ASSET_DIR')]:
            out = Path(self.env[key])
            subprocess.run([sys.executable, f'scripts/release/{builder}.py', 'build', '--out', out],
                           cwd=ROOT, env=self.env, check=True, timeout=30)
            candidates = sorted(out.rglob('*.tar.gz'))
            self.assertEqual(len(candidates), 1 if builder == 'release' else 3)
            for archive in candidates:
                archives.append(f'{hashlib.sha256(archive.read_bytes()).hexdigest()}  {archive}\n')
        self.hashes.write_text(''.join(archives))
        self.assertIn(archives[0], self.integration(MAIL))
        combined = self.integration(BOTH, '--ci')
        for line in archives:
            self.assertIn(line, combined)
        commands = self.log.read_text()
        self.assertNotIn('.py build ', commands)
        for plugin in ('ticketworkspace', 'agentnotifications', 'knowledgebase', 'ticketmailer'):
            for action in ('install', 'activate', 'deactivate', 'uninstall'):
                self.assertIn(f'plugin:{action} {plugin}', commands)
        for line in archives:
            self.hashes.write_text(line)
            self.assertIn('Archive differs', self.integration(BOTH, '--ci', success=False))
        self.hashes.write_text(archives[1])
        self.assertIn('Archive differs', self.integration(MAIL, success=False))

    def test_standalone_superpowers_builds_all_in_its_own_workspace(self):
        self.integration(BOTH)
        commands = self.log.read_text()
        for builder in ('release', 'plugins'):
            self.assertEqual(commands.count(f'{builder}.py build --out '), 1)
        self.assertIn('release.py verify --out ', commands)
        for plugin in ('ticketworkspace', 'agentnotifications', 'knowledgebase'):
            self.assertIn(f'plugins.py verify --plugin {plugin} --out ', commands)
        self.assertFalse(Path(self.env['RELEASE_ASSET_DIR']).exists())
        self.assertFalse(Path(self.env['SUPERPOWERS_ASSET_DIR']).exists())
