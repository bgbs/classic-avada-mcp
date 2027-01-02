# Alpha.9 native save analysis

**30 December 2026 UTC · Read-only follow-up to the [controlled draft test](STAGING-ALPHA9.md)**

**The saved draft and its only revision are byte-identical.** Both contain 1,241 bytes. The entire 398-byte increase over the approved 843 bytes consists of eight attributes added to each of three opening column tags. No text, HTML, heading level, responsive width or shortcode relationship changed.

Builder’s backend serialization explains the difference. Seven additions per column repeat defaults or record layout and position. The eighth, `background_blend_mode="overlay"`, is a nondefault styling choice. It has no background image to blend in this fixture, but could matter if one is added. The native sequence also persisted a page template that can affect the outer layout. Treat this as a **content and structure match with a byte mismatch and two styling caveats**.

## Evidence and method

- Recompiled the exact privately approved input with the [alpha.9 compiler](../../src/Avada/DraftPlan.php) from `6e05616` using local schema stubs for the required fields and heading levels. The compiler and test definitions matched that commit. The resulting 843-byte source produced the full canonical plan hash in the completed, verified [creation record](../../src/Foundation/DraftWriteLedger.php). The operation marker, draft, author and record agreed. The original independent SQL check had already confirmed those bytes immediately after insertion. The approved baseline is therefore a verified reconstruction.
- Confirmed the staging application, both stored URLs and the staging classification. Read the raw page, child revision, metadata and selected setting indicators in InnoDB repeatable-read transactions. Checked the read-only and transaction flags at both boundaries and verified rollback. Decoded the stored bytes without WordPress content filters. Local lengths and SHA-256 values agreed with SQL for each body.
- Parsed ordered tag pairs, nesting, quoted attributes and every intervening byte. An in-memory check inserted the observed additions into the approved source and reproduced both stored bodies exactly. Removing just those additions in memory recovered the approved source exactly. The investigation used no editor session or MCP write grant. It made no website changes.

| Source | Body bytes | Opening tags | Closing tags | Text and gaps | Attributes |
| --- | ---: | ---: | ---: | ---: | ---: |
| Approved reconstruction | 843 | 431 bytes | 255 bytes | 157 bytes | 14 |
| Current unpublished draft | 1,241 | 829 bytes | 255 bytes | 157 bytes | 38 |
| Only child revision | 1,241 | 829 bytes | 255 bytes | 157 bytes | 38 |

Both stored rows matched the approved page title exactly, had the same author, and had empty excerpts and filtered-content fields. The child has status `inherit` and WordPress’s standard revision name. There was no autosave row. Its timestamp was 22 December at 19:11:30 UTC. The draft's modification timestamp was 19:12:15 UTC. **The expanded body was already present in the revision.** The later page state has zero byte differences from it.

WordPress 7.2 saves a revision from the updated post (`wp-includes/default-filters.php` lines 451–452 and `wp-includes/revision.php` lines 109–142, 219 and 373–376). An author's preview of an unlocked draft can also pass through the edit path (`wp-admin/includes/post.php` lines 2103–2132). The 45-second interval cannot by itself identify the request responsible for the later timestamp. The evidence does not support a further body change between the revision and the current page.

## Complete shortcode comparison

All three sources contain the same 13 balanced nodes in the same order. Two `fusion_builder_container` nodes retain `type="flex"`, each with one attribute-free `fusion_builder_row`. The first row has one column and the second has two. Each column has one `fusion_title` followed by one `fusion_text`. All three titles retain `title_type="text"` and sizes 2, 3 and 3 respectively. The Text Block opening tags remain attribute-free.

Only the three `fusion_builder_column` opening tags grew. The offsets below are zero-based byte positions. Values in the existing `type` and `type_small` attributes did not change.

| Column | Start, approved → saved | Tag bytes | Existing `type` | Added `layout` | Existing `type_small` | Added `first` | Added `last` |
| --- | --- | --- | --- | --- | --- | --- | --- |
| First row, only column | 58 → 58 | 51 → 183 (+132) | `1_1` | `1_1` | `1_1` | `true` | `true` |
| Second row, left | 378 → 510 | 51 → 184 (+133) | `1_2` | `1_2` | `1_1` | `true` | `false` |
| Second row, right | 583 → 848 | 51 → 184 (+133) | `1_2` | `1_2` | `1_1` | `false` | `true` |

The five other additions were the same on every column.

| Attribute | Saved value | Interpretation in Builder 3.17.3 |
| --- | --- | --- |
| `background_blend_mode` | `overlay` | PHP default is `none`. Builder can emit a different CSS blend value. No column image or gradient was supplied. |
| `min_height` | Empty string | Matches the default. No new height constraint. |
| `hover_type` | `none` | Matches the default. No hover effect selected. |
| `link` | Empty string | Matches the default. No link destination. |
| `border_position` | `all` | Matches the default. No border width was added. |

- **Order and syntax.** Each saved column has `type`, `layout`, `type_small`, `background_blend_mode`, `first`, `last`, `min_height`, `hover_type`, `link`, `border_position` in that order. No original attribute was removed, renamed, duplicated, reordered relative to another original attribute or given a different value. No other tag changed.
- **Responsive behavior.** Large widths remain full, half, half. Small widths are explicitly full for all three columns. `type_medium` is absent throughout. The current stored medium-width setting is `inherit_from_large`, so medium widths resolve to full, half, half under the standard Flex code (`inc/class-fusion-column-element.php` lines 2019–2036). This is a settings and source check. The earlier visual test covered desktop and phone width only.
- **Formatting and copy.** All 27 segments before, between and after the 26 tags are byte-identical. Six contain the original heading and paragraph text, and 21 are empty. No HTML elements, paragraph wrappers, line breaks, entity conversions or text whitespace changes appeared. Spaces rose from 36 to 60, exactly one separator for each new attribute. There were no tabs, carriage returns or newlines. Double quotes and equals-sign formatting were preserved.

