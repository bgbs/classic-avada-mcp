"""Hash exactly three installed roots. Stdout is private input for licensed-inventory.py."""

import hashlib
import json
import os
import stat
import sys
import time
from contextlib import contextmanager, ExitStack

ROOTS = {"Avada": "themes", "fusion-builder": "plugins", "fusion-core": "plugins"}
MAX_ENTRIES = 8192  # Per component, including directories
MAX_FILES = 5000    # Per component
MAX_DEPTH = 32
MAX_FILE = 32 * 1024 * 1024
MAX_TOTAL = 512 * 1024 * 1024
MAX_SECONDS = 60
FLAGS = os.O_RDONLY | os.O_CLOEXEC | os.O_NOFOLLOW | os.O_NONBLOCK


def check(condition):
    if not condition:
        raise ValueError()


def identity(info):
    return info.st_dev, info.st_ino, info.st_mode


def stamp(info):
    return (*identity(info), info.st_nlink, info.st_size, info.st_mtime_ns, info.st_ctime_ns)


@contextmanager
def opened(parent, name, before, directory, ancestor=False):
    """Pin each path segment. Ignore unrelated timestamp changes above a component."""
    check(stat.S_ISDIR(before.st_mode) if directory else stat.S_ISREG(before.st_mode) and before.st_nlink == 1)
    key = identity if ancestor else stamp
    fd = os.open(name, FLAGS | (os.O_DIRECTORY if directory else 0), dir_fd=parent)
    try:
        check(key(os.fstat(fd)) == key(before))
        yield fd
        check(key(os.fstat(fd)) == key(before))
        check(key(os.stat(name, dir_fd=parent, follow_symlinks=False)) == key(before))
    finally:
        os.close(fd)


def digest(fd, size, deadline):
    value = hashlib.sha256()
    while size:
        check(time.monotonic() <= deadline)
        data = os.read(fd, min(131072, size))
        check(data)
        value.update(data)
        size -= len(data)
    check(not os.read(fd, 1))
    return value.hexdigest()


def collect(path):
    parts = path.split("/")
    check(2 <= len(parts) <= 65 and parts[0] == "" and parts[-1] == "wp-content")
    check(len(path.encode("utf-8")) <= 4096 and all(p and not p.startswith(".") for p in parts[1:]))
    deadline = time.monotonic() + MAX_SECONDS
    result = {component: {} for component in ROOTS}
    total = 0

    def inventory(read_files):
        nonlocal total
        observed = {}
        with ExitStack() as stack:
            current = os.open("/", FLAGS | os.O_DIRECTORY)
            stack.callback(os.close, current)
            for name in parts[1:]:
                info = os.stat(name, dir_fd=current, follow_symlinks=False)
                current = stack.enter_context(opened(current, name, info, True, ancestor=True))
            device = os.fstat(current).st_dev

            def walk(parent, name, relative, depth):
                nonlocal total
                check(time.monotonic() <= deadline and depth <= MAX_DEPTH and len(entries) < MAX_ENTRIES)
                check("\\" not in name and len(relative.encode("utf-8")) <= 4096)
                before = os.stat(name, dir_fd=parent, follow_symlinks=False)
                check(before.st_dev == device and relative not in entries)
                entries[relative] = stamp(before)
                if stat.S_ISDIR(before.st_mode):
                    with opened(parent, name, before, True) as folder, os.scandir(folder) as children:
                        for child in children:
                            subpath = relative + "/" + child.name if relative else child.name
                            walk(folder, child.name, subpath, depth + 1)
                    return
                check(relative and stat.S_ISREG(before.st_mode) and before.st_nlink == 1)
                if read_files:
                    total += before.st_size
                    check(0 <= before.st_size <= MAX_FILE and total <= MAX_TOTAL)
                    key = hashlib.sha256(relative.encode("utf-8")).hexdigest()
                    check(len(files) < MAX_FILES and key not in files)
                    with opened(parent, name, before, False) as fd:
                        files[key] = digest(fd, before.st_size, deadline)

            for component, directory in ROOTS.items():
                files = result[component]
                entries = observed[component] = {}
                info = os.stat(directory, dir_fd=current, follow_symlinks=False)
                check(info.st_dev == device)
                with opened(current, directory, info, True, ancestor=True) as folder:
                    walk(folder, component, "", 0)
                check(files)
        return observed

    # Re-enumerate without reading file bodies. Detect changed, added, removed,
    # replaced or renamed entries, including edits to an earlier component.
    check(inventory(True) == inventory(False))
    return result


def main(args):
    try:
        check(len(args) == 1)
        payload = json.dumps(collect(args[0]), separators=(",", ":"), sort_keys=True)
        check(len(payload) <= 3 * 1024 * 1024)
    except (Exception, KeyboardInterrupt):
        print("Licensed inventory unavailable.", file=sys.stderr)
        return 2
    print(payload)
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
