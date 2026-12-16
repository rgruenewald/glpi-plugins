"""Manage private, loopback-only development stacks for this Git checkout."""

import argparse
import datetime
import fcntl
import hashlib
import json
import os
import re
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
FIXTURES = ROOT / "docker/fixtures"
DOCKER = ["docker", "--context", "rootless"]
ENV = {
    k: v
    for k, v in os.environ.items()
    if not k.startswith(("COMPOSE_", "DOCKER_", "SUPERPOWERS_", "GIT_"))
}
ENV.update(COMPOSE_DISABLE_ENV_FILE="1")
VOLUMES = ("db_data", "glpi_files", "glpi_config")


def configure():
    global STATE, SNAPS, ACTIVE, IMAGE
    os.umask(0o077)
    common = subprocess.check_output(
        ["git", "rev-parse", "--path-format=absolute", "--git-common-dir"],
        env=ENV,
        cwd=ROOT,
        text=True,
        timeout=10,
    ).strip()
    scope = hashlib.sha256(os.fsencode(common)).hexdigest()[:16]
    home = Path(os.environ.get("XDG_STATE_HOME", Path.home() / ".local/state"))
    check(home.is_absolute(), "XDG_STATE_HOME must be absolute")
    directory = home / "superpowers-worktrees" / scope
    STATE = directory / "instances"
    SNAPS = directory / "golden/snapshots"
    ACTIVE = SNAPS.parent / "current"
    for path in (STATE, SNAPS):
        path.mkdir(mode=0o700, parents=True, exist_ok=True)
        check(
            path.stat().st_uid == os.getuid() and path.stat().st_mode & 0o077 == 0,
            f"Private directory required: {path}",
        )
    dockerfile = (ROOT / "docker/glpi/Dockerfile").read_text()
    IMAGE = (
        "glpi-sp-local:"
        + re.search(r"^ARG GLPI_VERSION=([0-9.]+)$", dockerfile, re.MULTILINE)[1]
    )


def load_model():
    try:
        import yaml
    except ImportError as error:
        raise RuntimeError(
            "Install PyYAML for the development Python interpreter"
        ) from error
    try:
        return yaml.safe_load((ROOT / "docker-compose.yml").read_text())
    except yaml.YAMLError as exc:
        raise RuntimeError("Invalid Compose YAML") from exc


def ensure_image():
    if not run(*DOCKER, "image", "ls", "-q", IMAGE, timeout=15):
        print("Building", IMAGE, flush=True)
        run(*DOCKER, "build", "-t", IMAGE, "docker/glpi", timeout=1200)


def check(ok, msg):
    if not ok:
        raise RuntimeError(msg)


def run(*args, source=None, dest=None, cwd=ROOT, timeout=300):
    with (STATE / "last.log").open("ab") as log:
        p = subprocess.run(
            args,
            cwd=cwd,
            env=ENV,
            stdin=source or subprocess.DEVNULL,
            stdout=dest or subprocess.PIPE,
            check=False,
            stderr=log,
            timeout=timeout,
        )
        if p.returncode:
            if p.stdout:
                log.write(p.stdout)
            raise RuntimeError(
                f"{args[0]}: Exit {p.returncode}. Private log: {log.name}"
            )
        return "" if dest else p.stdout.decode().strip()


def write(path, value):
    tmp = path.with_suffix(".tmp")
    tmp.write_text(json.dumps(value, indent=2))
    tmp.replace(path)


def read(path):
    return json.loads(path.read_text())


def digest(path):
    with path.open("rb") as f:
        return hashlib.file_digest(f, "sha256").hexdigest()


def git(root, *args):
    return run("git", *args, cwd=root, timeout=10)


def identity(root):
    gd = Path(git(root, "rev-parse", "--absolute-git-dir"))
    return (
        "wt-"
        + hashlib.sha256(f"{root}:{gd}:{gd.stat().st_ino}".encode()).hexdigest()[:14]
    )


