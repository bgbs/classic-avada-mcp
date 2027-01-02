"""Compare one private hashed inventory with pinned licensed archives, offline."""

import hashlib
import json
from pathlib import Path
import re
import stat
import sys
from zipfile import ZipFile

PINS = {
    "Avada": "f9c2fb508d6c9de8528c410388b4cb1a6ab69224968b9f64bf188df5f968b26f",
    "fusion-builder": "cf5b07c838b34d1de9f7b6cb7b97075ba1d6d0e372f713811260ba46ba3c7927",
    "fusion-core": "f67dd96696fe62a7d52f767abf55a140637a784e50ae2db6b7d264ef7e3cc31b",
}
MAX_INPUT = 3 * 1024 * 1024
MAX_FILES = 5000
SHA = re.compile("[0-9a-f]{64}")


def require(ok):
    if not ok:
        raise ValueError()


def unique(pairs):
    result = dict(pairs)
    require(len(result) == len(pairs))
    return result


def snapshot(stream):
    raw = stream.read(MAX_INPUT + 1)
    require(len(raw) <= MAX_INPUT)
    data = json.loads(raw.decode("utf-8"), object_pairs_hook=unique)
    require(isinstance(data, dict) and data.keys() == PINS.keys())
    for entries in data.values():
        require(isinstance(entries, dict) and 0 < len(entries) <= MAX_FILES)
        for key, value in entries.items():
            require(SHA.fullmatch(key) and isinstance(value, str) and SHA.fullmatch(value))
    return data


def digest(stream):
    h = hashlib.sha256()
    while chunk := stream.read(131072):
        h.update(chunk)
    return h.hexdigest()


def compare(path, component, installed):
    require(path.is_file() and not path.is_symlink())
    # Verify the exact ZIP before reading members. Never extract or run files.
    seen = set()
    result = dict(reference=0, installed=len(installed), same=0, changed=0, missing=0,
                  added=0, changed_php=0, missing_php=0, reference_dotfiles=0,
                  same_dotfiles=0, changed_dotfiles=0, missing_dotfiles=0)
    with path.open("rb") as file:
        require(digest(file) == PINS[component])
        file.seek(0)
        with ZipFile(file) as archive:
            for item in archive.infolist():
                require(item.filename == item.orig_filename and "\\" not in item.filename)
                parts = item.filename.removesuffix("/").split("/")
                require(not any(part in ("", ".", "..") for part in parts))
                kind = stat.S_IFMT(item.external_attr >> 16)
                require(kind in (0, stat.S_IFDIR if item.is_dir() else stat.S_IFREG))
                if parts[0] == "__MACOSX":  # Only outside the installed root.
                    continue
                require(parts[0] == component)
                if item.is_dir():
                    continue
                require(len(parts) > 1 and len(seen) < MAX_FILES)
                relative = "/".join(parts[1:])
                key = hashlib.sha256(relative.encode("utf-8")).hexdigest()
                require(key not in seen)
                seen.add(key)
                with archive.open(item) as member:
                    expected = digest(member)
                state = "missing" if key not in installed else (
                    "same" if installed[key] == expected else "changed")
                result[state] += 1
                if state != "same" and relative.lower().endswith(".php"):
                    result[state + "_php"] += 1
                if any(part.startswith(".") for part in parts[1:]):
                    result["reference_dotfiles"] += 1
                    result[state + "_dotfiles"] += 1
    require(seen)
    result["reference"] = len(seen)
    # Installed-only paths are opaque. Their extensions and dotfiles are unknown.
    result["added"] = len(installed.keys() - seen)
    return result


def run(args, stream):
    try:
        require(len(args) == 1)
        data = snapshot(stream)
        folder = Path(args[0])
        components = {name: compare(folder / (name + ".zip"), name, data[name]) for name in PINS}
        totals = {k: sum(row[k] for row in components.values()) for k in components["Avada"]}
        same = totals["same"] == totals["reference"] == totals["installed"]
        return (0 if same else 1), dict(authorized=False, status="same" if same else "drift",
                                       components=components, totals=totals)
    except Exception:
        # Paths, file names, fingerprints, source bytes and error details stay private.
        return 2, dict(authorized=False, status="invalid")


if __name__ == "__main__":
    code, report = run(sys.argv[1:], sys.stdin.buffer)
    print(json.dumps(report, separators=(",", ":")))
    sys.exit(code)