## Why native Builder produced these bytes

Compared 30 selected installed files with the licensed Builder 3.17.3 and Avada 7.17.3 archives. **29 matched byte for byte**, including the backend JavaScript modules, distributed Builder bundle, column renderer, relevant CSS and theme template and metabox code. Builder’s `inc/class-fusion-builder.php` differed, including `filter_post_content` on `content_save_pre`. The settings lines, shortcode-default handler and metabox save handler used here matched. The origin of the file difference was not established. The offline JavaScript test accounted for all 398 bytes. This does not establish exactly which filters ran during the save.

1. **Rebuilding on load.** In Builder `js/app.js` lines 3001–3018 and 4272–4356, the backend parses the layout, calculates legacy spacing and writes generated shortcodes back to the editor. Saving without manual changes can therefore serialize a different string.
2. **Widths and positions.** The parser maps the column's `type` to the model's `layout` and retains it among the parameters (lines 3445–3454). The row pass sets Boolean first and last positions (lines 3108–3136). The column serializer emits `type` from the model, then retains the matching `layout` parameter. Flex uses the actual widths. Legacy position classes belong to the non-Flex branch (`inc/class-fusion-column-element.php` lines 754–795 and 2019–2055).
3. **Explicit defaults.** Builder `js/views/view-column-base.js` lines 236–302 fill missing compatibility fields and serialize parameters in order. The current Builder settings have no `remove_empty_attributes` entry. The installed PHP fallback is off (lines 3102 and 3167 of `inc/class-fusion-builder.php`), consistent with the two empty attributes. Column defaults are in `inc/class-fusion-column-element.php` lines 181–422.
4. **Nondefault blend.** The legacy background check in `js/app.js` lines 3318–3331 distinguishes an empty string from a missing value. An omitted color can yield a null alpha through the palette helper and WordPress jQuery Color. JavaScript treats that alpha as less than one and strictly different from numeric zero. A missing image also passes the comparison against an empty string. This can set `overlay` on a sparse column. The palette path is in `inc/lib/inc/fusion-app/assets/js/awbPalette.js` lines 180–188 and 293–345. The PHP renderer defaults to `none`, checks for an image in its own fallback and can emit a blend CSS variable for an explicit override (column class lines 221, 1079–1080 and 1636–1637).
5. **Offline reproduction.** An isolated offline test ran the matching licensed parsing, position and serialization sections with minimal model helpers, a simulated null alpha and empty attributes retained. It reproduced all three saved tags exactly. Substituting zero or one for alpha omitted all three overlays and yielded 1,145 bytes. Removing empty attributes instead yielded 1,175 bytes. This supports the proposed mechanism without claiming a live trace of the earlier browser session.

## The two previously unclassified metadata rows

The draft still has six metadata rows. The original active Builder status and operation marker remain, alongside one edit lock, one last-editor entry and the two rows below. No child revision metadata rows were found. Metadata is separate from the 398-byte content delta.

**`_fusion`** contains a 546-byte serialized Avada Page Options array with 14 top-level entries. The licensed theme's `includes/metaboxes/metaboxes.php` lines 59 and 359–390 handle Page Options at save. The stored values include explicit defaults and empty placeholders. No custom text, media URL or new shortcode is present in this array.

| Fields | Observed values |
| --- | --- |
| `bg_full`, `content_bg_full` | Both `no` |
| `bg_repeat`, `content_bg_repeat`, `page_title_bar` | All `default` |
| `main_padding` | Top and bottom both empty |
| `page_transitions`, `container_hundred_percent_animation` | Both empty |
| `show_first_featured_image` | `yes` |
| `slider_type`, `wooslider` | `no` and `0` respectively |
| `slider_visibility` | `small-visibility,medium-visibility,large-visibility` |
| `seo_index`, `seo_follow` | Both `auto` |

**`_wp_page_template`** contains `100-width.php`. The stored Avada page template preference is `100_width`. When the editor opens a page with no template, the shared Avada library can preselect that template in memory (`includes/lib/inc/class-fusion.php` lines 188 and 472–477). WordPress presents it in the template dropdown and persists a submitted valid selection (`wp-admin/includes/meta-boxes.php` lines 1034–1065 and `wp-includes/post.php` lines 5401–5412).

This is expected native behavior with a potentially meaningful layout effect. The explicit template can affect the outer wrapper and inherited padding, separately from the container's interior width and responsive column fractions (Avada `includes/class-avada-layout.php` lines 193–226 and Builder `shortcodes/fusion-container.php` lines 1225–1262). The prior preview showed the intended layout after saving. No pre-save rendering baseline proves identical outer spacing. The two new rows are consistent with the native editor sequence, but the snapshots cannot assign each row to an individual request.

## Recommendation

Keep the exact creation-time byte check. Test native saves separately using a structural comparison that also reports explicit styling and template changes. Add regression cases for absent versus empty backgrounds, both empty-attribute settings and template selection. Do not silently discard the blend override or template difference. The draft, revision, reservation and previous report remain intact for review. No new write is required to explain this mismatch.
