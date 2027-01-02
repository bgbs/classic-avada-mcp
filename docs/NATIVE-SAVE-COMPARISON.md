# Native editor save comparison — offline diagnostic

The [licensed alpha.9 investigation](testing/STAGING-NATIVE-SAVE-ANALYSIS.md), commit 4e4da41, explained the 843-to-1,241-byte increase. The draft and revision match. All added bytes are column attributes, including three nondefault blend overrides. The native editor also persisted Page Options and a template. This is content/structure preservation with styling caveats, not proof of identical rendering.

## Contract

Use the pure NativeSaveComparison class or the repository-only CLI:
 
    php tools/compare-native-save.php < private-native-save-input.json

No WordPress bootstrap, database/network connection or file mutation. Do not commit the input, original content, raw metadata or output containing private identifiers. The CLI accepts one bounded JSON object:
 
- approved: independently verified original raw shortcode string from the sparse draft compiler.
- saved: unfiltered raw stored post_content string.
- revision: optional raw stored revision body; absence is not a match.
- before_meta and after_meta: optional pair of objects with exactly fusion_builder_status, _fusion and _wp_page_template keys. Values are lists of raw stored row strings; [] means no row. An explicit empty string is different. No unserializing, default resolution or filtering.

The output identifies exact body and revision equality, hierarchy match, exact inter-tag gap bytes (including HTML/text/whitespace), per-node added/removed/modified attribute names and classifications, tag lexeme changes, and selected metadata row counts and states. Node indices and gap positions are zero-based. It deliberately does not return raw content or attribute/metadata values. It is bounded to 64 KiB for the approved compiler body, 128 KiB for each saved/revision body, 96 opening nodes and the five reviewed generated draft shortcode types. The approved side must match the sparse Flex compiler layout; arbitrary existing Builder pages, unknown or escaped shortcodes, invalid nesting, duplicate attributes and other ambiguous shapes are not supported. A structural difference may prevent positional comparison; it is not repaired.

## What is recognized

Only exact column additions reviewed for Builder 3.17.3 are classified as reviewed_column_addition: layout equal to the original type, first/last matching the actual row sibling positions, empty min_height and link, hover_type=none and border_position=all. Added background_blend_mode=overlay is classified separately as nondefault_blend_override and always requires review. Any other addition, removed/changed original attribute, altered tag syntax, text/HTML/gap bytes or hierarchy difference is not accepted as a reviewed-only change. Removing the exact added attribute lexemes in memory must reconstruct the original opening tag; existing ordering, quote and whitespace changes are reported rather than silently normalized.

The diagnostic compares _fusion and _wp_page_template as opaque row bytes; an addition or change remains reviewable even if a template matches a site default. Multiple rows are ambiguous, and missing snapshots or a missing revision are incomplete evidence. It also checks the active Builder status. Compare the actual post identity, status, title, author, operation marker, reservation, selected site options, locks and revision identity separately through the existing independent storage procedure. Do not infer unchanged outer spacing or effective defaults from this report.

## Tests and limits

The synthetic test constructs the same three-column/13-node topology using independent sample copy. It verifies 24 additions totaling 398 bytes, 21 reviewed additions and three overlay caveats. It exercises omitted overlays, removal of empty attributes, changes to text/HTML, widths, positions, heading level, backgrounds and link, attribute ordering/quoting, unknown tags, duplicate attributes, revision mismatch and metadata absence/addition/ambiguity. No licensed JavaScript or private page content is included.

This is diagnostic evidence only. It never returns semantic_equivalence_verified or write_authorized as true. Do not use it to bypass exact creation checks, stale-state detection, write grants or recovery prerequisites. Effective rendering, settings inheritance, installed source provenance, broader native editor states and existing-page editing remain separate verification work.
