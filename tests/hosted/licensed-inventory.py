"""Synthetic ZIP comparisons only. Never inspect an actual installation or vendor package."""

import hashlib
from io import BytesIO
import json
from pathlib import Path
import runpy
import stat
import subprocess
import sys
from tempfile import TemporaryDirectory
import warnings
from zipfile import ZipFile, ZipInfo

TOOL = Path(__file__).resolve().parents[2] / "tools" / "licensed-inventory.py"
module = runpy.run_path(str(TOOL))
pins = module["PINS"]


def sha(data):
    return hashlib.sha256(data).hexdigest()


def write_component(folder, name, entries):
    path = folder / (name + ".zip")
    with ZipFile(path, "w") as archive:
        archive.writestr(name + "/", b"")
        archive.writestr("__MACOSX/._extra", b"outside")
        for relative, content in entries:
            archive.writestr(name + "/" + relative, content)
    # Test-process injection only. No CLI option or environment overrides pins.
    pins[name] = sha(path.read_bytes())


def check(folder, data, code):
    raw = data if isinstance(data, bytes) else json.dumps(data).encode()
    actual, result = module["run"]([folder], BytesIO(raw))
    assert actual == code and result["authorized"] is False
    if code == 2:
        assert result == {"authorized": False, "status": "invalid"}
        return
    assert result["status"] == ("same", "drift")[code]
    text = json.dumps(result)
    assert not any(value in text for value in (str(folder), "private", ".php", sha(b"original"), *pins.values()))
    for key, count in result["totals"].items():
        assert type(count) is int and count == sum(v[key] for v in result["components"].values())
    return result["totals"]


with TemporaryDirectory() as directory:
    root = Path(directory)
    files = [("private.php", b"original"), (".hidden/sub.PHP", b"hidden"),
             ("nested/.empty", b""), ("nested/café.bin", b"\x00\xff")]
    clean = {}
    for component in pins:
        write_component(root, component, files)
        clean[component] = {sha(name.encode("utf-8")): sha(data) for name, data in files}
    original = json.dumps(clean).encode()
    totals = check(root, original, 0)
    assert totals["reference"] == totals["installed"] == totals["same"] == 12
    assert totals["same_dotfiles"] == totals["reference_dotfiles"] == 6
    changed = json.loads(original)
    changed["Avada"][sha(b"private.php")] = sha(b"modified")
    changed["fusion-core"][sha(b"nested/.empty")] = sha(b"added line")
    del changed["fusion-builder"][sha(b".hidden/sub.PHP")]
    changed["fusion-builder"][sha(b"untracked.php")] = sha(b"extra")
    totals = check(root, changed, 1)
    assert totals["changed"] == 2 and totals["same"] == 9
    assert totals["added"] == totals["missing"] == totals["changed_php"] == totals["missing_php"] == 1
    assert totals["missing_dotfiles"] == totals["changed_dotfiles"] == 1
    for data in [b"", b"{}", b"\xff", b" " * module["MAX_INPUT"] + original,
                 b'{"Avada":{},' + original[1:],
                 original.replace(b'"Avada": {', b'"Avada": {"' + sha(b"private.php").encode()
                                  + b'":"' + sha(b"original").encode() + b'",'),
                 dict(clean, extra={}), dict(clean, Avada={}), dict(clean, Avada=[]),
                 dict(clean, Avada={"private.php": sha(b"original")}),
                 dict(clean, Avada={sha(b"a"): "invalid"}),
                 dict(clean, Avada={sha(str(i).encode()): sha(b"v") for i in range(5001)})]:
        check(root, data, 2)
    # The real CLI refuses test archives and never returns private errors.
    cli = subprocess.run([sys.executable, "-I", str(TOOL), directory], input=original, capture_output=True)
    assert cli.returncode == 2 and not cli.stderr
    assert json.loads(cli.stdout) == {"authorized": False, "status": "invalid"}
    with (root / "fusion-core.zip").open("ab") as tampered:
        tampered.write(b"trailing bytes")
    check(root, original, 2)
    with warnings.catch_warnings():
        warnings.simplefilter("ignore", UserWarning)
        for entries in [[], [("../outside", b"")], [("dir//file", b"")], files + files[:1]]:
            write_component(root, "fusion-core", entries)
            check(root, original, 2)
    path = root / "fusion-core.zip"
    link = ZipInfo("fusion-core/link")
    link.external_attr = (stat.S_IFLNK | 0o777) << 16
    with ZipFile(path, "w") as archive:
        archive.writestr(link, "private.php")
    pins["fusion-core"] = sha(path.read_bytes())
    check(root, original, 2)
    path.unlink()
    check(root, original, 2)
print("Synthetic licensed inventory comparison, archive pin and redaction checks passed.")
