"""Private collector regressions using synthetic files and ZIPs only."""

import hashlib
import io
import json
import os
from pathlib import Path
import runpy
import subprocess
import sys
from tempfile import TemporaryDirectory
from unittest.mock import patch
from zipfile import ZipFile

TOOLS = Path(__file__).resolve().parents[2] / "tools"
COLLECTOR = TOOLS / "collect-licensed.py"
collect = runpy.run_path(str(COLLECTOR))["collect"]
compare = runpy.run_path(str(TOOLS / "licensed-inventory.py"))
state = collect.__globals__


def sha(data):
    return hashlib.sha256(data).hexdigest()


def invoke(path, stdin=False, refused=False):
    command = [sys.executable, "-I", "-" if stdin else str(COLLECTOR), str(path)]
    process = subprocess.run(command, input=COLLECTOR.read_bytes() if stdin else b"",
                             capture_output=True, timeout=10)
    if refused:
        assert process.returncode == 2 and not process.stdout
        assert process.stderr == b"Licensed inventory unavailable.\n"
        return
    assert process.returncode == 0 and not process.stderr
    return process.stdout


def must_refuse(path):
    try:
        collect(str(path))
    except (OSError, ValueError):
        return
    raise AssertionError("Unsafe or incomplete collection")


with TemporaryDirectory() as temp:
    work = Path(temp).resolve()
    content = work / "wp-content"
    fixtures = {"private.php": b"example", ".hidden/file": b"nested",
                "lib/.dot": b"", "lib/utf8-\u96ea": b"\x00\xff"}
    for component, parent in state["ROOTS"].items():
        root = content / parent / component
        bundle = work / (component + ".zip")
        with ZipFile(bundle, "w") as archive:
            for name, body in fixtures.items():
                path = root / name
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes(body)
                archive.writestr(component + "/" + name, body)
        compare["PINS"][component] = sha(bundle.read_bytes())

    # Forbidden file types outside the three selected roots are irrelevant.
    other = content / "plugins" / "unrelated"
    other.mkdir()
    os.mkfifo(other / "ignored")
    (other / "loop").symlink_to(content)
    payload = invoke(content)
    assert invoke(content, stdin=True) == payload
    expected = {sha(name.encode()): sha(body) for name, body in fixtures.items()}
    assert json.loads(payload) == {component: expected for component in state["ROOTS"]}
    code, report = compare["run"]([work], io.BytesIO(payload))
    assert code == 0 and report["totals"]["same_dotfiles"] == 6

    for bad in [work, "wp-content", str(content) + "/", str(content) + "/../wp-content"]:
        must_refuse(bad)
    hidden = work / ".private"
    hidden.mkdir()
    content.rename(hidden / "wp-content")
    invoke(hidden / "wp-content", refused=True)
    (hidden / "wp-content").rename(content)
    alias = work / "alias"
    alias.symlink_to(work, target_is_directory=True)
    invoke(alias / "wp-content", stdin=True, refused=True)
    root = content / "themes" / "Avada"
    first = root / "private.php"
    invalid = root / "invalid"
    invalid.symlink_to(first)
    invoke(content, refused=True)
    invalid.unlink()
    os.link(first, invalid)
    must_refuse(content)
    invalid.unlink()
    os.mkfifo(invalid)
    invoke(content, refused=True)
    invalid.unlink()
    for key in ["MAX_FILES", "MAX_ENTRIES", "MAX_DEPTH", "MAX_FILE", "MAX_TOTAL", "MAX_SECONDS"]:
        with patch.dict(state, {key: 0}):
            must_refuse(content)

    # Inject a deterministic mutation during reading and then in a later root.
    # The second case specifically needs the final metadata walk.
    original = state["digest"]
    for after in (1, 2):
        calls = []

        def changed(fd, size, deadline):
            result = original(fd, size, deadline)
            if size == len(fixtures["private.php"]):
                calls.append(fd)
                if len(calls) == after:
                    first.write_bytes(b"changed private fixture")
            return result

        with patch.dict(state, digest=changed):
            must_refuse(content)
        assert len(calls) >= after
        first.write_bytes(fixtures["private.php"])

    first.write_bytes(b"changed")
    code, report = compare["run"]([work], io.BytesIO(invoke(content)))
    assert code == 1 and report["totals"]["changed_php"] == 1
    root.rename(work / "moved")
    invoke(content, refused=True)

print("Synthetic collector, changed files, traversal limits and round trip passed.")