def records():
    result = []
    for path in sorted(STATE.glob("*/env.json")):
        e = read(path)
        check(
            path.parent == folder(e) and not path.parent.is_symlink(),
            "Invalid registry entry",
        )
        result.append(e)
    return result


def folder(e):
    check(re.fullmatch("gsp-[0-9a-f]{16}", e["id"]), "Invalid project ID")
    return STATE / e["id"]


def save(e):
    write(folder(e) / "env.json", e)


def compose(e, *args, **kw):
    return run(
        *DOCKER,
        "compose",
        "--env-file",
        "/dev/null",
        "-p",
        e["id"],
        "-f",
        folder(e) / "compose.json",
        *args,
        **kw,
    )


def verify(e):
    path = folder(e) / "compose.json"
    check(
        e["config"] == digest(path) and read(path)["name"] == e["id"],
        "Invalid Compose association",
    )
    # Compose removes named volumes by name. A same-name foreign volume
    # without a project label would be invisible in the filtered listing.
    for kind in ["container", "volume", "network"]:
        args = ["-a"] if kind == "container" else []
        fmt = "{{.ID}}" if kind == "container" else "{{.Name}}"
        ids = run(
            *DOCKER,
            kind,
            "ls",
            *args,
            "--filter",
            "label=com.docker.compose.project=" + e["id"],
            "--format",
            fmt,
            timeout=15,
        ).splitlines()
        if kind in ("volume", "network"):
            suffixes = VOLUMES if kind == "volume" else ["default"]
            expected = {e["id"] + "_" + suffix for suffix in suffixes}
            names = run(*DOCKER, kind, "ls", "--format", fmt, timeout=15).splitlines()
            check(set(ids) == expected.intersection(names), "Foreign named resource")
        if ids:
            key = "Config.Labels" if kind == "container" else "Labels"
            labels = run(
                *DOCKER,
                kind,
                "inspect",
                "--format",
                "{{index ." + key + ' "local.glpi.owner"}}',
                *ids,
                timeout=15,
            )
            check(
                labels.splitlines() == [e["owner"]] * len(ids),
                "Unexpected resource owner",
            )


def allocate(key, root):
    name = "gsp-" + secrets.token_hex(8)
    owner = secrets.token_hex(16)
    ports = {p for item in records() for p in item["ports"]}
    pair = []
    while len(pair) < 2:
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            p = sock.getsockname()[1]
            if p not in ports:
                ports.add(p)
                pair.append(p)
    e = {
        "id": name,
        "key": key,
        "root": str(root),
        "ports": pair,
        "owner": owner,
        "phase": "building",
        "snapshot": "seed",
    }
    path = folder(e) / "compose.json"
    model = load_model()
    model["name"] = name
    services = model["services"]
    del services["test"]
    model["networks"] = {"default": {"labels": {"local.glpi.owner": owner}}}
    for service in services.values():
        service.update(labels={"local.glpi.owner": owner}, restart="no")
    model["volumes"] = {v: {"labels": {"local.glpi.owner": owner}} for v in VOLUMES}
    glpi = services["glpi"]
    del glpi["build"]
    glpi["image"] = IMAGE
    glpi["ports"] = [f"127.0.0.1:{pair[0]}:80"]
    services["mailpit"]["ports"] = [f"127.0.0.1:{pair[1]}:8025"]
    check(not set("$:").intersection(str(root)), "Unsupported path")
    glpi["volumes"] = [
        str(root / x.split(":")[0]) + ":" + x.split(":", 1)[1]
        if x.startswith("./")
        else x
        for x in glpi["volumes"]
    ]
    folder(e).mkdir()
    write(path, model)
    e["config"] = digest(path)
    save(e)
    compose(e, "config", "-q", timeout=20)
    verify(e)
    return e


def sql(e, query):
    return compose(
        e,
        "exec",
        "-T",
        "db",
        "sh",
        "-c",
        'exec mariadb -uglpi -p"$MARIADB_PASSWORD" glpi -BN -e "$1"',
        "sql",
        query,
    )


