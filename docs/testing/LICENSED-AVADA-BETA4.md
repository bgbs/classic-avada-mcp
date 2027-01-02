# Beta 4 · Native design controls and dynamic data

## Scope

This run used an isolated loopback WordPress 7.2 site with PHP 8.4.27, Avada 7.17.3, Builder 3.17.3, Core 5.17.3, WordPress MCP Adapter 0.7.4 and the standard Classic Avada MCP ZIP. Chromium used an authenticated administrator session. The database accepted local socket connections only. Outbound browser requests, WordPress HTTP, mail and cron were blocked. A separate SQL reader had SELECT access only. The lab used synthetic content and the original licensed packages.

The local companion was packaged separately and stayed inactive. The site exposed 27 tools. Neither change receipts nor design previews authorized a save. No hosted site, commercial source file or third-party field provider was changed. No hosted deployment or persistent editing approval follows from these results.

## Control discovery

The registry returned 144 definitions. The design preview policy considered 23 tags. Probing one minimal paired instance of each produced 303 design controls across 21 tags, counting the same attribute separately for each tag. Of those, 106 were medium or small variants and 104 had conditional metadata. The two post title binding choices are separate. These counts measure discoverability on these definitions. They do not measure how many settings will be visible or effective in a particular layout.

| Native family | Design controls per element |
| --- | --- |
| Container, Row, Column | 33, 0, 43 |
| Inner Row, Inner Column | 5, 43 |
| Title, Text Block, Button | 6, 25, 27 |
| Image Frame, Separator, Image | 6, 7, 0 |
| Alert, Checklist, List Item, Icon, Person | 9, 8, 2, 12, 2 |
| Content Boxes, Content Box | 15, 5 |
| Tabs, Tab | 19, 1 |
| Table, Tagline Box, Post Cards | 22, 8, 5 |

A compound control such as padding exposes only approved component names. Responsive expansion requires evidence of each stored key, and an explicit field overrides an inferred variant. A responsive column width uses a restricted fraction list. Desktop grid conversion, raw binding payloads and editor-only placeholders such as the Table margin placeholder are outside this policy.

## Reproduce a signed preview

1. Call `classic-avada-inspect-page` and select the original byte offsets from its items. Structural targetability and design controls are independent.
2. Call `classic-avada-inspect-element-attributes` for each selected offset. Use the original hash throughout the batch. A present blank attribute still requires replacement.
3. Call `classic-avada-preview-element-attributes` with the page ID, source hash and up to 20 edits. For example, if the container starts at byte zero and has no small top padding, an edit is `{"op":"add","offset":0,"attribute":"padding_top_small","value":"16px"}`. Omitting the operation means replace.
4. For an eligible plain Title or Text Block, the only binding proposal is `{"op":"bind","offset":420,"attribute":"element_content","value":"post_title"}`. Substitute the actual offset. A binding must be the only edit to that element. Existing dynamic references are protected.
5. Call `classic-avada-verify-change-receipt` using `page-attributes`, the page ID, both hashes, the original edits as `operations` and the receipt. Reject a changed snapshot or a failed verification. Do not treat a verified receipt as a write grant.

## Evidence from the licensed runtime

The control page passed nine existing calls covering page, attributes and Page Options inspection, preview and receipt verification. The new layout had one Flex container, one row, two equal columns and 13 shortcode nodes including the nested List Item. The HTTP client inspected all 13 offsets.

The 749-byte input produced a 1,325-byte proposal. The client requested 18 explicit design additions and two post title bindings on separate elements. The signed receipt verified without write support. A second calculation inside the private lab regenerated the identical proposed SHA-256 digest. The HTTP result omitted the full source and encoded binding payload.

Twelve negative requests failed as expected. They covered negative padding, desktop column conversion, non-heading Title size, a link edit, an ACF binding request, a caller-supplied binding payload, adding a present width, an unregistered responsive color, an out-of-range icon size, replacing absent padding, changing the signed operations and combining a binding with a style on the same element.

Independent SQL snapshots matched before and after previews, including the parent, revisions, metadata, selected settings, draft ledger and a separate page. These are point-in-time comparisons of selected rows. They cannot exclude transient writes, unrelated logging or changes to every table.

### Native save and reopen

For the browser comparison only, an operator-side WordPress API call prepared the synthetic draft from the verified proposal. This separate fixture step created one matching revision. It required no MCP write tool. The native backend opened the active Builder with two columns, eight visible modules and 12 top-level Builder models including the layout. The List Item was nested inside its Checklist.

