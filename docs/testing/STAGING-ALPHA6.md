# Alpha.6 licensed staging retest

**17 December 2026 (Mountain time)** · [Candidate 1761f5e](https://github.com/bgbs/classic-avada-mcp/tree/1761f5eda6c25c6af26bc9a0972349d16785ccc6) · [Retest guide](../STAGING.md#alpha6-dependency-structure-and-styled-page-previews) · [Write prerequisites](../WRITE-GATE.md#prerequisites-read-only)

**Keep writes disabled.** All 138 batched schemas matched individual reads. The three Post Cards conditions retained their groups, and 13 previously blocked styled nodes became eligible for in-place previews. Three proposals passed receipt verification. All 17 MCP snapshot comparisons matched.

The retest could not independently check storage, confirm a usable backup and restore route, compare the live editor or exercise a non-admin account. Neither this installation nor the exact 7.17.2 / 3.17.2 / 5.17.2 target suite is certified.

## Registry and schema batching

The authenticated endpoint reported **0.4.0-alpha.6**, WordPress **7.2**, PHP **8.4.28**, Avada **7.17.3**, Builder **3.17.3** and Core **5.17.3**. All three Avada components were active and the adapter was available. All 25 abilities were marked read-only and non-destructive. `get-element-schemas` was the one addition since alpha.5. The retest exercised 16 distinct abilities, with `write_tools_enabled=false` and `compatibility_verified=false`.

The passive `get-context` call reported `registry_global_absent` and `not_requested`. Both native helper checks were true. On demand, both list pages and all 20 inventory batch calls reported `native_helper_ready` with `registry_ready=true` on the list. The `fusion_builder_before_init` and `fusion_builder_wp_loaded` actions each fired once per request. The requests ran outside the admin screen context with `initialization_forced=false`. The inventory returned 100 and 38 unique sorted IDs with **3,418 fields** in total.

| Discovery pass | Calls | Sum of call times | Median | Range |
| --- | ---: | ---: | ---: | ---: |
| List pages | 2 | 6.117 s | 3.058 s | 1.555–4.562 s |
| Batches including deferred IDs | 20 | 33.285 s | 1.596 s | 1.387–2.337 s |
| Individual schema calls | 138 | 467.654 s | 2.726 s | 1.159–28.641 s |

The client timed each HTTPS MCP call through response parsing. The sums exclude session setup and separate controls. Network and staging load varied, and the individual pass overlapped other read-only checks. Batching saved **118 requests (85.5%)** on this inventory. Every batch still initialized the registry. These figures do not isolate server execution time.

- The client requested 18 groups of up to eight IDs and followed `remaining_ids` twice. The approximately 180 KB item budget deferred five IDs in one group and two in another. No ID was lost or duplicated and no listed item returned an error.
- One group deferred `fusion_post_cards` and `fusion_pricing_table` while returning a later item. Retry the exact list of deferred IDs. Resuming by count can skip or repeat results.
- **138/138** batch items matched the complete individual schema after sorting object keys, preserving types and array order. The distinct field counts and `render_shortcode_registered` flags matched the list. IDs and field counts agreed with the alpha.5 inventory. All schemas were labeled `partial_native_projection` with `full_editor_processing_verified=false`.

### Batch controls and exact errors

A one-ID batch matched the inventory result. A separate eight-ID control interleaved six WooCommerce IDs absent from the registry between Title and Text. It took 44.566 s, returned both valid schemas unchanged, preserved order and reported six per-item `element_unavailable` errors. No ID was deferred. An individual lookup of each absent ID returned the error below. No registered item triggered `schema_exceeds_batch_budget`, so that case remains unverified on staging.

| Control | Exact response |
| --- | --- |
| Empty array | `Ability "classic-avada/get-element-schemas" has invalid input. Reason: input[elements] must contain at least 1 item.` |
| Duplicate IDs | `Ability "classic-avada/get-element-schemas" has invalid input. Reason: input[elements] has duplicate items.` |
| Nine IDs | `Ability "classic-avada/get-element-schemas" has invalid input. Reason: input[elements] must contain at most 8 items.` |
| Individual absent element | `Element not found in the current runtime registry.` |
| Anonymous initialization | `HTTP 401 The REST API has been restricted to authenticated users.` |

## Dependency coverage and color defaults

Of **1,460** fields with dependencies, 1,444 reported a complete projection and **16** reported an incomplete one. 29 expressions contained nested groups. All reported `dependency_evaluation_supported=false`. The 39 unsupported nodes exposed only their kind and reason (35 `unsupported_comparison_value`, 4 `unsupported_or_protected_reference`). All occurred in incomplete expressions. No root OR expression exposed legacy flat hints.

| Reference type | Rules, counting repeats |
| --- | ---: |
| Local field | 2,610 |
| Composite component | 24 |
| Ancestor container | 34 |
| Parent | 17 |
| Editor context | 7 |
| Unresolved in REST | 17 |
| **Total** | **2,709** |

**A complete expression can contain unresolved references.** The 17 unresolved rules were explicitly labeled `unresolved_in_rest_projection` across 17 expressions marked complete. The [reference resolver](../../src/Foundation/RegistryInspector.php#L111-L136) annotates resolution after building the expression. Clients must check each reference, respect incomplete nodes and leave evaluation to the editor. Expose a separate resolution status to prevent clients from treating structural completeness as permission to act.

<details>
<summary>Elements with incomplete or unresolved dependency expressions</summary>

| Element | Incomplete | Marked complete with an unresolved reference |
| --- | ---: | ---: |
| `awb_post_list` | 1 | 0 |
| `fusion_blog` | 8 | 0 |
| `fusion_builder_column` | 0 | 2 |
| `fusion_builder_column_inner` | 0 | 2 |
| `fusion_builder_container` | 0 | 2 |
| `fusion_builder_row_inner` | 0 | 1 |
| `fusion_content_box` | 0 | 2 |
| `fusion_gallery` | 1 | 0 |
| `fusion_post_cards` | 0 | 7 |
| `fusion_separator` | 3 | 0 |
| `fusion_tagcloud` | 3 | 0 |
| `fusion_tb_post_card_archives` | 0 | 1 |

</details>

Of 515 `colorpickeralpha` fields, 416 declared a default, 266 returned a projected default (212 palette references, 33 hex colors and 21 RGB or RGBA colors), and 150 declared defaults were withheld. The other 99 fields declared no default. No raw default values were retained in the report.

### Grouped and scoped dependencies

All five targeted fields retained their Boolean structure. Each reported `dependency_projection_complete=true`, `dependency_evaluation_supported=false` and zero legacy flat hints. The counts below are the number of comparisons in each branch.

| Field | Observed expression | Result |
| --- | --- | --- |
| Post Cards `out_of_stock` | `any(all(2), all(3))` | Both comparisons in the first group retained native `=`. The second group retained three `!=` comparisons. The reference to `post_type` remained unresolved. |
| Post Cards `autoplay_pause_button` | `any(all(5), all(1))` | Each group retained the original comparisons, including `!=` and `==`. |
| Post Cards `autoplay_pause_button_color` | `any(all(6), all(2))` | Both alternatives retained their additional condition. |
| Column `align_self` | One `==` rule | The reference now identifies `ancestor_container` and the `type` field. |
| Container `border_color` | `any` of four `!=` rules | All four sides resolved as `composite_component` with `component_of=border_sizes`. |

The three Post Cards expressions were absent from [alpha.5](STAGING-ALPHA5.md). The ancestor parameter and composite relationships also resolve the representative scope gaps from that run. No visibility or rendering condition was executed.

### Editor comparison baseline

The live REST responses had the following counts. Responsive flags include projected hints, and stored attribute hints include identifiers from rendering defaults and component fields. They do not establish which controls will appear or be editable.

| Element | Projected fields | Flagged responsive | Stored attribute hints |
| --- | ---: | ---: | ---: |
| Title | 48 | 4 | 94 |
| Text | 20 | 6 | 54 |
| Container | 64 | 15 | 258 |
| Column | 51 | 20 | 272 |
| Table | 26 | 2 | 64 |
| Post Cards | 107 | 6 | 161 |

The licensed 3.17.3 reference gates additional parameter and responsive processing on editor context (`inc/shortcodes.php`, around lines 32–92). The late-consumer helper initializes the map. A side-by-side comparison of the controls above and the Post Cards conditions still requires an authorized editor trace.

## Styled previews on the original page

The page inspection again returned 91 nodes, 23 eligible insertion columns and no parser diagnostics. **13 of 20 existing title/text nodes** now qualified for guarded in-place changes. None qualified in alpha.5. All 13 exposed nonempty `preserved_attribute_names`.

| Node | Total | Eligible and styled | `replace_text` | `update` existing size | Blocked |
| --- | ---: | ---: | ---: | ---: | ---: |
| Title | 11 | 9 | 9 | 9 | 2 |
| Text | 9 | 4 | 4 | 0 | 5 |

The two blocked titles and two text nodes reported `Leaf has unsupported or potentially shared attributes.` The other three text nodes reported `Leaf has unapproved markup, nesting or unsupported text.` None of the styled nodes advertised move, duplication or removal, and no such operation was submitted.

One eligible styled title and one eligible styled text node were each previewed with replacement text. A third preview changed an existing heading size to a different registered choice. Each call started from an original byte offset and the original page hash. Each response contained one proposed change, a new hash, `persisted=false` and `persistence_enabled=false`. The replacement diffs matched the requested offsets and text. The heading diff changed only the size value in the opening tag.

All three `page-structure` receipts regenerated matching hashes, reported `verified=true` and `write_supported=false`, and indicated no other editor lock. Changing the operation arguments for each receipt returned `Invalid, expired or mismatched receipt.` Changing one character of the original source hash for each preview returned `Stale page snapshot.`

After **each** sequence, the entire inspection, original content hash, 32 Page Options and snapshot matched the baseline. The server withheld full proposed source, so the live checks cover the returned diffs and hashes. The isolated structural tests separately check unchanged surrounding bytes on synthetic content.

### Protected values and saved-state checks

- Global Design still reported `stored_or_default_value_uninterpretable` for `link_hover_color` and disabled its preview.
- The five published forms contained seven protected strings marked `stored_representation_unsupported`. The background, placeholder and border color fields each accounted for two. Border radius accounted for one. The one stored notification summary returned counts and an omission flag only. The single Off Canvas object's settings had no unsupported values.
- Seven menus contained 45 items. Ten Boolean `select` assignments flagged `assignment_encoding_unsupported` and kept three menus ineligible. Four menus were eligible. No form, menu or Global Design changes were proposed.

In addition to the three Page Options comparisons, all 14 before-and-after reads of Global Design, five forms, one Off Canvas object and seven menus matched their original responses and snapshots. The [page snapshot](../../src/Foundation/PageOptions.php) covers the content hash, modification time and projected overrides. [Builder settings](../../src/Foundation/BuilderSettings.php) also fingerprints stored settings. [Global Design](../../src/Foundation/GlobalDesign.php) and [menu](../../src/Foundation/MenuPreview.php) comparisons are limited to their respective projections.

## Integration diagnostics

| `get-context` indicator | Observed |
| --- | --- |
| `woocommerce_loaded` | `false` |
| `product_post_type_registered` | `false` |
| `product_cat_registered` | `false` |
| `product_tag_registered` | `false` |
| `acf_loaded` | `true` |

The rendering registry reported 120 shortcode handlers, with the sample truncated at 100. Of the **138 editor definitions**, 111 reported a registered render shortcode and 27 did not. Counting all render tags and counting registered definitions with handlers answer different questions. No frontend output or ACF field resolution was tested.

<details>
<summary>27 definitions without a render handler in the tested request</summary>

- `awb_categories`, `fusion_audio`, `fusion_blog`
- `fusion_builder_blank_page`, `fusion_builder_form_step`, `fusion_builder_next_page`
- `fusion_dropcap`, `fusion_flickr`, `fusion_flip_box`
- `fusion_flip_boxes`, `fusion_image_hotspot_point`, `fusion_image_hotspots`
- `fusion_lottie`, `fusion_openstreetmap`, `fusion_openstreetmap_marker`
- `fusion_pricing_column`, `fusion_pricing_table`, `fusion_scroll_progress`
- `fusion_soundcloud`, `fusion_syntax_highlighter`, `fusion_tagcloud`
- `fusion_tb_author`, `fusion_tb_comments`, `fusion_tb_related`
- `fusion_tooltip`, `fusion_twitter_timeline`, `fusion_vimeo`

</details>

In the Global Layout and seven named layouts, four of 14 stored conditions referred to types outside the 19-entry catalog. Those types were `singular_product`, `archive_of_product`, `product_cat` and `product_tag`. Keep the stored rules intact and recheck availability in an authorized environment where the integration is loaded.

A live reinspection of 12 Layout Sections and six Post Cards returned **197 tag occurrences**. Of these, 190 had both a definition and a handler, six had neither and one had only a definition. Every registration result agreed with the inventory.

The missing WooCommerce tags were `fusion_tb_woo_notices`, `fusion_tb_woo_rating`, `fusion_tb_woo_short_description`, `fusion_tb_woo_cart`, `fusion_tb_woo_reviews` and `fusion_tb_woo_price`. All six were absent from the inventory. Builder 3.17.3 checks for WooCommerce before loading its template components and uses registration, public/queryable and archive checks for condition availability (`inc/class-fusion-template-builder.php`, around lines 2277 and 3207–3361). The observed runtime explains why those definitions can be missing here. It does not establish whether WooCommerce is installed.

**The saved Scroll Progress setting remains unverified.** `fusion_scroll_progress` had a ten-field schema and `render_shortcode_registered=false`. The same-version licensed reference registers the map separately from the guarded renderer (`shortcodes/fusion-scroll-progress.php`, lines 9–36 and 319–336). The enablement check uses `fusion_builder_settings` → `fusion_elements` and permits a filter (`inc/helpers.php`, around line 2115). Neither the saved membership nor the effective filter result was accessible. A missing callback alone cannot establish that the element is disabled. Check the existing selection and effective setting with an approved read-only trace before changing anything.

## Read-only prerequisites for draft writes

**The [write gate](../WRITE-GATE.md) remains closed.** The retest did not create or change site content, accounts, credentials, configuration or backups. No restore or editor save was attempted. No shortcodes were rendered by the tester. The read-only observations below cannot certify native persistence or rollback.

| Prerequisite | Evidence and limitation |
| --- | --- |
| Licensed environment | The same installation and original published Builder page were available. The tested Avada suite is one patch newer than the branch targets. |
| Staging backup and recovery | No target-specific backup artifact or verified restore procedure was available in the project. The hosting inventory connection exposed no callable tools here. Backup usability and the restore route remain unverified. |
| Independent storage access | The existing pinned hosting SSH helper lacked its configured identity and the connection check returned `Permission denied`. No authenticated staging shell, database profile or authorized WP-CLI alias was available. The 25 staging abilities expose no independent storage reader. |
| Editor comparison | No authorized trace of the same editor session or stored comparison was available for styled Title/Text, responsive Container/Column, Table, Post Cards or a conditional control. REST and a same-version static package review cannot validate editor expansion. No edit screen was opened to avoid introducing a lock. |
| Limited identity | No existing staging non-admin identity was identified. Anonymous denial tests the outer authentication boundary only. Obtain explicit owner authorization for a disposable limited identity in a later test stage. |

The retest obtained no independent checksums or row counts for the post, revisions, `_fusion`, `fusion_builder_status`, relevant options or specialized metadata. MCP responses can miss transient writes, unprojected changes, authentication bookkeeping, caches and callback side effects. The matching snapshots cannot establish that the entire database stayed unchanged.

Before requesting write authorization, verify a recoverable staging backup and a documented restore route. Use a confirmed read-only storage connection to compare private row counts and checksums around the same proposals and receipt calls. Include the page, revisions, the two metadata keys, applicable theme and Builder options, and the selected specialized objects. Separate content and configuration changes from authentication and cache activity. Compare the protected controls with actual editor behavior and test permission denial with a limited account.

## Reproduction checks

The authenticated connection used MCP protocol `2025-06-18`. The targeted tests completed without a transport timeout. PHP 8.5.12 passed syntax checks on 54 files, seven isolated contract suites and all nine registry lifecycle modes. Candidate [Foundation checks](https://github.com/bgbs/classic-avada-mcp/actions/runs/50214889917) and [WordPress MCP integration](https://github.com/bgbs/classic-avada-mcp/actions/runs/50214889951) passed with synthetic fixtures. These checks provide no independent evidence about staging storage.
