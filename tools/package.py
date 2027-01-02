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
    "src/Avada/DynamicBindings.php",
    "src/Avada/LosslessDocument.php",
    "src/Avada/NativeLayout.php",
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
    "src/Foundation/PageReadGuard.php",
    "src/Foundation/RegistryInspector.php",
    "src/Foundation/RuntimeContext.php",
    "src/Foundation/SchemaProjection.php",
]


# Never mix local packages with the default plugin or its CI artifact.
LOCAL = [
    "bootstrap.php", "DraftEngine.php", "DraftStore.php", "DraftCommands.php",
    "Guard.php", "Runtime.php", "reviewed.json", "source-coverage.js",
    "adapter.js", "adapter.css", "recovery.js",
]


def build(output, local_editor=False):
    files = {}
    slug = SLUG + "-local-editor" if local_editor else SLUG
    inputs = {path: ROOT / path for path in RUNTIME}
    if local_editor:
        inputs = {path: ROOT / "lab" / "licensed" / path for path in LOCAL}
        inputs["LICENSE"] = ROOT / "LICENSE"
    for path, src in sorted(inputs.items()):
        if not src.is_file() or src.resolve() != src:
            raise SystemExit(f"Missing or symlinked package input: {path}")
        files[f"{slug}/{path}"] = src.read_bytes()

    plugin = (ROOT / "avada-mcp.php").read_text(encoding="utf-8")
    header = re.search(r"(?m)^\s*\* Version:\s*([0-9][a-z0-9.-]*)\s*$", plugin)
    if not header or f"define('AVADA_MCP_VERSION', '{header[1]}');" not in plugin:
        raise SystemExit("Plugin version header and runtime version must agree.")
    if local_editor:
        companion = files[f"{slug}/bootstrap.php"].decode("utf-8")
        if f"* Version: {header[1]}\n" not in companion or f"public const VERSION = '{header[1]}';" not in files[f"{slug}/Runtime.php"].decode("utf-8"):
            raise SystemExit("Local companion version does not match the standard plugin.")
    target = output / f"{slug}-{header[1]}.zip"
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
    parser.add_argument("--local-editor", action="store_true", help="Build only the disposable loopback editor")
    args = parser.parse_args()
    print(build(args.out, args.local_editor))
