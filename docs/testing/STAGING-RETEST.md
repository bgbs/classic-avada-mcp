# Alpha.4 staging retest

**17 December 2026 (Mountain time) · [Retest guide](../STAGING.md) · [Alpha.3 baseline](STAGING-REPORT.md) · [Reviewed commit 33416a2](https://github.com/bgbs/classic-avada-mcp/tree/33416a20aa550975ff4883277c7eaee24f73505a)**

## Decision

**Keep writes disabled.** Alpha.4 confirmed that the two Builder initialization actions had not fired in the REST request. It also fixed the width-unit check and explained three menu exclusions. The editor registry remains unavailable, and both switches still reject numeric zero and one. All six [snapshot comparisons](#read-only-verification-and-next-steps) matched.

The authenticated server `classic-avada-staging` reported Classic Avada MCP **0.4.0-alpha.4**, WordPress **7.2**, PHP **8.4.28**, and active Avada **7.17.3**, Builder **3.17.3** and Core **5.17.3**. The three Avada versions match the baseline and remain one patch above the branch targets. Neither patch set is certified. The server exposed the same 24 read-only ability names, with `write_tools_enabled=false` and `compatibility_verified=false`. This targeted retest covered the alpha.4 changes and previous gaps. It did not repeat the full 24-ability baseline.

## Native Builder initialization

`classic-avada-get-context` and `classic-avada-list-elements` returned identical `registry_diagnostics`. The request was REST (`rest_request=true`) and outside the admin request context (`admin_request=false`). A repeat query filtered by `text` returned the same diagnostics. No initialization was forced.

| Diagnostic | Observed |
| --- | --- |
| Readiness | `ready=false`, `reason=registry_global_absent` |
| Registry global | `registry_global_type=absent`, `raw_entry_count=null` |
| Valid editor definitions | `valid_definition_count=0`, empty element list |
| Rendering registry | `render_shortcode_count=120`, first 100 names sampled, `render_shortcodes_truncated=true` |
| Registry distinction | `render_shortcodes_are_editor_schemas=false`, `initialization_forced=false` |

| Hook | Times fired | Callbacks present |
| --- | ---: | --- |
| `plugins_loaded` | 1 | Yes |
| `after_setup_theme` | 1 | Yes |
| `init` | 1 | Yes |
| `wp_loaded` | 1 | Yes |
| `fusion_builder_before_init` | 0 | Yes |
| `fusion_builder_wp_loaded` | 0 | Yes |
| `rest_api_init` | 1 | Yes |

The [mapping probe](../../src/Foundation/RuntimeContext.php#L37-L41) confirms that `fusion_builder_map` exists. The [registry probe](../../src/Foundation/RegistryInspector.php#L78-L141) shows its expected global was absent at inspection time. An absent global rules out an existing array whose entries were all filtered out. It cannot identify which native condition, if any, prevented initialization in REST.

**Native source tracing remains blocked.** The connection provided no installed Builder source or equivalent editor-context trace. The exact request gate, mapping call path and availability of a supported read-only accessor remain unverified. No hook was dispatched manually, no global was injected, and authentication was left intact.

Schema lookups for `fusion_builder_container`, `fusion_text` and `fusion_form` now distinguish registry unavailability from a missing element. All three returned the same exact message.

> Native Builder element definitions are unavailable in this request. Inspect registry_diagnostics via get-context or list-elements.

The previously tested Builder homepage still returned `Required native element registry unavailable.` from `inspect-page`. Per the retest guide, positive page and attribute previews and their receipt checks were deferred until inspection provides valid source hashes and offsets. The registry result cannot establish that an element is missing from Avada.

## Global Options

Nine pages returned 808 unique, sorted Global Options. All 589 projected dependency references resolved. Fifty fields still signaled dependencies without exposing rules. All 89 bounded numeric defaults were within range. All 87 defaults with a positive step aligned with it. Two bounded fields had no positive step to check.

The missing keyword hints from alpha.3 were resolved. Both `link_decoration_underline_offset` and `link_decoration_underline_offset_hover` now advertise `auto`. The `page_title_line_height` field advertises `normal`.

All 30 Global Design schemas matched the metadata list and supplied preview constraints. Of these, 19 allowed scalar proposals, 10 were marked `structured_read_only` and one stored color remained protected. Only 29 values could be projected.

### Preview validation

| Probe | Alpha.4 result |
| --- | --- |
| `site_width` | `preview_constraints.units=["px","%"]`, no keywords, unitless zero allowed. `80%` and `800px` were accepted exactly. `80em` and `auto` were rejected. Alpha.3 had accepted `80em`. |
| `responsive` | Native choices `"1"` and `"0"`. The normalized read was Boolean. |
| `mobile_zoom` | Native choices `"on"` and `"off"`. The normalized read was Boolean. The default remains the string `"1"`. |
| `link_hover_color` | `value_available=false`, `preview_supported=false`, `preview_reason=stored_or_default_value_uninterpretable`. |
| Color controls | A valid `primary_color` preview succeeded. The same hex input for `link_hover_color` failed alone and in a batch with a valid width. |

For the protected hover color, `preview_constraints.supported=true` and `preview_constraints.reason=supported_preview` describe the field type. The outer eligibility fields account for the unreadable current value. Clients must check `preview_supported` before offering a preview. The raw stored color was not exposed.

### Switch inputs over MCP

Both switches advertised five disabled aliases. **Four of five passed for each switch.** The table uses JSON literals so the difference between a number and a string is visible. Successful responses echoed the original input type and labeled the output as a normalized preview. The native persistence encoding remains unverified.

| JSON inputs | `responsive` | `mobile_zoom` |
| --- | --- | --- |
| `false`, `"0"`, `"off"`, `"no"` | All returned `"0"` | All returned `"0"` |
| `0` | Rejected | Rejected |
| `true`, `"1"`, `"on"`, `"yes"` | All returned `"1"` | All returned `"1"` |
| `1` | Rejected | Rejected |
| Additional probes `0.0`, `1.0` | Both rejected | Both rejected |

Each advertised alias was first tested in a two-field preview. Separate calls confirmed both fields rejected numeric zero and one independently. The isolated controls `false` and `"0"` succeeded for both.

**Likely cause.** Direct PHP calls with the repository’s synthetic design fixture accepted integers `0` and `1` but rejected floats `0.0` and `1.0` for both switches. The [ability schema](../../src/Foundation/AbilityRegistrar.php#L107-L118) permits strings, numbers and Booleans. WordPress 7.2 [sanitizes ability inputs](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/abilities-api/class-wp-ability.php#L585-L591) and [converts schema numbers to floats](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api.php#L3046-L3055). Alpha.4’s [strict alias check](../../src/Foundation/GlobalDesign.php#L209-L212) excludes those floats. This explains the behavior on the standard path. The PHP types entering the live callback were not observable.

## Previously incomplete results

### Saved elements and rendering registration

The sweep covered 29 published objects after deduplicating Library entries. The 349 occurrences and the per-tag counts for all 39 names matched the [baseline inventory](STAGING-REPORT.md#stored-element-inventory). All parent offsets resolved and there were no structural diagnostics.

Every occurrence now returned `registered=null`, replacing alpha.3’s misleading `false`. Each object reported `editor_registry_ready=false` and a `registration_unknown_count` equal to its element count. On the five forms, the aggregate `form_field_candidates` and all 32 `fusion_form_*` candidate flags were null. Those counts remain unknown.

| Object family | Objects | Occurrences | Render flag true | Render flag false |
| --- | --- | --- | --- | --- |
| Layout sections | 12 | 151 | 145 | 6 |
| Forms | 5 | 70 | 70 | 0 |
| Off Canvas | 1 | 7 | 7 | 0 |
| Post Cards | 6 | 46 | 45 | 1 |
| Mega Menus | 4 | 68 | 68 | 0 |
| Other Library items | 1 | 7 | 7 | 0 |
| **Total** | 29 | 349 | 342 | 7 |

The independent `render_shortcode_registered` flag was true for 32 distinct names. It was false for `fusion_scroll_progress`, `fusion_tb_woo_cart`, `fusion_tb_woo_notices`, `fusion_tb_woo_price`, `fusion_tb_woo_rating`, `fusion_tb_woo_reviews`, `fusion_tb_woo_short_description`. These are handler checks in the REST request. They do not establish front-end rendering or installation-wide availability. The per-item checks also found registered handlers such as `fusion_title` and `fusion_text` beyond the 100-name sample.

### Menus, settings and layouts

**Menus.** All 45 items across seven menus were readable. Four menus were eligible for preview. The other three reported 10 blockers affecting 10 distinct items. Every blocker returned `assignment_encoding_unsupported`, field `select`, type `bool`. The diagnostics did not reveal the Boolean values or what they mean. Parent and Mega Menu references resolved. A published Mega Menu proposal succeeded on an eligible menu and was refused on an ineligible menu with a current snapshot.

**Forms.** Five forms returned 115 setting records. The new `value_reason` field identified 58 as `interpretable`, 44 as `unset` and 13 as `stored_representation_unsupported`. All 13 unsupported values reported `stored_value_type=string`, `value_available=false` and `preview_supported=false`. The type narrows the issue but does not identify the underlying representation.

| Unreadable field | Affected forms |
| --- | ---: |
| `form_type` | 3 |
| `form_bg_color`, `form_border_color`, `form_placeholder_color`, `member_only_form` | 2 each |
| `form_border_radius`, `notifications` | 1 each |

An interpretable form radius accepted a preview. A protected `form_bg_color` and the report-only `notifications_enabled` field were refused. No populated notification summary was available to test. No form submissions, recipients or message bodies were collected.

**Off Canvas.** One object exposed 51 settings, with 23 interpretable stored strings and 28 unset fields. No unreadable values were reported. A width proposal succeeded, a `layout_conditions` reset was rejected and the conditions summary withheld raw rules.

**Layouts and Templates.** Global Layout and all seven named layouts were eligible. All 13 populated slots resolved to published sections. As in alpha.3, four of 14 stored rules had types absent from the 19-entry catalog after separating child IDs. These were `archive_of_product`, `product_cat`, `product_tag` and `singular_product`. The discrepancy alone does not establish whether they run on the storefront. Templates still returned zero objects, so there was no Template fixture to inspect.

## Exact rejection messages

The registry and page errors are quoted above. These are the exact rejection messages from the preview calls. The numeric switch failures contradict the advertised input aliases. The remaining refusals match the tested restrictions.

| Input | MCP error |
| --- | --- |
| `site_width` with `80em` or `auto` | `Unsupported design value or preview type: site_width` |
| Numeric `responsive` aliases | `Unsupported design value or preview type: responsive` |
| Numeric `mobile_zoom` aliases or `"maybe"` | `Unsupported design value or preview type: mobile_zoom` |
| Protected hover color, alone or in a mixed batch | `Existing setting cannot be safely interpreted: link_hover_color` |
| Scalar for the structured palette | `Unsupported design value or preview type: color_palette` |
| Mismatched design snapshot | `Stale design snapshot; read again.` |
| Equal visibility thresholds | `Small breakpoint must be below medium.` |
| Grid breakpoint below minimum | `Unsupported design value or preview type: grid_main_break_point` |
| Ineligible menu, current snapshot | `Stale or invalid menu preview.` |
| Unreadable form color, notifications setting or Off Canvas conditions | `Setting is report-only or stored in an unsupported format.` |

## Read-only verification and next steps

Of 41 preview calls, 18 returned proposals with `persisted=false` and 23 returned the errors above, including the deliberate negative controls. All six before-and-after response comparisons matched, including their snapshots. They covered two Global Design sequences, one eligible and one blocked menu, one Form and one Off Canvas object. The MCP showed no persistent change in the inspected state. These comparisons cannot detect unrelated database activity or transient writes. No direct database diff was performed.

All 49 PHP files passed local syntax checks and all six isolated test suites passed on PHP 8.5.12. The [branch integration run](https://github.com/bgbs/classic-avada-mcp/actions/runs/50200270939) passed against synthetic fixtures. The live numeric failures show why this test also needs to exercise WordPress input preparation.

1. Compare these hook counts with an authorized editor trace on the same installed Builder release. Locate the exact condition that controls mapping and verify a supported read-only accessor before changing initialization. Avoid forcing admin hooks.
2. Normalize only exact numeric zero and one, including their floating-point forms. Add WordPress ability and HTTP tests for both switches, including rejection of `0.5` and `2`. Verify the native storage encoding separately before enabling writes.
3. Use sanitized fixtures to check Boolean menu assignments, the seven affected Form fields and the protected hover color. Preserve unknown values and verify product-condition registration before changing how stored rules are interpreted.
4. Once the registry is ready, repeat the page and attribute proposals with fresh offsets and source hashes, verify both signed receipts and compare the saved state again. Retain the separate release gates for the exact target versions, editor behavior and storage-level verification.
