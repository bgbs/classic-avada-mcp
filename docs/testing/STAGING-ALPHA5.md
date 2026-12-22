# Alpha.5 licensed staging retest

**17 December 2026 (Mountain time)** · [Development branch candidate 0eba026](https://github.com/bgbs/classic-avada-mcp/tree/0eba0269b52f3dc89564a29764eef616e5bec03d) · [Prior retest](STAGING-RETEST.md)

**Native discovery and positive previews now work on this installation. Keep writes disabled.** The on-demand registry returned 138 definitions. Structural, attribute and Page Options proposals all passed receipt verification. Both Boolean switches accepted numeric zero and one. Nine saved-state comparisons matched. Partial editor schemas, protected page structures, unreadable form values and unverified storage behavior remain open.

The staging endpoint already reported Classic Avada MCP **0.4.0-alpha.5**, WordPress **7.2**, PHP **8.4.28**, and active Avada **7.17.3**, Builder **3.17.3** and Core **5.17.3**. The authenticated connection used MCP protocol `2025-06-18`. The MCP Adapter was available and all 24 advertised tools were marked read-only and non-destructive. The server reported `write_tools_enabled=false` and `compatibility_verified=false`. This targeted retest exercised 16 distinct tools. The 7.17.2 / 3.17.2 / 5.17.2 branch targets remain untested here.

## Registry initialization and complete inventory

The [alpha.5 sequence](../STAGING.md#retest-sequence) ran against the existing installation. The passive `get-context` call found both native helper flags true (`native_helper_available` and `native_helper_reviewed_for_version`). It correctly left the registry absent. Both pages of `list-elements` returned `native_initialization_result=native_helper_ready` with identical diagnostics.

| Observation | Passive context | On-demand element list |
| --- | --- | --- |
| Registry | `registry_global_absent`, type `absent`, zero valid entries | `registry_ready=true`, type `array`, 138 raw and 138 valid |
| Native initialization | `native_initialization_attempted=false`, `not_requested` | `native_initialization_attempted=true`, `native_helper_ready` |
| `fusion_builder_before_init` / `fusion_builder_wp_loaded` | Callbacks present, 0 / 0 firings | Callbacks present, 1 / 1 firings |
| WordPress context | `wp_loaded` fired once, REST, `admin_request=false` | Same |
| `initialization_forced` | `false` | `false` |
| Rendering shortcodes | 120, first 100 sampled | 120, first 100 sampled |

The two requests took **5.652 s** for the first 100 elements and **4.267 s** for the final 38. Timings include transport and request processing. Pagination returned 138 unique IDs in sorted order and no next offset after the second page. The list advertised **3,418 fields** across 133 `fusion_` and five `awb_` entries. The two zero-field entries were `fusion_builder_row` and `fusion_builder_inline`. Both were registered. No request timed out during this retest. The truncated rendering sample cannot establish which definitions have handlers.

### Individual schema checks

`get-element-schema` returned metadata for **138 of 138** listed IDs. Each ID and distinct field count matched its listing. The standard row reported `parameter_definitions_available=false`. Inline reported `true` with an empty field list. The filtered `fusion_form` search returned the same 25 IDs as the inventory.

Every schema identified itself as `partial_native_projection` in `rest_native_definition_projection` context with `full_editor_processing_verified=false`. Individual schema calls took 1.14–53.99 seconds, with a median of 2.38 seconds. These are end-to-end observations on staging.

| Dependency check | Count |
| --- | ---: |
| Fields flagging dependencies | 1,460 |
| Flagged fields exposing no projected rules | 37 |
| Projected references, counting repeats | 2,608 |
| References matching a field on the same element | 2,510 |
| References without a same-element field match | 98 |

<details>
<summary>All 138 native element IDs and projected field counts</summary>

Counts come from <code>list-elements</code>. A zero means an element was registered with no projected fields.

| Group | Elements and fields |
| --- | --- |
| Layout (9) | `fusion_builder_blank_page` (1), `fusion_builder_column` (51), `fusion_builder_column_inner` (51), `fusion_builder_container` (64), `fusion_builder_form_step` (2) |
|  | `fusion_builder_inline` (0), `fusion_builder_next_page` (1), `fusion_builder_row` (0), `fusion_builder_row_inner` (14) |
| Forms (25) | `fusion_form` (5), `fusion_form_checkbox` (12), `fusion_form_consent` (10), `fusion_form_date` (15), `fusion_form_email` (14) |
|  | `fusion_form_hidden` (5), `fusion_form_honeypot` (3), `fusion_form_image_select` (19), `fusion_form_image_select_input` (5), `fusion_form_notice` (5) |
|  | `fusion_form_number` (13), `fusion_form_password` (13), `fusion_form_phone_number` (12), `fusion_form_radio` (10), `fusion_form_range` (12) |
|  | `fusion_form_rating` (11), `fusion_form_recaptcha` (5), `fusion_form_rich_text` (15), `fusion_form_select` (12), `fusion_form_submit` (35) |
|  | `fusion_form_text` (18), `fusion_form_textarea` (16), `fusion_form_time` (12), `fusion_form_turnstile` (7), `fusion_form_upload` (19) |
| Layout Builder (9) | `fusion_tb_author` (8), `fusion_tb_comments` (15), `fusion_tb_content` (14), `fusion_tb_featured_slider` (8), `fusion_tb_meta` (29) |
|  | `fusion_tb_pagination` (23), `fusion_tb_post_card_archives` (74), `fusion_tb_project_details` (7), `fusion_tb_related` (15) |
| AWB (5) | `awb_categories` (67), `awb_dd` (78), `awb_post_list` (81), `awb_recent_activity_tabs` (51), `awb_text_path` (40) |
| Other Fusion elements A–C (19) | `fusion_accordion` (36), `fusion_alert` (17), `fusion_audio` (16), `fusion_blog` (44), `fusion_breadcrumbs` (18) |
|  | `fusion_button` (40), `fusion_chart` (17), `fusion_chart_dataset` (4), `fusion_checklist` (18), `fusion_circle_info` (23) |
|  | `fusion_circles_info` (55), `fusion_code` (1), `fusion_content_box` (24), `fusion_content_boxes` (45), `fusion_countdown` (36) |
|  | `fusion_counter_box` (7), `fusion_counter_circle` (8), `fusion_counters_box` (15), `fusion_counters_circle` (6) |
| Other Fusion elements D–I (16) | `fusion_dropcap` (7), `fusion_facebook_page` (14), `fusion_flickr` (15), `fusion_flip_box` (29), `fusion_flip_boxes` (26) |
|  | `fusion_fontawesome` (20), `fusion_gallery` (40), `fusion_gallery_image` (8), `fusion_highlight` (11), `fusion_image` (7) |
|  | `fusion_image_before_after` (29), `fusion_image_hotspot_point` (17), `fusion_image_hotspots` (15), `fusion_imageframe` (54), `fusion_images` (75) |
|  | `fusion_instagram` (29) |
| Other Fusion elements J–P (23) | `fusion_li_item` (4), `fusion_lightbox` (13), `fusion_login` (18), `fusion_lost_password` (15), `fusion_lottie` (19) |
|  | `fusion_map` (25), `fusion_menu` (80), `fusion_menu_anchor` (2), `fusion_modal` (9), `fusion_modal_text_link` (4) |
|  | `fusion_news_ticker` (33), `fusion_one_page_text_link` (4), `fusion_openstreetmap` (26), `fusion_openstreetmap_marker` (13), `fusion_person` (71) |
|  | `fusion_popover` (11), `fusion_post_card_cart` (91), `fusion_post_card_image` (28), `fusion_post_cards` (107), `fusion_postslider` (10) |
|  | `fusion_pricing_column` (41), `fusion_pricing_table` (68), `fusion_progress` (32) |
| Other Fusion elements Q–S (15) | `fusion_recent_posts` (31), `fusion_register` (17), `fusion_scroll_progress` (10), `fusion_search` (36), `fusion_section_separator` (15) |
|  | `fusion_separator` (18), `fusion_sharing` (37), `fusion_slide` (8), `fusion_slider` (13), `fusion_social_links` (56) |
|  | `fusion_soundcloud` (12), `fusion_star_rating` (25), `fusion_stripe_button` (56), `fusion_submenu` (51), `fusion_syntax_highlighter` (18) |
| Other Fusion elements T–Z (17) | `fusion_tab` (5), `fusion_table` (26), `fusion_table_of_contents` (36), `fusion_tabs` (62), `fusion_tagcloud` (26) |
|  | `fusion_tagline_box` (25), `fusion_testimonial` (18), `fusion_testimonials` (77), `fusion_text` (20), `fusion_title` (48) |
|  | `fusion_toggle` (7), `fusion_tooltip` (6), `fusion_twitter_timeline` (15), `fusion_video` (24), `fusion_views_counter` (16) |
|  | `fusion_vimeo` (26), `fusion_youtube` (31) |

</details>

### Native field references and recent features

Six dependency pairs matched the native `element` references checked in the licensed Builder 3.17.3 package. Each REST schema exposed the referenced ID as `details.dependencies[].field` and contained that field. This checks how names are mapped. It does not establish how the editor evaluates the conditions.

| Element | Conditional field | Referenced field |
| --- | --- | --- |
| Container | `min_height` | `hundred_percent_height` |
| Title | `scroll_reveal_effect` | `title_type` |
| Text | `column_min_width` | `columns` |
| Button | `hover_text` | `enable_hover_text_icon` |
| Table | `stack_breakpoint` | `responsive_mode` |
| Rich text form field | `empty_notice` | `required` |

Recent fields included `edge_bleed` on Post Cards, `decorative` on Image Frame, `aria_role_button` on Button, and `structured_data` and review author fields on Star Rating. The Post Cards column range advertised a half-column step and a maximum of six. Table exposed `fusion_table_type`, `responsive_mode`, `stack_breakpoint`, `stack_gap` and a compound `awb_table` control. The rich text form field exposed `toolbar`, `max_images` and `upload_size`.

Schema inspection cannot confirm table links, merged cells, fractional column behavior, taxonomy-driven choices or responsive rendering. Select, Checkbox and Radio exposed a compound `form_options` control. The container omitted the granular `grain`, `particles` and `spotlight` controls. The licensed reference expands background effects during editor processing. No live editor comparison was available through the read-only connection. Treat these as limits of discovery.

### Where the dependency metadata loses meaning

The [REST projection](../../src/Foundation/SchemaProjection.php#L123-L148) accepts simple flat rules. Static comparison with the same-version licensed package explains several live examples.

- Post Cards flagged dependencies for `out_of_stock`, `autoplay_pause_button` and `autoplay_pause_button_color` but returned no rules for them. Their nested OR groups are outside the flat model. The first also uses the unsupported operator `=`.
- Column `align_self` references `fusion_builder_container`. The native rule specifies a separate `type` parameter. The projection loses that part of the reference.
- Container `border_color` refers to four components, including `border_sizes_top`, of the composite `border_sizes` control. A same-schema field lookup cannot resolve those components individually.

Preserve Boolean groups, reference scope and component paths in the projected schema before evaluating these rules. Until then, mark the dependencies incomplete and leave conditional controls protected.

## Page and attribute previews

The published Builder page that failed inspection in alpha.4 returned 91 nodes, a parseable document, no diagnostics, both preview element types and title sizes 1–6. There were 23 eligible insertion columns. None of the 20 existing text or title nodes qualified for direct structural editing. The preview rejected one sampled replacement because of unsupported or potentially shared attributes.

All proposals used the original inspection offsets and fresh source hashes or snapshots. Each returned a changed proposal hash and one change, with `persisted=false` and `persistence_enabled=false`. No full source was returned.

| Batch | Positive test | Receipt and re-read |
| --- | --- | --- |
| Structure | Insert `fusion_text` into an eligible column | `page-structure` verified. The source hash and Page Options matched. |
| Attribute | Change an existing `fusion_builder_container.border_style` to another offered choice | `page-attributes` verified. The diff matched both the inspected value and the request. The subsequent attribute inspection, source hash and Page Options all matched. |
| Page Options | Preview a different `layout` | `page-options` verified. The source hash and Page Options matched. |

For each receipt, `verify-change-receipt` regenerated the proposal, returned the same before and after hashes, reported no other editor lock and set `write_supported=false`. Reusing that receipt with altered operations failed. After each batch the complete page inspection, all 32 projected Page Options and the original snapshot were unchanged.

## Boolean normalization and Global Design

Each positive call paired `responsive` and `mobile_zoom` in one proposal. All 24 field checks matched. Numeric inputs that failed in alpha.4 now passed over the actual MCP transport, including decimal JSON literals.

| JSON inputs | Result on both switches |
| --- | --- |
| `false`, `0`, `0.0`, `"0"`, `"off"`, `"no"` | Each returned `"0"` |
| `true`, `1`, `1.0`, `"1"`, `"on"`, `"yes"` | Each returned `"1"` |
| `0.5`, `2` | Rejected in four separate calls |

All 12 pairs retained the original snapshot and reported `normalized_boolean_1_or_0_not_persistence_encoding`. The echoed JSON values for `0.0` and `1.0` were `0` and `1`. Native storage encoding remains unverified. The `site_width` control accepted `80%` exactly and rejected `80em`. The protected `link_hover_color` still reported `stored_or_default_value_uninterpretable`. The 30-item Global Design response and snapshot matched after the batch.

## Form compatibility

Across **five published forms**, 115 setting records included 64 interpretable stored values, 44 unset fields and **seven unsupported strings**. Of the 71 stored values, 58 were strings and 13 were arrays. Six more values were readable than in [alpha.4](STAGING-RETEST.md). The MCP recognized three legacy `form_type` values, two legacy yes/no `member_only_form` values and one string-backed JSON notification list.

One form returned a summary with one notification explicitly enabled and no other notifications. The other four forms had no stored notification setting. The result contained only counts and the redaction indicator. No recipients, messages, form inputs or submission records were collected. No stored `email` action was available to exercise.

The seven protected values had `stored_value_type=string` and `value_reason=stored_representation_unsupported`. They occurred twice each for `form_bg_color`, `form_border_color` and `form_placeholder_color`, and once for `form_border_radius`. Their underlying encodings remain unknown. A radius preview on a readable value returned one exact change with `requires_native_dependency_validation=true`.

The 25 `fusion_form` and `fusion_form_*` schemas returned 303 fields in total. All five form settings responses and snapshots were identical after the seven preview requests. The six deliberate refusals are listed below.

## Specialized Builder content

Seven family listings returned 39 published entries. Ten Library entries duplicated objects already inspected. All **29 unique objects** returned `native_helper_ready`, `persisted=false` and `field_values_omitted=true`. Across 349 occurrences of 39 distinct tags there were no parser diagnostics, unknown registrations, invalid parent offsets or disagreements with the 138-ID inventory. Alpha.4 could determine only the rendering status of these occurrences.

| Family after deduplication | Objects | Tag occurrences | Native definition | Render handler |
| --- | ---: | ---: | ---: | ---: |
| Layout Sections | 12 | 151 | 146 | 145 |
| Forms | 5 | 70 | 70 | 70 |
| Off Canvas | 1 | 7 | 7 | 7 |
| Post Cards | 6 | 46 | 45 | 45 |
| Mega Menus | 4 | 68 | 68 | 68 |
| Other Library content | 1 | 7 | 7 | 7 |
| Templates | 0 | 0 | 0 | 0 |
| **Total** | **29** | **349** | **343** | **342** |

- **342 occurrences had both registrations.** All 32 `fusion_form_*` occurrences in forms were flagged as candidates, and per-form totals agreed. The flags do not establish field behavior or successful submission.
- **One had only a definition.** `fusion_scroll_progress` had ten projected fields and no registered render handler in this request.
- **Six had neither.** Direct schema lookups also failed for `fusion_tb_woo_notices`, `fusion_tb_woo_rating`, `fusion_tb_woo_short_description`, `fusion_tb_woo_cart`, `fusion_tb_woo_reviews` and `fusion_tb_woo_price`. Five occurrences were in Layout Sections and one was in Post Cards.

These are request-context observations. The test did not execute shortcodes, verify storefront output or establish which integration or context controls those registrations. There was no published Template to inspect.

## Exact refusals

These are bounded messages returned to the client. Deliberately stale inputs changed one character of a current hash or snapshot. The receipt controls changed the operation while retaining the original receipt.

| Probe | Exact response |
| --- | --- |
| Replace a protected text or title node | `Leaf has unsupported or potentially shared attributes.` |
| Stale structural preview | `Stale page snapshot.` |
| Attribute outside the reviewed policy (`class`) | `Attribute or value outside the native preview policy.` |
| Stale attribute preview | `Stale source hash.` |
| Stale Page Options preview | `Stale page option snapshot. Read again.` |
| Altered operations for each receipt kind | `Invalid, expired or mismatched receipt.` |
| `responsive` with 0.5 or 2 | `Unsupported design value or preview type: responsive` |
| `mobile_zoom` with 0.5 or 2 | `Unsupported design value or preview type: mobile_zoom` |
| `site_width` with 80em | `Unsupported design value or preview type: site_width` |
| Stale Global Design preview | `Stale design snapshot; read again.` |
| Unreadable form color or resets of legacy `form_type`, `member_only_form` or populated `notifications` | `Setting is report-only or stored in an unsupported format.` |
| Form radius 51 | `Value outside reviewed setting bounds.` |
| Stale form settings | `Stale or invalid settings preview.` |
| Six unregistered WooCommerce tags listed above | `Element not found in the current runtime registry.` |
| Anonymous MCP initialization | `HTTP 401 The REST API has been restricted to authenticated users.` |

## Read-only evidence and release gates

Of **34 preview requests**, 17 returned proposals with `persisted=false` and 17 rejected the tested inputs. The six receipt checks were separate. The three genuine receipts passed and all three altered requests failed. All **nine** complete response and snapshot comparisons matched across Page Options (three), Global Design (one) and Form settings (five). Each page batch also preserved the original content hash. The retest made no installations, activation changes, manual hook calls, editor saves, form submissions or publishing requests.

The MCP snapshots cover selected state. [Page Options](../../src/Foundation/PageOptions.php) includes the modification time, content hash and projected overrides. [Global Design](../../src/Foundation/GlobalDesign.php) covers allowlisted values and schema hints. [Builder settings](../../src/Foundation/BuilderSettings.php) also includes unexposed stored settings in its snapshot. These observations cannot rule out transient writes, unrelated database activity or side effects of third-party mapping callbacks. No independent database access, non-admin identity or live editor trace was available.

Local PHP 8.5.12 checks passed for 53 files, six contract suites and all nine registry lifecycle modes. The candidate passed [Foundation checks](https://github.com/bgbs/classic-avada-mcp/actions/runs/50210813027) and [WordPress MCP integration](https://github.com/bgbs/classic-avada-mcp/actions/runs/50210813042) with synthetic fixtures.

1. Compare the REST projection with an authorized editor trace on matching releases. Track grouped rules, parent parameters and composite fields separately. Verify the missing rendering handlers with the relevant integrations active.
2. Test complex leaves and unsupported form representations on sanitized fixtures. Preserve shared-element protections and verify notification redaction and the missing email-action case.
3. Repeat on the exact target versions with a non-admin identity and independent storage monitoring. Keep the write gate closed pending validation of native saves, locking, backup and rollback, cache invalidation and reopening in the editor.
