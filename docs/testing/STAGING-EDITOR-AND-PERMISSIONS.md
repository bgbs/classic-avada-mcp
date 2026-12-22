# Native Avada controls and authenticated Editor permissions

**22 December 2026 UTC** · [Earlier recovery and permissions checks](STAGING-RECOVERY-AND-PERMISSIONS.md) · [Write gate](../WRITE-GATE.md)

**The authenticated Editor was denied access as expected.** Cleanup was verified. The native backend comparison covered five existing element types and found limits in the projected schema. Hosted writes remain disabled.

## Scope and method

The configured origin matched the designated staging application and WordPress home and site URLs. Live staging reported WordPress **7.2**, Avada **7.17.3**, Builder **3.17.3**, Core **5.17.3** and MCP **0.4.0-alpha.7** with 27 read-only tools and `write_tools_enabled=false`. The development branch's alpha.8 [local writer](../LOCAL-DRAFT-WRITER.md) was outside this test.

The comparison used the live MCP element schemas, saved attributes and native Avada backend dialogs in an existing administrator session. A draft contained a styled Text Block, its flex Container and Column, and Post Cards. A second, published staging page supplied the Table, avoiding insertion of any fixtures. Only existing settings were inspected. Device buttons changed the inspection view. No element or page was saved.

## Native controls compared with MCP

The identifiers below come from MCP and saved attributes. Labels, selected choices and visible controls come from the editor. A saved selection does not establish a factory default. Where the projection omits defaults or choices, a client should preserve that uncertainty.

| Element and fields | Native observation | Comparison |
| --- | --- | --- |
| Text Block · `content_alignment`, `text_color` | General showed responsive Alignment with Text Flow, Left, Center, Right and Justify. Design showed Font Color with a picker, text entry and a global color fallback. | The five-way responsive button set and nonresponsive `colorpickeralpha` agree. The projection gives an empty alignment default and a global color reference. The block had explicit styling. |
| Container · `hundred_percent_height`, `min_height` | Height offered Auto, Full Height and Minimum Height. Auto was active and the separate minimum-height input was absent. | MCP projects a responsive text field when `hundred_percent_height=min`. Auto hid the input, so its type and breakpoint overrides could not be verified visually without changing the mode. |
| Container · `padding_dimensions`, `border_color` | Padding had four sides. Desktop left and right were `0px`, top and bottom blank. Tablet and phone showed four blank fields. Container Border Color was visible despite blank border-size inputs with zero defaults. | The responsive dimension matches. Preserve blank and explicit zero separately. The color condition references the sides of `border_sizes`. Resolving those references alone cannot predict visibility. |
| Column · `type`, `align_self` | Inside its flex parent the Width control showed a custom 45% desktop width, a tablet `1/1` preset and phone Default. Alignment offered inherit, start, center, end and stretch. Inherit was selected. | Responsive `column_width` and the single alignment button set match. The stored alignment was `auto`. Both fields report `requires_editor_context`. Phone Default is distinct from explicit full width. |
| Table · `element_content`, `fusion_table_type` | The Table grid had row and column tools plus header and footer controls. Table Style showed Custom. Help also described Classic and Accent Header. | The specialized `awb_table` control and style select match. The saved value `default` displays as Custom. Preserve that mapping. |
| Table · `responsive_mode`, `stack_breakpoint` | Responsive Mode offered Scroll and Stack. With Stack active, Stack On offered Small Screens and Medium & Small Screens. The latter was selected. Stacked Row Spacing was visible. | Both button sets and the positive `responsive_mode=stack` condition match. The Scroll branch was left untested. |
| Table · `cell_padding` | Design showed top, right, bottom and left values of `14px`, `10px`, `14px` and `0px`. All four inputs were blank in both tablet and phone views. | Matches a responsive dimension and the active `fusion_table_type=default` condition. |
| Table · `margin` | General showed Margin as four CSS length inputs with a `16px` bottom margin and three blanks. No device icon appeared beside this field. | **Mismatch.** MCP returned lowercase `margin`, type `unknown`, without the four components. Validate the side mapping against native metadata and expose a four-sided dimension. Until then, keep this field unsupported for edits. |
| Post Cards · `layout`, `columns` | Grid was selected. The other choices were Masonry, Carousel, Marquee, Coverflow, Stacking Cards and Slider. Number of Columns was a responsive slider with numeric entry. Desktop showed 2 and tablet showed 0. The saved phone override was also 0. | All seven choices match, including the projected Grid default. MCP gives a range of −1 to 6 in half steps. Native help distinguishes automatic breaking (0) from inheritance (−1) on tablet and says Grid rounds half columns down. Preserve those meanings per layout. |
| Post Cards · `autoplay_pause_button`, `out_of_stock` | The Posts source and Posts type were selected. Play / Pause Button was absent from Design for Grid with autoplay off. Out Of Stock Products was absent from General, even though its attribute was stored. WooCommerce was inactive. | The first observation agrees with the local layout and autoplay rules. The second remains `incomplete` because MCP could not resolve `post_type`, even though the editor displayed a Post Type selector. A hidden control and an omitted control look the same in this view. Product and playback-enabled states were not exercised. |