def php(e, *args, **kwargs):
    return compose(
        e, "exec", "-T", "--user", "www-data", "glpi", "php", *args, **kwargs
    )


def urls(e):
    return [f"http://{e['id']}.localhost:{port}" for port in e["ports"]]


def health(e):
    for i, port in enumerate(e["ports"]):
        with urllib.request.urlopen(
            f"http://127.0.0.1:{port}/" + ("api/v1/info" if i else ""), timeout=10
        ) as r:
            check(r.status == 200, "HTTP not ready")
    check(
        sql(e, "SELECT state FROM glpi_plugins WHERE directory='superpowers'") == "1",
        "Inactive plugin",
    )
    check(
        sql(
            e,
            "SELECT value FROM glpi_configs WHERE context='core' AND name='smtp_host'",
        )
        == "mailpit",
        "SMTP must point at Mailpit",
    )


def info(e, as_json=False):
    root = Path(e["root"])
    status = compose(e, "ps", "--services", "--status", "running").splitlines()
    check(not orphan(e), "Orphaned or incomplete stack")
    data = {field: e[field] for field in ("id", "key", "root", "snapshot", "version")}
    data.update(services=status, glpi=urls(e)[0], mailpit=urls(e)[1])
    if as_json:
        print(json.dumps(data))
        return
    print(
        e["id"],
        e["key"],
        root,
        e["snapshot"],
        e["version"],
        ",".join(status) or "stopped",
    )
    print("GLPI:", data["glpi"], "Mailpit:", data["mailpit"])


def version(root):
    return re.search(
        r"'PLUGIN_SUPERPOWERS_VERSION', '([0-9.]+)'",
        (root / "plugins/superpowers/setup.php").read_text(),
    )[1]


def compatible(root, m):
    check(m["runtime"] == IMAGE, "Incompatible GLPI version")
    check(
        tuple(map(int, version(root).split(".")))
        >= tuple(map(int, m["version"].split("."))),
        "Plugin downgrade blocked",
    )
    for file, h in m["migrations"].items():
        check(
            Path(file).name == file and file.startswith("update-"),
            "Invalid migration name",
        )
        check(
            digest(root / "plugins/superpowers/sql" / file) == h,
            "Modified migration: " + file,
        )


def metadata(root):
    return {
        "runtime": IMAGE,
        "version": version(root),
        "migrations": {
            p.name: digest(p)
            for p in (root / "plugins/superpowers/sql").glob("update-*.sql")
        },
        "schema": run(sys.executable, "scripts/dev-schema.py", "fingerprint", cwd=root),
    }


def prepare(root):
    uidmap = run(
        *DOCKER, "run", "--rm", "--entrypoint", "cat", IMAGE, "/proc/self/uid_map"
    )
    uid = next(
        b + 33 - a
        for a, b, n in (map(int, x.split()) for x in uidmap.splitlines())
        if a <= 33 < a + n
    )
    for mount in load_model()["services"]["glpi"]["volumes"]:
        if not mount.startswith("./"):
            continue
        p = root / mount.split(":")[0]
        check(
            p.exists() and p.resolve() == p and p.is_relative_to(root),
            "Missing or linked mount: " + str(p),
        )
        run("setfacl", "-P", "-R", "-m", f"u:{uid}:rX", p)
        if p.is_dir():
            run(
                "find",
                p,
                "-type",
                "d",
                "-exec",
                "setfacl",
                "-m",
                f"d:u:{uid}:rX",
                "{}",
                "+",
            )


def tar(e, *args, **kw):
    return compose(
        e, "run", "--rm", "--no-deps", "-T", "--entrypoint", "tar", "glpi", *args, **kw
    )


def up(e, *services):
    compose(e, "up", "-d", "--wait", "--wait-timeout", "220", *services)


