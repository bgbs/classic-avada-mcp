# Classic Avada MCP staging compatibility

**17 December 2026 · Read-only · Development branch `development/avada-7.17.2`**

## Decision

**Keep write tools disabled.** All 24 abilities were called on `classic-avada-staging`. **12 passed, 6 returned partial results and 6 were blocked** by the unavailable Builder element registry. The MCP cannot validate page structure or existing element attributes. A zero count here does not mean the editor has lost elements.

The 12 successful preview calls reported `persisted=false`. All 10 before-and-after comparisons matched. This verifies the [state exposed by MCP](#preview-safety-and-database-evidence). The connection did not expose a database-wide audit.

## Runtime and scope

| Component | Staging result | Branch requirement or target |
| --- | --- | --- |
| WordPress | 7.2, Abilities API available | 6.9 or later |
| PHP | 8.4.28 | 8.1 or later |
| Classic Avada | 7.17.3 active | 7.17.2 |
| Avada Builder | 3.17.3 installed and active | 3.17.2 |
| Avada Core | 5.17.3 installed and active | 5.17.2 |
| Classic Avada MCP | 0.4.0-alpha.3, adapter available | Reviewed [source at 1fe6d33](https://github.com/bgbs/classic-avada-mcp/tree/1fe6d332c782d0c90a5b0765639cf5ea81986112) |

The versions come from authenticated `classic-avada-get-context`. Each Avada component was one patch above its target. All three returned `matches_target=false`. The run does not establish behavior on the exact target versions. The endpoint reports a plugin version, so equivalence to the reviewed commit is unverified. The adapter build and license status were not exposed.

The configured staging server negotiated MCP `2025-06-18` over HTTPS. Discovery returned 24 read-only, non-destructive tools. All 24 names and input schemas matched the branch registration after normalizing empty property maps. Both Builder and Global Options APIs were loaded. The server reported `write_tools_enabled=false` and `compatibility_verified=false`. [RuntimeContext](../../src/Foundation/RuntimeContext.php) sets both flags explicitly.

Anonymous initialization returned HTTP 401 with the exact message `The REST API has been restricted to authenticated users.` This tests the site’s REST restriction. A separate non-admin staging identity was unavailable, so the inner role check remains unverified on staging. Local permission callbacks allowed 24 of 24 administrator calls and zero anonymous or non-admin calls under stubs. No accounts, fixtures, vendor hooks or site settings were changed for the test.

One initialization attempt returned `timeout: The read operation timed out`. Another request timed out during a page-context check. Two initial content requests and two schema requests produced no usable tool result. The checks were completed through retries or an earlier successful call. No underlying application error was available for those incomplete responses.

## Ability results

“Blocked” means a call reached the server but a prerequisite prevented a functional test. “Partial” means the call returned useful results with a specific coverage gap. Expected rejections are listed separately.

| # | Ability | Result | Evidence |
| --- | --- | --- | --- |
| 1 | `classic-avada-get-context` | Pass | Versions, active components and API flags returned. |
| 2 | `classic-avada-list-elements` | Blocked | Registry unavailable on all three queries. |
| 3 | `classic-avada-get-element-schema` | Blocked | No native definition returned by any direct probe. |
| 4 | `classic-avada-list-global-options` | Pass | All 808 IDs paged and an exact search result verified. |
| 5 | `classic-avada-get-global-design` | Partial | 30 IDs read, one stored value unavailable. |
| 6 | `classic-avada-preview-global-design` | Partial | Scalar previews worked. Unit and Boolean checks diverged from the advertised schema. |
| 7 | `classic-avada-inspect-page` | Blocked | No usable page index or source hash. |
| 8 | `classic-avada-preview-page` | Blocked | Registry gate stopped the negative control. |
| 9 | `classic-avada-get-page-options` | Pass | All 32 reviewed page fields returned. |
| 10 | `classic-avada-preview-page-options` | Pass | Layout, reset and canonical URL proposals exercised. |
| 11 | `classic-avada-list-builder-families` | Pass | All eight native families registered. |
| 12 | `classic-avada-list-builder-objects` | Pass | All eight enumerated, including an empty Templates result. |
| 13 | `classic-avada-inspect-element-attributes` | Blocked | No attributes returned. |
| 14 | `classic-avada-preview-element-attributes` | Blocked | Registry gate stopped the negative control. |
| 15 | `classic-avada-verify-change-receipt` | Pass | Page Options receipt verified. Changing its operations caused rejection. |
| 16 | `classic-avada-get-layout` | Pass | Global Layout and seven named layouts inspected. |
| 17 | `classic-avada-list-layout-conditions` | Partial | 19 condition IDs listed. Four saved product rule types absent. |
| 18 | `classic-avada-preview-layout` | Pass | Section and condition proposals exercised. |
| 19 | `classic-avada-list-menus` | Pass | Seven menus and one location assignment returned. |
| 20 | `classic-avada-inspect-menu` | Partial | 45 items inspected. Three menus lacked preview eligibility diagnostics. |
| 21 | `classic-avada-preview-menu-assignments` | Pass | Top-level Mega Menu proposal accepted. Child and wrong-family targets rejected. |
| 22 | `classic-avada-get-builder-settings` | Partial | Some stored fields were unreadable. See the field inventory below. |
| 23 | `classic-avada-preview-builder-settings` | Pass | Form and Off Canvas proposals exercised with negative controls. |
| 24 | `classic-avada-inspect-builder-content` | Partial | Saved hierarchy readable. Runtime registration and form-field detection unavailable. |

## Element discovery and page editing

Default enumeration, a 100-item request at offset zero and a search for `text` all returned `registry_ready=false`, `metadata_only=true`, `total=0`, `items=[]` and `next_offset=null`. The server returned successful list responses. This is a readiness failure inside the tool.

Direct schema requests for `fusion_builder_container`, `fusion_builder_row`, `fusion_builder_column`, `fusion_title`, `fusion_text`, `fusion_button`, `fusion_form_email`, `fusion_menu`, `fusion_post_cards`, `fusion_imageframe`, `fusion_table`, `fusion_form` all returned `Element not found in the current runtime registry.` This includes both tags found in stored content and probes for additional capabilities. No element can be certified missing from the installation on this evidence alone.

| Operation on the published Builder homepage | Exact MCP error |
| --- | --- |
| Inspect page, preview page | `Required native element registry unavailable.` |
| Inspect element attributes, preview element attributes | `Native registry unavailable.` |

Inspection yielded no usable source hash or offsets. The two previews used deliberately invalid all-zero hashes and offset zero as negative controls. Neither produced a proposal. Positive structural and attribute previews, responsive variants and their receipt paths remain untested.

The published front page returned HTTP 200. Initial HTML contained Avada header, footer, grid, menu, image, title, text, button and form classes. No literal `fusion_` shortcode delimiters were detected in the HTML text outside script, style, template and noscript blocks. This checks server output only. Editor registration, interactive rendering and responsive behavior were outside this test.

[RegistryInspector](../../src/Foundation/RegistryInspector.php#L69-L76) needs a populated array in `$GLOBALS['all_fusion_builder_elements']`. The context probe checks only whether `fusion_builder_map` exists. The observed responses cannot distinguish an absent, empty, late or differently represented registry. [PagePreview](../../src/Foundation/PagePreview.php#L11-L28) requires a title or text schema. [ElementPreview](../../src/Foundation/ElementPreview.php#L9-L18) requires at least one of the 11 reviewed tags in [AttributeEditor](../../src/Avada/AttributeEditor.php#L15-L17). These checks precede source and offset validation.

### Stored element inventory

The content inspector found **39 distinct shortcode names in 349 occurrences across 29 published objects**. It reported `registered=false` on every occurrence and zero structural diagnostics. Each object’s offsets were unique and strictly increasing. All parent offsets resolved. The sample contained 30 container-to-row, 72 row-to-column, 11 column-to-inner-row and 20 inner-row-to-inner-column links.

Eleven of the 12 names probed directly occurred in the saved objects. The twelfth, `fusion_table`, did not appear in this sample. `fusion_table_of_contents` is a separate shortcode. The 32 `fusion_form_*` occurrences include notices and submit controls. [Field detection](../../src/Foundation/BuilderContent.php#L23-L30) requires a registered schema and found zero candidates. All 29 inspections omitted field values.

| Group | Types | Uses | Stored shortcodes and occurrences |
| --- | --- | --- | --- |
| Layout structure | 5 | 170 | `fusion_builder_column` (79), `fusion_builder_column_inner` (20), `fusion_builder_container` (30), `fusion_builder_row` (30), `fusion_builder_row_inner` (11) |
| Other elements | 14 | 133 | `fusion_button` (20), `fusion_code` (1), `fusion_fontawesome` (3), `fusion_imageframe` (17), `fusion_menu` (4), `fusion_post_card_image` (2), `fusion_post_cards` (2), `fusion_scroll_progress` (1), `fusion_search` (1), `fusion_separator` (8), `fusion_social_links` (1), `fusion_table_of_contents` (1), `fusion_text` (43), `fusion_title` (29) |
| Forms | 12 | 34 | `fusion_form` (2), `fusion_form_checkbox` (2), `fusion_form_date` (2), `fusion_form_email` (3), `fusion_form_honeypot` (1), `fusion_form_notice` (5), `fusion_form_number` (1), `fusion_form_phone_number` (3), `fusion_form_submit` (5), `fusion_form_text` (4), `fusion_form_textarea` (4), `fusion_form_time` (2) |
| Layout content and commerce | 8 | 12 | `fusion_tb_content` (2), `fusion_tb_post_card_archives` (4), `fusion_tb_woo_cart` (1), `fusion_tb_woo_notices` (1), `fusion_tb_woo_price` (1), `fusion_tb_woo_rating` (1), `fusion_tb_woo_reviews` (1), `fusion_tb_woo_short_description` (1) |

## Global Options and Page Options

Global Options returned 808 distinct, sorted IDs over nine pages (eight batches of 100 and one of eight). A search for `visibility_small` returned the same entry as the full scan. All records were marked partial and the metadata list omitted saved values. All 589 projected dependency references resolved to listed IDs. The 89 numeric defaults with bounds passed the range and step checks. There were 275 explicitly omitted defaults, 50 fields with dependency indicators but no projected rules, and 301 with choice indicators but no enumerated choices. A choice indicator can refer to a slider or unit definition. These counts describe projection limits.

The MCP recognized all 30 Global Design IDs and marked them as stored. The MCP exposed 29 values. The palette contained eight entries and the typography registry contained five sets. Both distinct color references resolved to palette entries. Small and medium visibility thresholds were strictly ordered. These reads represent saved settings, without computing inherited CSS.

| Field | Observed behavior | Interpretation |
| --- | --- | --- |
| `site_width` | Schema units were `px` and `%`. A preview accepted `80em`. The same case reproduced against the local PHP fixture. | Validation is broader than the field’s advertised units. [GlobalDesign](../../src/Foundation/GlobalDesign.php#L201-L220) uses a generic dimension pattern. |
| `responsive` | JSON `false` was rejected. String `"0"` was accepted. | Choice comparisons use string casts. PHP converts `false` to the empty string. |
| `mobile_zoom` | Default `"1"` and the projected stored representation fall outside the emitted `"on"` and `"off"` choices. | The switch needs consistent serialization across reads and previews. |
| `link_hover_color` | Stored, but `value_available=false`. A valid hex proposal was refused. | Preserve the existing value until the native encoding is understood. |
| `link_decoration_underline_offset`, `link_decoration_underline_offset_hover`, `page_title_line_height` | Defaults were `auto`, `auto` and `normal` respectively. | Numeric unit lists alone omit these keywords. This does not establish a CSS error. |

Global Design limits previews to reviewed scalar settings. The structured palette, typography sets and typography objects, and `main_padding` are read-only. A layout and small-breakpoint batch produced two differences. A separate focus-ring style preview produced one.

Page Options returned 32 fields on a published, non-posts Builder page. All were interpretable, with seven stored values, two default markers and 23 unset fields. A layout override produced a one-field proposal. Reusing its signed receipt with the original operation reproduced both hashes. Substituting a reset operation invalidated the receipt. Resetting the already unset layout alone yielded a no-op. A separate preview accepted an HTTPS canonical URL and reset a title-bar marker. A URL containing a fragment was refused.

The page handler permits a reset but rejects scalar assignments for `main_padding`, `pages_sidebar`, `pages_sidebar_2` and `responsive_sidebar_order`. The live negative test used `main_padding`. The other three follow the same [source restriction](../../src/Foundation/PageOptions.php#L94-L104).

## Specialized builders

The eight registered families contained seven named layouts, 12 layout sections, five forms, one Off Canvas object, 11 Library objects and zero Templates. All six Post Cards and four Mega Menus also appeared in the Library. The content sweep counted each object once, covering all 12 sections, five forms, the Off Canvas object and 11 reusable items. With no Template available, only the Templates listing was testable.

**Layouts.** All eight layouts, including Global Layout, were eligible. All 13 populated slots pointed to published sections of the expected type. Of 19 condition types, eight required child selection. After separating child IDs, 10 of 14 stored rules matched the catalog. Four types were absent, namely `singular_product`, `archive_of_product`, `product_cat` and `product_tag`. This does not establish whether those rules run on the storefront.

Global Layout accepted a proposal to assign a published content section. A named layout accepted a new non-child condition. The MCP rejected a header in a footer slot, a condition on Global Layout, a child-dependent addition and an attempt to add `singular_product`.

**Navigation.** All seven menus were inspected. The 45 items matched the list counts. All parent references and all four Mega Menu links resolved. Four menus were eligible for preview. The MCP gave no reason for the other three exclusions. [MenuPreview](../../src/Foundation/MenuPreview.php#L19-L46) combines several permission and metadata checks in one flag. A top-level assignment on an eligible menu returned a changed proposal. A child item and a Post Card target were rejected.

**Forms.** Each form exposed 23 settings. Across 115 field instances, 71 were stored and 44 unset. Thirteen stored values could not be interpreted. Affected IDs and counts were `form_bg_color` (2), `form_border_color` (2), `form_border_radius` (1), `form_placeholder_color` (2), `form_type` (3), `member_only_form` (2), `notifications` (1). None of the five responses exposed a populated notification summary. The test could not validate nonempty notification counts. No form entries, recipients or message bodies were requested.

The ten report-only Form IDs were `form_border_width`, `field_margin`, `form_confirmation_type`, `member_only_form`, `form_type`, `method`, `form_actions`, `notifications_enabled`, `notifications`, `privacy_store_ip_ua`. A border-radius proposal on an interpretable form succeeded. A radius above 50 and a notification setting change were refused.

**Off Canvas.** The response covered 51 fields, with 23 stored and 28 unset. All were interpretable. The conditions summary indicated that raw rules were omitted. Report-only IDs were `margin`, `padding`, `border_radius`, `border_width`, `layout_conditions`, `device`. A combined width and frequency preview produced two differences. The server refused a reset of structured layout conditions and a duration above 86,400 seconds.

## Preview safety and database evidence

The checks used fresh reads under the same authenticated identity. Each successful proposal returned `persisted=false`. The server rejected stale snapshots for Global Design, Page Options, layouts, menus, Forms and Off Canvas. Each probe changed one hex digit of the snapshot while retaining the same valid operation. No writes were made to create a stale fixture. Each comparison covered the full decoded response and its snapshot. The Page Options snapshot also matched the initial read from before the preview tests.

| Preview scope | Matching read pairs | State covered by the snapshot |
| --- | --- | --- |
| Global Design | 2 of 2 | [30 design fields and schema hints](../../src/Foundation/GlobalDesign.php#L133-L145) |
| Page Options and receipt | 3 of 3 | [Content hash, status, modification time, template, posts-page flag and 32 projected fields](../../src/Foundation/PageOptions.php#L48-L68) |
| Global and named layouts | 2 of 2 | [Projected slots, rules, condition catalog and eligibility](../../src/Foundation/LayoutPreview.php#L58-L83) |
| Navigation | 1 of 1 | [Projected menu items, assignments and eligibility](../../src/Foundation/MenuPreview.php#L19-L42) |
| Form and Off Canvas | 2 of 2 | [Content hash, status, modification time and fingerprint of the full stored metadata array](../../src/Foundation/BuilderSettings.php#L56-L86) |

**Limit of the evidence.** No persistent change was detected in the compared MCP state. The server does not expose direct database reads or SQL auditing. Matching snapshots cannot rule out changes to unrelated rows, unprojected metadata, caches, transients, authentication bookkeeping or writes reverted between reads. The two registry-blocked previews produced no successful proposals to compare. There was no direct staging database diff.

A source review of the active [Foundation handlers](../../src/Foundation) found no explicit WordPress update, insert or delete calls in the preview paths. All six local PHP suites passed on PHP 8.5.12, and all 49 plugin and test PHP files passed syntax checks. The [WordPress integration workflow for the reviewed commit](https://github.com/bgbs/classic-avada-mcp/actions/runs/50126302601) also passed on WordPress 6.9 and 7.2. Its [page](../../tests/integration/preview-fixture.php#L62) and [specialized builder](../../tests/integration/specialized-fixture.php) fixtures compare disposable WordPress storage using synthetic Avada registries. These tests provide separate evidence for the plugin code.

## Exact errors and input boundaries

The registry and authentication errors are quoted above. These are the remaining verbatim tool messages. Rejected stale inputs, out-of-range values and unsupported shapes are expected safeguards.

| Probe | Exact message |
| --- | --- |
| Page Options receipt with changed operations | `Invalid, expired or mismatched receipt.` |
| Page Options stale snapshot | `Stale page option snapshot. Read again.` |
| Page Options scalar `main_padding` and `seo_canonical` with a fragment | `Unsupported scalar preview; use reset for inheritance.` |
| `blog_show_page_title_bar` on a non-posts page | `Page-title option does not match posts-page context.` |
| Page Options `layout` with value and reset together | `Each unique field requires either a value or reset=true.` |
| Valid hex proposal for `link_hover_color` | `Existing setting cannot be safely interpreted: link_hover_color` |
| Global Design stale snapshot | `Stale design snapshot; read again.` |
| Equal small and medium thresholds | `Small breakpoint must be below medium.` |
| Scalar `color_palette` | `Unsupported design value or preview type: color_palette` |
| `grid_main_break_point` below minimum | `Unsupported design value or preview type: grid_main_break_point` |
| `responsive` as JSON `false` | `Unsupported design value or preview type: responsive` |
| Menu stale snapshot | `Stale or invalid menu preview.` |
| Mega Menu assignment to a child item | `Select a unique top-level item within this menu.` |
| Post Card as a Mega Menu target | `Select a published native Mega Menu.` |
| Form stale snapshot and Off Canvas stale snapshot | `Stale or invalid settings preview.` |
| Form `notifications_enabled` and Off Canvas `layout_conditions` reset | `Setting is report-only or stored in an unsupported format.` |
| Form `form_border_radius=51` and Off Canvas `time_on_page_duration=86401` | `Value outside reviewed setting bounds.` |
| Layout stale snapshot | `Stale, unsupported or invalid layout preview.` |
| Header section assigned to footer | `Select a published, accessible section of the matching type.` |
| Condition added to Global Layout | `Global layout has no conditional assignments.` |
| Adding either `specific_page` or the uncatalogued `singular_product` condition | `Only registered non-child conditions can be added in this preview.` |
| Global Options `limit=101` | `Ability "classic-avada/list-global-options" has invalid input. Reason: input[limit] must be between 1 (inclusive) and 100 (inclusive)` |
| Global Design `above_fold_container_count` | `Ability "classic-avada/get-global-design" has invalid input. Reason: input[ids][0] is not one of layout, site_width, hundredp_padding, main_padding, responsive, mobile_zoom, visibility_small, visibility_medium, grid_main_break_point, side_header_break_point, content_break_point, sidebar_break_point, typography_sensitivity, typography_factor, primary_color, link_color, link_hover_color, focus_ring_color, focus_ring_width, focus_ring_offset, focus_ring_style, color_palette, typography_sets, body_typography, h1_typography, h2_typography, h3_typography, h4_typography, h5_typography, and h6_typography.` |
| Global Design duplicate `layout` IDs | `Ability "classic-avada/get-global-design" has invalid input. Reason: input[ids] has duplicate items.` |
| Global Options extra `include_values` | `Ability "classic-avada/list-global-options" has invalid input. Reason: include_values is not a valid property of Object.` |

## Recommended fixes and retest order

1. **Restore element discovery in REST.** Compare registry type, count and native hook timing in the editor and the MCP callback on both patch sets. Use a supported, read-only registry accessor. Avoid forcing admin hooks or fabricating editor state. Give callers distinct results for an uninitialized registry, an unknown tag and an unavailable field. Propagate an unknown state into [BuilderContent](../../src/Foundation/BuilderContent.php#L23-L30).
2. **Align preview validation with the exposed schema.** Enforce per-field units, advertise special keywords, normalize Boolean aliases and expose per-field preview support. Add regression cases for `80em`, Boolean versus string inputs, both switch encodings and unsupported stored colors. Keep unrecognized data protected.
3. **Explain incomplete specialized data.** Return bounded reason codes for unavailable settings and ineligible menus. Compare native product-condition registration, module availability and hook order with the saved rules. Preserve unknown conditions. Test the affected Form and Off Canvas formats with sanitized fixtures.
4. **Repeat the blocked paths.** On licensed staging with a ready registry, compare native controls with returned schemas, including table links, decorative images, fractional Post Card columns, edge bleed, background effects and responsive attributes. Use actual source hashes and offsets for title, text and nested-column previews. Revalidate their receipts and compare the original content and metadata. Repeat with a non-admin identity and a Template fixture when available.
5. **Keep the release gate closed** until the target versions and the installed patch set pass separately. Before enabling persistence, add independent storage-level checks, editor reopen tests and the rollback and concurrency checks in [the staging guide](../STAGING.md).
