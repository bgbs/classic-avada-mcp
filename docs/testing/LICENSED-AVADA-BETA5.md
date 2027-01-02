# Beta 5 · Native layouts, insertion and typography

## Result

The [tested responsive plan](BETA5-LAYOUT.json) generated two Flex containers, two rows, three columns and eight elements. The licensed backend loaded all 15 nodes. After Save Draft and reopen, all 45 original attributes, column order, nesting and text were intact. The serialized bytes changed. The browser measurements below matched before and after that save.

The separate insertion test preserved both original elements, inserted an Alert before the Text Block and appended a Separator. Live Builder displayed the two new elements. All writes used native WordPress or Avada controls on unpublished synthetic drafts in the disposable local site. The plugin exposed 27 read-only tools, and the write gate stayed closed.

## Using the previews

1. Send the [example JSON](BETA5-LAYOUT.json) as the arguments to `classic-avada-preview-draft-page`. Its top-level `layout` value of `responsive` selects the new preview grammar. The original equal-column format continues to work.
2. Review the generated source, counts, warnings and hashes. Submit the original JSON as `plan` together with the returned `policy_snapshot`, `plan_hash` and `receipt` to `classic-avada-verify-draft-plan`. The policy includes the projected fields and storage hints used by the plan. The writer's independent verification path refused the valid responsive proof.
3. For an existing page, start with `classic-avada-inspect-page`. Check `native_insert_elements` and use a column where `accepts_native_insert` is true. Pass the original page ID, hash and an operations list to `classic-avada-preview-page`. The following example uses illustrative offsets. Replace both with byte offsets from the same inspection.

```json
[
  {
    "op": "insert_element",
    "column": 120,
    "before": 320,
    "node": {
      "kind": "alert",
      "content": "Meet by the pier.",
      "design": [{ "attribute": "type", "value": "success" }]
    }
  },
  {
    "op": "insert_element",
    "column": 120,
    "node": { "kind": "separator" }
  }
]
```

4. Verify this second preview with `classic-avada-verify-change-receipt`, kind `page-structure`, page ID, before and after hashes, original operations and receipt. The response contains the proposed insertions and omits the surrounding page source.
5. For styling an existing element, inspect its offset through `classic-avada-inspect-element-attributes` and use its advertised operations in `classic-avada-preview-element-attributes`. Verify the receipt under `page-attributes`. A verified preview provides no write authority.

## Layout and styling limits