def boot(e, snap=None):
    root = Path(e["root"])
    meta = metadata(root)
    old = read(snap / "manifest.json") if snap else e
    if "version" in old:
        compatible(root, old)
    prepare(root)
    print("Starting", e["id"], flush=True)
    if e["phase"] == "ready":
        compose(e, "stop", "glpi")
    up(e, "db")
    if snap:
        with (snap / "database.sql").open("rb") as f:
            compose(
                e,
                "exec",
                "-T",
                "db",
                "sh",
                "-c",
                'exec mariadb -uglpi -p"$MARIADB_PASSWORD" glpi',
                source=f,
            )
        with (snap / "data.tar.gz").open("rb") as f:
            tar(e, "-xzf", "-", "-C", "/var/www/html", source=f)
        e["snapshot"] = snap.name
    if "version" in old:
        check(
            sql(e, "SELECT version FROM glpi_plugins WHERE directory='superpowers'")
            == old["version"],
            "Unexpected database version",
        )
        if not snap and any(old[k] != meta[k] for k in ("schema", "version")):
            backup = folder(e) / ("backup-" + secrets.token_hex(4))
            backup.mkdir()
            dump(e, backup)
    up(e, "glpi", "mailpit")
    if old.get("schema") != meta["schema"] or old.get("version") != meta["version"]:
        php(
            e,
            "bin/console",
            "plugin:install",
            "superpowers",
            "--username=glpi",
            "--no-interaction",
            "--force",
        )
    if sql(e, "SELECT state FROM glpi_plugins WHERE directory='superpowers'") != "1":
        php(e, "bin/console", "plugin:activate", "superpowers", "--no-interaction")
    check(
        sql(e, "SELECT version FROM glpi_plugins WHERE directory='superpowers'")
        == meta["version"],
        "Unexpected plugin version",
    )
    php(
        e,
        "bin/console",
        "config:set",
        "url_base",
        urls(e)[0],
        "-c",
        "core",
        "--no-interaction",
    )
    health(e)
    e.update(meta)
    save(e)


def dump(e, path):
    with (path / "database.sql").open("wb") as f:
        compose(
            e,
            "exec",
            "-T",
            "db",
            "sh",
            "-c",
            'exec mariadb-dump -uglpi -p"$MARIADB_PASSWORD" --single-transaction glpi',
            dest=f,
        )
    with (path / "data.tar.gz").open("wb") as f:
        tar(
            e,
            "-czf",
            "-",
            "-C",
            "/var/www/html",
            *[
                "--exclude=files/_" + s
                for s in ("cache", "log", "sessions", "tmp", "uploads", "lock")
            ],
            "config",
            "files",
            dest=f,
        )


def destroy(e):
    verify(e)
    compose(e, "down", "--volumes")
    shutil.rmtree(folder(e))


def create(key, root, snap=None):
    ensure_image()
    e = allocate(key, root)
    try:
        boot(e, snap)
        if snap:
            validate(e, snap)
        else:
            with (FIXTURES / "seed.php").open("rb") as f:
                catalog = php(e, source=f)
            write(folder(e) / "catalog.json", json.loads(catalog))
        return e
    except BaseException:
        destroy(e)
        raise


def counts(e):
    tables = [
        "users",
        "tickets",
        "documents",
        "knowbaseitems",
        "entities",
        "groups",
        "computers",
        "itilfollowups",
    ]
    row = sql(
        e, "SELECT " + ",".join("(SELECT COUNT(*) FROM glpi_" + t + ")" for t in tables)
    )
    return dict(zip(tables, map(int, row.split()), strict=True))


def checkfiles(e):
    with (FIXTURES / "files.php").open("rb") as f:
        return php(e, source=f)


def validate(e, snap):
    m = read(snap / "manifest.json")
    check(
        counts(e) == m["counts"] and checkfiles(e) == m["files"],
        "Record or attachment mismatch",
    )
    shutil.copyfile(snap / "catalog.json", folder(e) / "catalog.json")


def snapshot(name):
    check(re.fullmatch("v[0-9-]+", name), "Invalid snapshot ID")
    path = SNAPS / name
    m = read(path / "manifest.json")
    for file in ("database.sql", "data.tar.gz", "catalog.json"):
        check(digest(path / file) == m["hashes"][file], "Invalid checksum: " + file)
    return path


