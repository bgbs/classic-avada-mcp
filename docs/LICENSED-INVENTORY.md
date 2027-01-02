# Private licensed file inventory

Use these two CLI tools to compare one explicitly approved installation with the original licensed Avada 7.17.3, Builder 3.17.3 and Core 5.17.3 archives. They do not bootstrap WordPress, run commercial code, extract files, fetch packages, repair discrepancies or give permission to edit. The comparison complements the [hosted preflight](HOSTED-PREFLIGHT.md) and its smaller set of reviewed runtime files.

## Keep the evidence private

Use Python 3.9 or later with a stable POSIX filesystem. Independently confirm the exact application before invoking the collector. Quiesce deployments and patching. Never use a path inferred from an incoming browser or MCP request.

The [collector](../tools/collect-licensed.py) needs the canonical absolute path ending in `/wp-content` on the inspected machine. A path with a trailing slash, hidden ancestor, symlink or parent traversal is refused. The collector walks only the installed parent theme and its two companion plugins. It includes dotfiles and files inside dot-prefixed subdirectories within those three roots. It does not enumerate unrelated plugins or themes.

For a private local comparison, set `WP_CONTENT` to the independently verified directory and `ARCHIVES` to the private directory containing the three original ZIPs. Use a shell with pipeline failure checking.

```sh
set -o pipefail
python3 -I tools/collect-licensed.py "$WP_CONTENT" |
  python3 -I tools/licensed-inventory.py "$ARCHIVES"
```

Where an authorized operator supplies the reviewed collector through standard input, the equivalent invocation on the inspected machine is `python3 -I - "$WP_CONTENT"`. Keep its stdout on a private channel to the offline comparison. Never print, log, publish or commit the collector payload. It contains a map per component of SHA-256 digests of relative UTF-8 path bytes to SHA-256 digests of raw file bytes. Hashes of predictable paths can still identify files. No key, password or vendor source belongs in the invocation.

The collector emits one complete JSON object on success. An invalid or incomplete read returns 2, a fixed diagnostic on stderr and no snapshot. It uses directory-relative descriptors without following links, checks file identity and size around reads, then repeats the metadata walk to detect mutations. It rejects hard-linked files, special entries, device changes under the content directory, invalid UTF-8 paths and missing or empty components. The scan is not an atomic filesystem snapshot. Changes that evade the metadata checks or occur after the final walk can go undetected.

Limits are 5,000 files and 8,192 entries per root, depth 32, 32 MiB per file, 512 MiB total file bytes, a 3 MiB output bound and a 60-second budget checked during traversal and reading. A blocking filesystem operation can finish later. An over-limit result requires review. Do not omit files to obtain a match.

## Interpret the aggregate comparison

The [offline comparator](../tools/licensed-inventory.py) accepts only the three required component maps, with unique lowercase SHA-256 keys and values and at most 3 MiB of input. It verifies the pinned ZIP bytes for `Avada.zip`, `fusion-builder.zip` and `fusion-core.zip` before comparing members. It discards the component directory prefix and ignores only the external top-level macOS packaging tree. Files under each installed root are compared byte for byte via digests, including empty files and dotfiles. Directory entries themselves are excluded.

| Exit | Status | Meaning |
| --- | --- | --- |
| 0 | `same` | All three inventories matched the pinned references. |
| 1 | `drift` | At least one expected file was missing or changed, or an installed-only path was present. |
| 2 | `invalid` | The input or a reference failed validation. No partial counts are reported. |

The result always sets `authorized` to false. Per-component counts and totals include reference, installed, same, changed, missing and added files. The PHP counts classify changed and missing reference paths with a case-insensitive `.php` suffix. Dotfile counts cover any dot-prefixed relative path segment. Added paths are opaque hashes, so their extensions and dotfile status are unknown. Renames appear as a missing path and an added path.

A difference alone cannot attribute a change to a vendor patch. Preserve the original evidence privately. Verify the approved reference, patch records and relevant handlers independently before considering further tests. A full match establishes neither runtime behavior nor recovery readiness.

Run the following offline checks using generated data only.

```sh
python3 -I tests/hosted/collect-licensed.py
python3 -I tests/hosted/licensed-inventory.py
```