- Each container has one desktop row with 1–4 columns. Supported fractions are `1_1`, `1_2`, `1_3`, `2_3`, `1_4` and `3_4`. Each requested breakpoint must have one fraction per column. Exact twelfths ensure each row fills without overflow. Medium and small widths can wrap into multiple complete rows. Unspecified widths use equal desktop columns, native tablet inheritance and a full-width phone stack.
- A responsive plan accepts up to eight containers, eight elements per column, 48 total elements and 65,536 generated source bytes. Each node can have up to 20 checked design entries. CSS strings, arbitrary attributes, embedded shortcodes and dynamic expressions are outside this grammar. Existing dynamic references stay protected.
- A Button must target a same-page fragment. In a new layout the target must match a unique container ID. Insertion on an existing page returns a reminder to check the rendered anchor. A Separator is explicitly self-closing. Only Text Block accepts the reviewed rich-text subset.
- The licensed registry exposed four components of `main_typography` on each of Title, Text Block and Button. The plugin checks the group shape, native mapping, defaults, stored keys and target context. Preview limits are 6–256 px for font size, 0.5–4 for unitless line height and −10 to 25 px for letter spacing. Transforms are `none`, `uppercase`, `lowercase` and `capitalize`. These bounds are plugin policy. No separate device-specific typography controls were evidenced.
- Responsive alignment retains the [Beta 4 warning](LICENSED-AVADA-BETA4.md#responsive-alignment-limitation) where Builder captures zero-width media queries. This run exercised responsive geometry and spacing. It did not establish a fix for the vendor alignment behavior.

## Licensed measurements

The lab used WordPress 7.2, PHP 8.4.27, Avada 7.17.3, Builder 3.17.3, Core 5.17.3, WordPress MCP Adapter 0.7.4 and authenticated Chromium 151. The site listened on loopback. MySQL accepted private socket connections. Outbound HTTP, mail and cron were blocked. Test inputs were synthetic. No third-party website plugins, customer data, hosted connections or commercial source changes were needed.

### Corrected layout

The ordinary authenticated draft preview produced the following CSS pixel measurements. The second container occupied a full row and the Button linked to its rendered ID.

| Viewport | First row columns | Top padding | First column left padding | Button top padding | Text Block bottom margin |
| --- | --- | ---: | ---: | ---: | ---: |
| 1,440 px | 832 and 416 side by side | 52 | 18 | 14 | 0 |
| 900 px | 437 and 437 side by side | 36 | 18 | 14 | 0 |
| 390 px | 343 each, stacked in source order | 18 | 8 | 10 | 16 |

| Element | Font size | Computed line height | Letter spacing | Transform |
| --- | ---: | ---: | ---: | --- |
| Title | 36 px | 46.8 px | 1.5 px | Uppercase |
| Text Block | 18 px | 27 px | 0.5 px | None |
| Button | 16 px | 22.4 px | 1 px | Capitalize |

All twelve measurements matched at each width. The desktop Live Builder iframe agreed on column widths, typography and the anchor. No Live Builder save was attempted.

### Button preset conflict

A control draft added only the Large Button preset to the example. The saved settings survived, but font size computed to 14 px, line height to 17 px and top padding to 13 px on all three screens. Removing the preset in a separate draft gave the expected 16 px, 22.4 px and responsive 14/10 px. Letter spacing and transform worked in both.

Beta 5 refuses combinations of Button size presets with local font size, line height or padding. This includes edits in either order, existing conflicting settings and newly generated elements. Inspection hides the conflicting controls. Unrelated edits can preserve an existing conflict. The two control drafts were prepared before this guard was added. The final installed ZIP rejected the conflicting input and regenerated the exact corrected proposal. The native insertion test used the final ZIP.

### Storage and editor behavior

- Both the independent PHP compiler and authenticated MCP produced the corrected 1,562-byte proposal with SHA-256 `0278438bc6dcc5df8f3ffe61d8c0fcf04fa7bf160f0b776b2076d1a54394b205`. A separate local WordPress fixture step used those bytes. The native save produced 1,961 bytes, a matching revision and no changed or removed original attributes.
- Each of three columns gained eight attributes. They were `layout`, `background_blend_mode`, `first`, `last`, `min_height`, `hover_type`, `link` and `border_position`. The explicit blend setting still merits review on pages with imagery. The editor replaced a single paragraph wrapper with two CRLF sequences at each edge. The inline emphasis and wording remained intact. Normalizing just those two boundaries accounted for every body difference.
- On the independent 316-byte draft, applying the two verified insertions via a local fixture step produced exactly 452 bytes. The native save produced 584 bytes and a second matching revision. It added eight column attributes, retained all nine original attributes in the proposal and preserved the seven-node structure and all body bytes. A stale receipt was refused. Reinspection allowed another insertion preview without saving.
- Reopening and leaving Live Builder released the locks. Content, revisions, template, active Builder status and non-lock metadata matched the post-save snapshots. Independent SQL snapshots with a SELECT-only reader also matched across the read-only previews and refusals, including selected settings, a separate sentinel page and draft ledger. These checks compare selected rows at specific points. They cannot rule out transient writes or logging elsewhere.
- The final run checked a signed responsive draft, legacy draft preview, Button insertion, paired insertion, and a three-element typography replacement on the saved layout. Twelve negative cases covered altered proofs, malformed widths, unsafe or missing fragment targets, unsupported controls, invalid separator content and invalid insertion offsets. The preset conflict and post-change stale proof were additional refusals.

## Package verification

All 34 installed standard plugin files matched the final ZIP. Additional checks matched 4,127 WordPress files, 4,738 licensed files, 331 Adapter files and the 41-file reviewed list. Both ZIPs were built separately. The local companion stayed inactive.

| Package | SHA-256 |
| --- | --- |
| Standard 0.4.0-beta.5 | `772fdde6c2408980f994d208e3076196fa71abbf0344d910134943b4f7b5b5ca` |
| Local editor 0.4.0-beta.5 | `9b3196943c0df7024f4f819d998983cdebe51d4f01d2d417b0e9bdf1472f40b4` |

The report describes the licensed versions and layouts above. Other combinations of controls, editor modes, sites and screen sizes remain unverified. No persistent editing route was enabled.