def current():
    return snapshot(read(ACTIVE))


def publish(e):
    root = Path(e["root"])
    health(e)
    meta = metadata(root)
    check(
        all(e.get(k) == v for k, v in meta.items()),
        "Restart template after a code change",
    )
    name = datetime.datetime.now().strftime("v%Y%m%d-%H%M%S")
    with tempfile.TemporaryDirectory(dir=SNAPS) as tmp:
        stage = Path(tmp) / name
        stage.mkdir()
        compose(e, "stop", "glpi")
        try:
            dump(e, stage)
            stats = counts(e)
        finally:
            up(e, "glpi")
        shutil.copyfile(folder(e) / "catalog.json", stage / "catalog.json")
        hashes = {p.name: digest(p) for p in stage.iterdir()}
        write(
            stage / "manifest.json",
            dict(
                **meta,
                counts=stats,
                files=checkfiles(e),
                hashes=hashes,
                revision=git(root, "rev-parse", "HEAD"),
            ),
        )
        probe = create("probe", root, stage)
        try:
            health(probe)
        finally:
            destroy(probe)
        stage.rename(SNAPS / name)
    snapshot(name)
    write(ACTIVE, name)
    e["snapshot"] = name
    save(e)
    print("Restore verified. Default:", name, stats)


def orphan(e):
    if e["phase"] != "ready":
        return True
    p = Path(e["root"])
    if e["key"] == "golden":
        return not (p / ".git").exists()
    return not (p / ".git").exists() or identity(p) != e["key"]


def confirm(e):
    print(
        e["id"],
        e["root"],
        "Containers, database, files and stack backups will be removed.",
        flush=True,
    )
    check(input("Type delete to confirm: ") == "delete", "Cancelled")


def system(action, root):
    if action == "doctor":
        for tool in ("docker", "git", "setfacl", "find", "python3"):
            check(shutil.which(tool), tool + " missing")
        print(run(*DOCKER, "compose", "version"))
        load_model()
        print("Worktree:", identity(root), "Version:", version(root))
        if ACTIVE.exists():
            compatible(root, read(current() / "manifest.json"))
        print("Compatibility checks OK")
    if ACTIVE.exists() and action in ("overview", "doctor"):
        print(
            "Default:",
            read(ACTIVE),
            read(current() / "manifest.json")["counts"],
        )
    for e in records():
        verify(e)
        if action == "cleanup":
            if orphan(e):
                confirm(e)
                destroy(e)
        elif action == "stop-all":
            compose(e, "stop")
            print("Stopped:", e["id"])
        else:
            if orphan(e):
                print("Orphaned or incomplete:", e["id"])
                continue
            info(e)
            if action == "doctor":
                compose(e, "config", "-q")
                if compose(e, "ps", "--services", "--status", "running"):
                    health(e)
                    print("HTTP, SMTP destination, Plugin: OK")
            else:
                ids = compose(e, "ps", "-q").splitlines()
                if ids:
                    print(
                        run(
                            *DOCKER,
                            "stats",
                            "--no-stream",
                            "--format",
                            "{{.Name}} CPU {{.CPUPerc}} RAM {{.MemUsage}}",
                            *ids,
                            timeout=15,
                        )
                    )
    if action == "overview":
        print(
            "Snapshots:",
            ", ".join(p.name for p in sorted(SNAPS.glob("v*"))),
            run("du", "-sh", SNAPS),
        )


def parse(argv):
    parser = argparse.ArgumentParser(description=__doc__)
    groups = parser.add_subparsers(dest="section", required=True)
    for section, actions in {
        "worktree": "start restart status stop reset finish",
        "fixtures": "seed start status stop finish",
        "snapshot": "create list validate restore",
    }.items():
        sub = groups.add_parser(section)
        sub.add_argument("action", choices=actions.split())
        if section == "snapshot":
            sub.add_argument(
                "name", nargs="?", help="snapshot ID (defaults to current)"
            )
        else:
            sub.add_argument(
                "--json", action="store_true", help="machine-readable status"
            )
    for command in ["doctor", "environments", "cleanup", "stop-all"]:
        groups.add_parser(command)
    args = parser.parse_args(argv)
    if getattr(args, "json", False) and args.action != "status":
        parser.error("--json requires status")
    if getattr(args, "name", None) and args.action not in ("validate", "restore"):
        parser.error("Unexpected snapshot ID")
    return args


