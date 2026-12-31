"""Build the installable Classic Avada MCP ZIP from an explicit runtime allowlist."""

import argparse
import hashlib
from pathlib import Path
import re
import tempfile
from zipfile import ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
SLUG = "classic-avada-mcp"
# Never copy entire directories. Lab adapters, old transport, tools, test data,
# licensed components and local build debris do not belong in a plugin release.
RUNTIME = [
    "LICENSE", "README.md", "composer.json", "avada-mcp.php", "src/Plugin.php",
    "src/Avada/AttributeEditor.php",
    "src/Avada/DraftPlan.php",
    "src/Avada/LosslessDocument.php",
    "src/Avada/RichText.php",
    "src/Avada/StructuralEditor.php",
    "src/Foundation/AbilityRegistrar.php",
    "src/Foundation/BuilderAccess.php",
    "src/Foundation/BuilderContent.php",
    "src/Foundation/BuilderInventory.php",
    "src/Foundation/BuilderSettings.php",
    "src/Foundation/ChangeGate.php",
    "src/Foundation/ChangeReceipt.php",
    "src/Foundation/DraftPreview.php",
    "src/Foundation/DraftWriteGate.php",
    "src/Foundation/DraftWriteLedger.php",
    "src/Foundation/DraftWriter.php",
    "src/Foundation/ElementPreview.php",
    "src/Foundation/GlobalDesign.php",
    "src/Foundation/LayoutPreview.php",
    "src/Foundation/MenuPreview.php",
    "src/Foundation/PageAccess.php",
    "src/Foundation/PageOptions.php",
    "src/Foundation/PagePreview.php",
    "src/Foundation/RegistryInspector.php",
    "src/Foundation/RuntimeContext.php",
    "src/Foundation/SchemaProjection.php",
]


def build(output):
    files = {}
    for path in sorted(RUNTIME):
        src = ROOT / path
        if not src.is_file() or src.resolve() != src:
            raise SystemExit(f"Missing or symlinked package input: {path}")
        files[f"{SLUG}/{path}"] = src.read_bytes()

    plugin = files[f"{SLUG}/avada-mcp.php"].decode("utf-8")
    header = re.search(r"(?m)^\s*\* Version:\s*([0-9][a-z0-9.-]*)\s*$", plugin)
    if not header or f"define('AVADA_MCP_VERSION', '{header[1]}');" not in plugin:
        raise SystemExit("Plugin version header and runtime version must agree.")
    target = output / f"{SLUG}-{header[1]}.zip"
    output.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(dir=output) as tmp:
        archive = Path(tmp) / target.name
        with ZipFile(archive, "w") as package:
            for name, data in files.items():
                # Fixed time, Unix modes and stored bytes give reproducible ZIPs.
                item = ZipInfo(name)
                item.create_system = 3
                item.external_attr = 0o100644 << 16
                package.writestr(item, data)
        with ZipFile(archive) as package:
            if package.namelist() != list(files) or any(
                package.read(name) != data for name, data in files.items()
            ):
                raise SystemExit("ZIP contents did not match the reviewed runtime.")
        archive.replace(target)

    checksum = hashlib.sha256(target.read_bytes()).hexdigest()
    target.with_suffix(".zip.sha256").write_text(f"{checksum}  {target.name}\n", encoding="ascii")
    return target


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out", type=Path, default=ROOT / "dist")
    print(build(parser.parse_args().out))
