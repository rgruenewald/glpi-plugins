#!/usr/bin/env python3
"""Build and check the independent GLPI Superpowers plugins (no publication)."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile

import release

PLUGINS = ('ticketworkspace', 'agentnotifications', 'knowledgebase')
PATHS = ('VERSION', 'setup.php', 'hook.php', 'front', 'locales', 'README.md')


def check(plugin, tag=None):
    path = 'plugins/' + plugin
    root = release.ROOT / path
    setup = (root / 'setup.php').read_text()
    if f'function plugin_version_{plugin}(' not in setup:
        raise ValueError(f'Incorrect plugin identity: {plugin}')
    version = (root / 'VERSION').read_text().strip()
    if not re.fullmatch(release.SEMVER, version) or f"'version' => '{version}'" not in setup:
        raise ValueError('Invalid or inconsistent plugin version')
    manifest = json.loads((release.ROOT / '.release-please-manifest.json').read_text())
    if manifest.get(path) != version:
        raise ValueError('Release Please manifest and plugin VERSION disagree')
    if tag is not None and tag != plugin + '-v' + version:
        raise ValueError('Tag must match ' + plugin + '-v' + version)
    paths = PATHS
    paths += ('src',)
    if plugin != 'agentnotifications':
        paths += ('public',)
    files = release.package_files(release.ROOT, path, paths, ('LICENSE',))
    entries = {plugin + '/' + name: source for name, source in files.items()}
    return version, entries


def package(plugin, out, build, tag=None):
    version, entries = check(plugin, tag)
    archive = out / f'{plugin}-{version}.tar.gz'
    checksums = out / 'SHA256SUMS'
    if build:
        out.mkdir(parents=True, exist_ok=True)
    if any(p not in (archive, checksums) or p.is_symlink() or not p.is_file() for p in out.iterdir()):
        raise ValueError('Use a dedicated plugin output directory')
    if build:
        epoch = os.environ.get('SOURCE_DATE_EPOCH')
        if epoch is None:
            epoch = subprocess.check_output(['git', 'show', '-s', '--format=%ct', 'HEAD'], cwd=release.ROOT)
        release.write_archive(archive, entries, int(epoch))
        release.write_checksums(out)
    digest = hashlib.sha256(archive.read_bytes()).hexdigest()
    if checksums.read_text() != f'{digest}  {archive.name}\n':
        raise ValueError('Checksum mismatch')
    with tarfile.open(archive, 'r:gz') as tar:
        release.check_archive(tar, tar.getmembers(), entries)
    return archive


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('command', choices=['check', 'build', 'verify'])
    parser.add_argument('--tag')
    parser.add_argument('--out', type=Path, help='parent directory for per-plugin packages')
    parser.add_argument('--plugin', choices=PLUGINS)
    args = parser.parse_args()
    if args.tag and not args.plugin:
        parser.error('--tag requires --plugin')
    for plugin in (args.plugin,) if args.plugin else PLUGINS:
        if args.command == 'check':
            print(plugin, check(plugin, args.tag)[0])
        else:
            out = args.out / plugin if args.out else release.ROOT / '.cache' / plugin / 'package'
            print(package(plugin, out, args.command == 'build', args.tag))
