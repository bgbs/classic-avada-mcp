# Native save comparison on licensed staging evidence

**30 December 2026 UTC · Development commit `63d6943` · Builder 3.17.3**

**Validation passed. The diagnostic correctly returned `requires_review`.** The [offline CLI](../../tools/compare-native-save.php) found all 24 additions from the [independent analysis](STAGING-NATIVE-SAVE-ANALYSIS.md), including all three nondefault blend overrides. The revision matched the draft exactly. Page Options and the page template were correctly flagged as new rows. The PHP file difference is consistent with a later Avada Patcher update. Exact vendor attribution remains open.

## Evidence and isolation

The clean development checkout advanced from `4e4da41` to `63d6943` by fast-forward. The CLI ran locally under PHP 8.5.12 with JSON on standard input as specified in the [comparison contract](../NATIVE-SAVE-COMPARISON.md). No private input file was written. The CLI did not bootstrap WordPress.

- **Approved.** Recompiled the privately approved input using the unchanged alpha.9 compiler and required schema stubs. The result matched the approved length and full canonical plan hash in the completed reservation. The [creation audit](STAGING-ALPHA9.md) independently verified the original stored body before native editing.
- **Saved and revision.** A repeatable-read, read-only SQL transaction on the verified staging application returned unfiltered bytes. SQL and local lengths and SHA-256 values agreed. The same unpublished page, title, author, marker, reservation, modification times and single regular child revision matched the prior evidence. There were no autosave rows. The transaction ended with a verified rollback.
- **Metadata.** Reconstructed the three-key before snapshot from the creation audit. Its two total rows were the active Builder status and operation marker, establishing absence of both other diagnostic keys. Passed absence as empty lists. The after snapshot used raw row strings directly from storage, including the serialized Page Options bytes. No defaults, deserialization or filtering were applied. The operation marker matched the reservation. The lock and last-editor keys were present. These three rows were excluded from CLI input.

## CLI result

| Measurement | Observed |
| --- | --- |
| Approved / saved / revision | 843 / 1,241 / 1,241 bytes |
| Body and revision | `body_bytes_match=false`, `revision_bytes_match=true` |
| Ordered hierarchy | 13 opening nodes on each side, `hierarchy_match=true` |
| Text, HTML and whitespace between tags | `text_html_gap_bytes_match=true`, no changed gap positions |
| Attribute changes | 24 added, zero removed, zero modified |
| Residual tag syntax | No changes after stripping the exact added attributes in memory |
| Decision | `body_classification=requires_review`, `requires_review=true` |
| Limits | `semantic_equivalence_verified=false`, `write_authorized=false` |

The check asserted the entire set of node, tag, attribute, change kind and classification tuples. All changes belonged to `fusion_builder_column`. Each column added `layout`, `first`, `last`, `min_height`, `hover_type`, `link` and `border_position` as `reviewed_column_addition`. Each also added `background_blend_mode` as `nondefault_blend_override`. Independent byte comparison confirmed the value was `overlay` in all three cases. The CLI reports names and classifications while withholding the values.

| Zero-based node | Reviewed | Blend overrides | Added bytes |
| --- | ---: | ---: | ---: |
| 2, only column in row one | 7 | 1 | 132 |
| 7, left column in row two | 7 | 1 | 133 |
| 10, right column in row two | 7 | 1 | 133 |
| **Total** | **21** | **3** | **398** |

The byte counts per column are independent cross-checks. Reapplying only these additions in memory reproduced both stored bodies exactly. Removing them recovered the original 843 bytes. Original desktop and small-screen widths were unchanged. Medium width remained implicit. The selected setting still inherited the large width.

| Diagnostic metadata key | Before rows | After rows | CLI state | Stored size after |
| --- | ---: | ---: | --- | ---: |
| `fusion_builder_status` | 1 | 1 | `unchanged` | 6 bytes |
| `_fusion` (Page Options) | 0 | 1 | `added` | 546 bytes |
| `_wp_page_template` | 0 | 1 | `added` | 13 bytes |

