#!/usr/bin/env python3
"""Build and check the independent GLPI Superpowers runtime (no publication)."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile

import release

PLUGIN = 'plugins/superpowers'
ROOT = release.ROOT / PLUGIN
PATHS = ('VERSION', 'setup.php', 'hook.php', 'src', 'front', 'bin', 'public', 'locales', 'README.md')


def check(tag=None):
    version = (ROOT / 'VERSION').read_text().strip()
    if not re.fullmatch(release.SEMVER, version) or f"'version' => '{version}'" not in (ROOT / 'setup.php').read_text():
        raise ValueError('Invalid or inconsistent Superpowers version')
    manifest = json.loads((release.ROOT / '.release-please-manifest.json').read_text())
    if manifest.get(PLUGIN) != version:
        raise ValueError('Release Please manifest and Superpowers VERSION disagree')
    if tag is not None and tag != 'superpowers-v' + version:
        raise ValueError('Tag must match superpowers-v' + version)
    files = release.package_files(release.ROOT, PLUGIN, PATHS, ('LICENSE',))
    entries = {'superpowers/' + name: source for name, source in files.items()}
    return version, entries


def package(out, build, tag=None):
    version, entries = check(tag)
    archive = out / f'superpowers-{version}.tar.gz'
    checksums = out / 'SHA256SUMS'
    if build:
        out.mkdir(parents=True, exist_ok=True)
    if any(p not in (archive, checksums) or p.is_symlink() or not p.is_file() for p in out.iterdir()):
        raise ValueError('Use a dedicated Superpowers output directory')
    if build:
        epoch = os.environ.get('SOURCE_DATE_EPOCH')
        if epoch is None:
            epoch = subprocess.check_output(['git', 'show', '-s', '--format=%ct', 'HEAD'], cwd=ROOT)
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
    parser.add_argument('--out', type=Path, default=release.ROOT / '.cache/superpowers/package')
    args = parser.parse_args()
    if args.command == 'check':
        print(check(args.tag)[0])
    else:
        print(package(args.out, args.command == 'build', args.tag))