### Interpretation

This completes the requested comparison for the observed states. The REST projection remains partial (`full_editor_processing_verified=false`). Resolved references identify fields. Actual visibility still depends on native processing and context. Cover the Table margin mapping, Post Cards type resolution and the distinct meanings of 0 and −1 with regression tests before relying on those fields for editing.

## Authenticated Editor denial and cleanup

The test used a single temporary staging Editor. When the returned slug differed from the expected value, setup paused for an identity check. The returned ID, unique login, email and role confirmed the intended account. It had zero application passwords before issuance. No second identity was created.

| Step | Observed result |
| --- | --- |
| Provision | WordPress returned HTTP 201 for the Editor and HTTP 201 for its dedicated application password. |
| Authenticate | Using the Editor application password, `GET /wp-json/wp/v2/users/me?context=edit` returned HTTP 200 for the same ID and Editor role. The capabilities object confirmed `edit_pages=true` and no effective `manage_options`. |
| Test access | A fresh, cookie-free request on the same origin used the same Editor application password for MCP `initialize` only. WordPress returned HTTP **403** with `rest_forbidden` and no successful JSON-RPC result. No tool was invoked as the Editor. |
| Revoke | Deleting that application password returned HTTP 200 and `deleted=true`. A follow-up list showed zero remaining. |
| Remove | The account owned no posts or pages. Deleting only that test account returned HTTP 200 and `deleted=true`. An administrative lookup returned HTTP 404 `rest_user_invalid_id` and a separate login search found no match. |

The successful identity check and application-level refusal satisfy the [transport permission test](../../tests/integration/mcp_http_test.py) for this Editor. The result is consistent with the [administrator capability check](../../src/Foundation/AbilityRegistrar.php). It does not establish individual tool behavior after initialization or coverage of every role.

## Scope of the verification

WordPress briefly displayed “Connection lost” during the responsive Column check. Two later page-structure reads returned `socket.timeout: The read operation timed out`. A longer read succeeded. No save was attempted.

After the editor tab closed, fresh authenticated WordPress REST reads matched both pre-test raw-content SHA-256 digests, byte counts and publication statuses. The draft remained a draft and the published page remained published. This comparison covers the saved page bodies and statuses only. Temporary editor locks, authentication bookkeeping, autosaves, revisions and other metadata were outside the comparison. The [independent storage audit](STAGING-ACCESS-REPORT.md) was not repeated.

These results supersede the two pending checks in the earlier report. Hosted MCP writes stayed disabled. The tests did not include restoration, creating a page, saving and reopening it, or rollback. Testing was confined to the designated staging application. Any future hosted write test still requires separate implementation, an appropriate current recovery point and explicit approval.