Metadata status was `changed` and `active_builder_status_verified=true`. The explicit template remains reviewable even when it matches the configured preference. The CLI cannot establish visual equivalence.

## Offline controls

All variants used in-memory copies. No alternate body or metadata was sent to WordPress. The CLI returned none of the tested private text, bodies, raw Page Options and template values, plan hash or reservation key.

| Control | Result |
| --- | --- |
| Omit the three overlays from saved and revision, keep real metadata | 1,145 bytes, 21 reviewed additions, zero blend caveats. Metadata alone required review. |
| Keep all overlays, hold metadata at baseline | Three blend caveats independently required review. |
| Omit overlays and hold metadata at baseline | `reviewed_column_additions_only`, review flag cleared. |
| Identical source, revision and baseline metadata | `byte_identical`, review flag cleared. |
| Mismatched or omitted revision on the reviewed-only case | Review required in both cases. Revision match was false or null respectively. |
| Append a newline or change one small-screen width in separate cases | Detected gap 26 or a modified `type_small` at node 2. Both required review. |
| Supply only one metadata snapshot | Exit 1, empty standard output and a generic refusal on standard error. |

Neither authority nor semantic equivalence was asserted in any successful run. Syntax checks for the CLI, comparator and test passed. The native-save comparison, draft-plan and lossless-parser regression suites also passed.

## Installed PHP file investigation

The desktop Builder archive's `inc/class-fusion-builder.php` matched the Git blob in the private licensed reference repository. The installed Builder header still reported 3.17.3. Its main plugin file, readable backend modules and distributed JavaScript bundle matched the archive byte for byte.

- **File comparison.** The licensed file has 317,539 bytes and 8,703 LF lines. The installed copy has 335,467 bytes and 8,926 CRLF lines. Of the 17,928 extra bytes, 8,926 are carriage returns. Converting line endings in memory leaves a 9,002-byte difference across 17 change groups.
- **Behavior affected.** PHP tokenization found 85 identical named function bodies after line-ending normalization, seven changed, four added and none removed. The differences concern the content filter, parameter and HTML processing, URLs, dynamic data, JSON normalization and code blocks. The `content_save_pre` registration, shortcode defaults, metabox save handler and empty-attribute configuration lines matched. The installed filter processes content in passes and has additional checks for normalized values. This could matter for other content. The earlier offline JavaScript reproduction already accounts for this fixture's entire expansion.
- **Timeline.** The 17 December staging plugin backup matched the licensed file. The current file's modification and status-change times both fall at 20:49:51 UTC on 26 December, four days after the draft test. The 28 and 30 December backup members match the current file exactly. The 22 December plugin archive was unavailable in the checked backup set. The exact PHP bytes present at save time cannot be established from these copies.
- **Patcher evidence.** The stored applied list grew from two IDs in the 17 December database backup to four by 27 December. Later snapshots and current storage agreed. The application log records a visit to Patcher, a submission from that page to the WordPress options handler at 20:49:50 UTC on 26 December, and a return to Patcher three seconds later. The route matches the individual patch form in `class-fusion-patcher-admin-screen.php` lines 350–355. The installed form, application and filesystem handlers matched the licensed copies. The affected file was the only PHP, JavaScript or CSS file in the three Avada component directories with a modification time within one minute of the change.
- **Attribution limit.** The [Avada Patcher](https://avada.com/documentation/avada-patcher/) supports fixes between releases. The local implementation can also mark a patch applied manually (`class-fusion-patcher-admin-screen.php` lines 397–428). The checked SQL snapshots contained no cached file manifest and the live options table held no temporary patch contents. A version-only vendor catalog request returned HTTP 403. No license data was sent. The evidence strongly supports Patcher activity, but does not bind either new ID to an authenticated vendor file digest.

Preserve both PHP copies. To close provenance, compare the installed bytes with a versioned vendor patch artifact or checksum specifically covering this file. Keep exact creation checks and the [write gate](../WRITE-GATE.md) unchanged. This validation made no staging changes, opened no editor, installed no plugin and enabled no writes.