def main(argv):
    args = parse(argv)
    configure()
    with (STATE / "lock").open("w") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        return dispatch(args)


def dispatch(args):
    root = ROOT
    check(
        "name=rootless"
        in run(*DOCKER, "info", "--format", "{{json .SecurityOptions}}", timeout=12),
        "Rootless Docker required",
    )
    if not hasattr(args, "action"):
        return system(
            "overview" if args.section == "environments" else args.section, root
        )
    key = identity(root) if args.section == "worktree" else "golden"
    action = args.action
    if action == "list":
        for path in sorted(SNAPS.glob("v*")):
            if re.fullmatch("v[0-9-]+", path.name):
                print(
                    path.name,
                    "*" if ACTIVE.exists() and read(ACTIVE) == path.name else "",
                )
        return
    if action == "validate":
        snap = snapshot(args.name) if args.name else current()
        probe = create("probe", root, snap)
        destroy(probe)
        print("Verified", snap.name)
        return
    items = [x for x in records() if x["key"] == key and x["phase"] == "ready"]
    check(len(items) <= 1, "Ambiguous mapping")
    e = items[0] if items else None
    if e:
        verify(e)
        if key == "golden":
            if action not in ("finish", "status", "stop", "restore"):
                check(
                    not orphan(e), "Template checkout missing; restore a snapshot first"
                )
            if action != "restore":
                root = Path(e["root"])
        else:
            check(Path(e["root"]) == root, "Unexpected worktree path")
    if action in ("start", "restart") and e:
        ensure_image()
        volumes = run(
            *DOCKER,
            "volume",
            "ls",
            "--filter",
            "label=com.docker.compose.project=" + e["id"],
            "-q",
        ).splitlines()
        check(
            set(volumes)
            == {e["id"] + "_" + v for v in ("db_data", "glpi_files", "glpi_config")},
            "Missing volume, refusing to recreate",
        )
        if (
            action == "start"
            and set(compose(e, "ps", "--services", "--status", "running").split())
            == {"db", "glpi", "mailpit"}
            and all(e.get(k) == v for k, v in metadata(root).items())
        ):
            health(e)
            info(e)
            return
        if action == "restart":
            compose(e, "stop")
        boot(e)
        info(e)
        return
    if action in ("start", "seed", "reset", "restore"):
        if action == "seed":
            check(not e, "Template already exists; refusing to overwrite it")
        if action == "reset":
            check(e, "No worktree stack to reset")
        if action == "restore":
            snap = snapshot(args.name) if args.name else current()
        else:
            snap = current() if ACTIVE.exists() and action != "seed" else None
        if e:
            confirm(e)
        fresh = create(key, root, snap)
        # Publish the replacement before retiring old data. On interruption
        # never treat the only validated replacement as an abandoned build.
        fresh["phase"] = "ready"
        save(fresh)
        if e:
            e["phase"] = "retired"
            save(e)
            destroy(e)
        info(fresh)
        return
    check(e, "No managed stack; start it first")
    if action == "finish":
        confirm(e)
        destroy(e)
        print("Stack removed")
    elif action == "stop":
        compose(e, "stop")
        print("Stopped; volumes retained")
    elif action == "status":
        info(e, args.json)
    elif action == "create":
        publish(e)


if __name__ == "__main__":
    try:
        sys.exit(main(sys.argv[1:]))
    except (
        OSError,
        RuntimeError,
        subprocess.SubprocessError,
        ValueError,
        KeyError,
        KeyboardInterrupt,
        EOFError,
    ) as ex:
        print("Error:", str(ex) or type(ex).__name__, file=sys.stderr)
        sys.exit(1)