One native Save Draft and a fresh reopen produced the following results.

| Check | Observation |
| --- | --- |
| Stored content | 1,572 bytes, an increase of 247 bytes. The second revision matched the stored bytes. |
| Original settings | All 20 proposed values survived exactly, including both encoded dynamic references. No original attribute was removed or changed. |
| Column serialization | Each column gained `layout`, `background_blend_mode`, `first`, `last`, `min_height`, `hover_type`, `link` and `border_position`. The two explicit `overlay` blend values deserve review on layouts with background imagery. |
| Icon serialization | Avada changed the empty enclosing Icon to a self-closing shortcode. The parser still located its size and previewed a replacement. |
| Hierarchy and body | Same ordered elements and parents. Text, fallback content and whitespace matched after accounting for opening tags and the removed empty Icon closing tag. |
| Metadata | Native initialization added Page Options. The full-width template and active Builder status remained set. After leaving Live Builder the lock was absent and the post-save content, metadata and revision snapshots still matched. |
| Protection | Reinspection recognized both post title references. Both had zero editable controls. Styling each bound target and verifying the old proposal against the changed draft were refused. |

### Browser rendering

The ordinary authenticated draft preview was measured in Chromium before and after the native save. Both readings agreed. The desktop Live Builder iframe also rendered both post title bindings. No Live Builder save was attempted.

| Viewport | Container top padding | Columns | Title alignment requested | Computed |
| --- | --- | --- | --- | --- |
| 1,440 px | 48 px | Two, 624 px each | Left | Left |
| 900 px | 32 px | Stacked, 874 px each | Center | Left |
| 390 px | 16 px | Stacked, 343 px each | Right | Left |

The H3, title color, large Button, success Alert with 12 px top padding, Checklist and list icon colors rendered as requested. The Text Block bottom margin became 13 px on the phone. Both bound elements showed the synthetic page title. The circle Icon kept a native size of 37 and rendered a 32.56 px glyph. The Button's small-screen center class was present but its wrapper remained start-aligned.

### Responsive alignment limitation

The generated alignment classes existed. The small and medium CSS media queries both had a maximum width of zero. None of their alignment rules applied in the tested viewports. A separate bootstrap trace first observed these zero-width query values by `after_setup_theme` priority 11. They persisted through `wp_loaded`, when the settings getters returned 640 and 1024. The two visibility settings were absent in stored theme options.

The licensed Builder captures query strings during initialization and emits alignment styles later. Other responsive styles can obtain breakpoints separately. This suggests an initialization-order problem on the fresh installation. The exact early getter calls were not instrumented. No vendor fix, global settings change or cache purge was attempted. Confirm computed alignment on the intended installation before relying on the visual result.

The final ZIP adds a warning for the observed zero-width symptom on responsive Title, Text Block and Button alignment. Control inspection exposes `render_warning`. Both preview and receipt verification report affected offsets and attributes in `preflight.render_warnings`. These diagnostics reflect the current request. They are separate from the signed source and cannot establish successful rendering.

A fresh synthetic control with the same input bytes exercised the final ZIP over HTTP. The 20 edits regenerated the identical proposed digest, the 12 refusals repeated and all independent snapshots matched. The preview and verification flagged exactly the two Title alignments and one Button alignment in the proposal. The browser save was performed on the preceding build before adding the diagnostic. The final ZIP was checked against that saved draft without another native save.

## Package integrity and limits

- The final installation matched all 33 files in the standard ZIP. Rechecks matched 4,127 WordPress files, 4,738 licensed files, 331 Adapter files and the separate 41-file reviewed list.
- Standard ZIP SHA-256 `5b79e711a0db36f30a6216a32c99801567b8f3c57e8d6f55a25e49bd5428dfdf`.
- Local-only companion ZIP SHA-256 `2a8fef78f4b906af8d00fa52a56fc6885c3c699f458ad483f3c80a56f58f5263`. Packaging was checked. This run did not exercise companion persistence.
- ACF was absent. A synthetic compact ACF text reference exercised the redaction and refusal checks. No field names, values, provider callbacks or option pages are required. Actual ACF resolution remains unverified.
- No new write route is included. Element discovery, source preservation and visible rendering are distinct results. The remaining native alignment issue calls for a comparison of captured and effective breakpoints on another isolated licensed installation before assuming wider compatibility.
