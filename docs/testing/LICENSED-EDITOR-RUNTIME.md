# Licensed Avada editor runtime and adapter design

**Deliverable A · 31 December 2026 UTC · Local observation complete. Keep persistent editing blocked.**

The licensed editor can leave the backend without saving the form being displayed. In one controlled failure it changed the page template anyway. In a second run, an ordinary lock refresh was enough to leave a Text Block edit behind. In Live Builder, a delayed reset marked a newer Page Options change clean. None of these routes provides a verified commit signal for an adapter.

This report documents baseline vendor behavior on one disposable draft. There is no adapter implementation, release approval or hosted test in this change.

## Scope and provenance

- Development base [fc827439bf1d2c817ea483a8c8c8efefa0f26163](https://github.com/bgbs/classic-avada-mcp/commit/fc827439bf1d2c817ea483a8c8c8efefa0f26163) on `development/avada-7.17.2`. Followed [the licensed handoff](../LICENSED-EDITOR-INTEGRATION.md) and [route inventory](../AVADA-SAVE-ROUTES.md). All seven existing checks passed for [7ef7da1](https://github.com/bgbs/classic-avada-mcp/commit/7ef7da120cd6e7d9b3354ed2c2ed563d8fef0146) and [fc82743](https://github.com/bgbs/classic-avada-mcp/actions/runs/52913893487), including [foundation and packaging](https://github.com/bgbs/classic-avada-mcp/actions/runs/52913893444). No rerun of the synthetic suite.
- Fresh loopback WordPress 7.2, PHP 8.4.27, SQLite Database Integration 3.2.1, macOS arm64, Playwright 1.62.1 with headless Chromium 151.0.7922.34 at 1540 × 980. The cached distributions matched all 4,127 WordPress and 41 SQLite manifest entries. Separate database, fresh browser profile, blocked outbound browser and WordPress HTTP, suppressed mail and cron. No hosted data, activation service, imported settings, existing site, MCP plugin or CI handler. SQLite evidence does not establish MySQL/InnoDB transaction behavior.
- One synthetic unpublished `page` with an active Builder marker, Flex container, row, column, heading and Text Block. A local administrator authored it. A second synthetic Editor exercised non-author autosaves on the same draft after normal lock release. The clean install's sample page was the untouched sentinel. No other page was edited. Tests used the native UI, selected DOM clicks, TinyMCE and inline controls, the native autosave trigger and authenticated requests.
- Private source reference `bgbs/avada-classic@154dc21c6dd575f98a49c2aa6dd895ac6db21037` identifies the Builder and Core archives. **Its theme header says 7.17.2.** The tested local archive and active theme both report **7.17.3**. The active shared PHP app, panel, metabox and Page Options files match the reference Git blobs. Do not attribute the entire newer theme to that commit. No Patcher update or source edits were applied. Byte comparison after shutdown found all 4,738 extracted files unchanged, with no extra files under those three roots.

| Actual archive | Version | Files compared | ZIP SHA-256 |
|---|---|---:|---|
| Avada | 7.17.3 | 1,984 | `f9c2fb508d6c9de8528c410388b4cb1a6ab69224968b9f64bf188df5f968b26f` |
| Builder | 3.17.3 | 2,687 | `cf5b07c838b34d1de9f7b6cb7b97075ba1d6d0e372f713811260ba46ba3c7927` |
| Core | 5.17.3 | 67 | `f67dd96696fe62a7d52f767abf55a140637a784e50ae2db6b7d264ef7e3cc31b` |

Browser event listeners, conditional debugger logpoints on the loaded functions, request field inventories and response shapes were paired with local PHP observations of hook registration, dispatch order, script dependencies, metadata events and write call stacks. Observers did not replace licensed callbacks. Two browser-local failure responses, reconnect stimuli and one stopped destination are identified below. No raw payloads, credentials, cookie values, signed proofs, proprietary implementations or browser archives are included.

## What happened in the native editor

### Backend hydration, Save Draft and Preview

1. The first edit GET wrote `_fusion` through `Fusion_Data_PostMeta::maybe_load → get_all_meta → Fusion_Deprecate_Pyre_PO::migrate`, then acquired `_edit_lock` (s00–01). The migrated value was six bytes. Capturing a proof before migration would immediately make it stale. The initial request also ran first-use option and cache work.
2. The backend exposed `FusionPageBuilderEvents` and TinyMCE before DOM ready. The app appeared around DOM ready. In the first load, window load preceded `fusion-save-history-state` and the document's `fusion-builder-content-updated`. TinyMCE was initialized by those later events. Five Builder models hydrated. The initially stored 318 bytes became 434 bytes in the content field before the first submission. Script availability, model readiness and final serialization are separate milestones.
3. Save Draft through the Builder control submitted the real `post.php` form. The first unedited submission stored 438 bytes, created one revision, updated Page Options and added `_edit_last` and `_wp_page_template` (s02). The next no-edit save kept those 438 bytes, the same revision and stable metadata, while dates and lock changed (s03). Setting the backend transition option to Fade persisted and reopened as Fade without adding a revision (s04).
4. Preview after changing only the title sent `action=editpost` with the preview field, HTTP 302 to a separate preview tab (page ID and preview query keys). The parent **title changed** and a second revision appeared (s05). The body was unchanged. A preview must enter the guard before native form dispatch.
5. The full native form and Heartbeat used different line endings. The first 438-byte revision becomes exactly the 434-byte stored autosave after converting four CRLF pairs to LF. The final 1,537-byte revision becomes exactly the 1,533-byte parent by the same conversion. The initial 318 → 438 expansion and later modal expansion require separate serialization review. Preserve raw bytes.

### An edited Text Block could be left behind

| Observation | Native transition after modal Save (s31–33) | Explicit Save Draft after repeating the edit (s37–40) |
|---|---|---|
| Builder model and main TinyMCE | Both contained the new marker. Main editor 445 → 1,542 bytes. | Both contained it. Main editor 445 → 1,550 bytes. |
| Underlying content field immediately after modal Save | Still 428 bytes, marker absent | Still 436 bytes, marker absent |
| Native dispatch | Only the refresh-lock fields went into Heartbeat. There was no autosave body or autosave result. | Capture-phase submit still saw 436 bytes. Before unload the field had 1,533. Form encoding sent 1,537. |
| Actual result | Template AJAX and Live navigation still followed. Parent stayed 446 bytes. Live rendered the old text. | Parent received 1,537 bytes and a revision. Both the reopened backend and the next Live view showed the marker. |

This was the same modal edit on the same draft at two different baselines. It shows a synchronization risk without establishing the internal reason the autosave was omitted. The editor must finish pending modal and inline input, serialize and verify the actual submission. Listening only to the hidden field or the early submit event misses work.

### Transition and Heartbeat outcomes

The backend Live control (`#fusion_toggle_front_end`) displayed confirmation, requested autosave, reacted to a Heartbeat tick, sent `update_page_template_post_meta`, then loaded the Live shell (`page_id`, `fb-edit`) and its iframe (`page_id`, `builder`, `builder_id`). All five template requests returned HTTP 200. The template endpoint received no proof of a committed autosave.

| Trigger | HTTP and callback evidence | Independent outcome |
|---|---|---|
| Author autosave (s05–06) | Native `wp.autosave.server.triggerSave`, 200 with `wp_autosave.success` and message | Parent title and content changed, revision count stayed two. |
| Combined author save (s07–08, s39–40) | Explicitly queued native lock data in the first case. The final transition sent both keys naturally after the second user existed. 200 with new lock and autosave result. | Parent changed in both. Final Live readback contained the saved modal text. |
| Failed transition (s08–09) | Locally fulfilled just the outgoing autosave with HTTP 200 and `wp_autosave.success=false`. No parent request reached PHP. The native tick, template request and redirect still ran. | **Template changed from default to 100-width.php.** Parent and revisions were identical. The unsaved title did not travel. The metadata request and Live load reached WordPress normally. |
| Author transition (s18–19) | Real 200 autosave, then template request and both documents | New parent title and 429-byte body. No extra revision. |
| Non-author Editor (s25–27) | Real combined lock and autosave, followed by a second combined request on transition. Both had the same structural success fields as a parent save. | First created a 428-byte autosave revision. Second updated that revision in place and still invoked template AJAX and navigation. Parent remained unchanged. Live showed the original parent title. |
| Lock-only tick (s32–33) | 200 with new lock, auth status and server time only | Live loaded without the Text Block change. A tick alone cannot authorize departure. |

The first single-user backend lacked the post lock dialog and omitted automatic lock-refresh fields. With two eligible accounts the dialog was present and the backend sent both branches. Do not require one fixed payload. Check the parent, per-user revision, metadata and response of the actual operation before authorizing any follow-up.

### Live saves, navigation and unsaved changes

- Clean Save produced no save AJAX and no change in the sampled records (s09–10). Inline heading input initially left the page flags empty. In a later trial a rapid toolbar click while the heading was still settling generated no save request. The local heading remained visible, then `builder-content` became dirty (s33–34). Verify editor flush and stable model state before capture.
- The ordinary content plus Wide layout run traced `savePostContent → getAjaxData → getPost(post_id) → builderToShortcodes → getPost(post_content) → setBuilderStatus` before AJAX. The received 447-byte body, heading, Wide metadata and new revision were present in storage (s11–12). An HTTP 200 success envelope contained separate content and Page Options outcomes.
- **The delayed reset affected a newer change.** At +171 ms relative to `fusion-app-saved`, the layout event for Boxed fired. At +2,010 ms the no-argument `contentReset` ran. Dirty flags cleared while the local model still said Boxed and the database still held Wide. A subsequent Save click emitted no save request (s13). A later independent option-only save did persist Boxed, with no parent or revision change (s21–22).
- A local HTTP 409 with nested failure replaced one outbound option-only save before it reached PHP (s14–15). The Save button retained its sending class beyond two seconds. The Page Options flag stayed dirty. No normal confirmation modal appeared, no navigation occurred and storage stayed unchanged. This exercises client failure behavior only.
- **Save & Leave** from the exit menu saved heading-only work, then released the lock and reopened the backend (s22–23). A second run with page settings, content and layout changed the parent title, slug, body and Page Options, created a revision and returned to the backend (s36–37). Both saves returned HTTP 200. The first response body was unavailable during navigation. The second was captured by passing through the actual local response before delivery.
- A native `#fb-preview` iframe logo click entered `checkLink` and the unsaved-work dialog. Save & Leave sent a real content-only request, then called `switchPage` after HTTP 200. The draft changed and a revision was added (s28–29). The harness stopped the destination GET before a different object could load. The exit and switch traces did not require the ordinary saved event or its timer. A listener on that event is too late.
- Browser instrumentation reported an unclassified `AbortError` in each of the five backend-to-Live transition windows. No usable stack accompanied those events. All five reached the Live shell and iframe. Do not attribute these errors to a specific callback or infer a verified outcome from navigation.

### Locks and reconnect

Live Heartbeat sent its own page target. In the canceled-reload test the browser dismissed the unload dialog and stayed dirty in Live. The native release POST nevertheless returned 200 and deleted the draft's lock (s15–16). The next native Heartbeat re-added it (s17). Leaving Live for the page list removed it again. Backend release used the separate core action, which updated the lock row. A lock disappearing does not establish that a tab has closed.

For reconnect, the harness supplied disconnect and reconnect events on the local document. A separate authenticated Heartbeat with an intentionally invalid local nonce entered the native expired-nonce branch and returned HTTP 200 with `nonces_expired`, `fusion_builder.fusion_load_nonce`, `rest_nonce` and `heartbeat_nonce`. Delivering that response after a controlled disconnect changed the Live connection flag from true to false and back to true and fired `fusion-disconnected` / `fusion-reconnected`. The returned Builder nonce equaled the current one within the tick. Local dirty work survived (s34–35). Real cookie expiration, a new nonce interval and interactive lock takeover were not exercised.

## Callback map and proposed boundaries

Paths are relative to WordPress, with `T` for the Avada theme, `B` for the Builder plugin and `C` for Core. Numbers in parentheses are registered priorities. A callback registration is not proof that each internal branch wrote data. Line numbers identify declarations in the local source, including unminified reference locations where indicated. See the hash inventories below.

### Load and client dispatch

| Surface | Observed registration, dependency or event order | Adapter design |
|---|---|---|
| Backend | `admin_enqueue_scripts` (10) → `FusionBuilder::admin_scripts` at B/inc/class-fusion-builder.php#2593. `fusion_builder_admin_scripts_hook` (10) ran `Fusion_Dynamic_Data::backend_builder_data` at B/inc/class-fusion-dynamic-data.php#944. Handle `fusion_builder` loaded B/js/fusion-builder.js with jquery, jquery-ui-core, underscore, backbone and imagesloaded. | A page-specific script can attach early event listeners and include proof in this form before submission. Hold saving until the model, TinyMCE, form and Page Options agree, including pending dialogs. A capture-phase submit listener alone sees an early serialization. Watch both the main editor and the modal’s `element_content` instance. |
| Live shell | `wp_enqueue_scripts` registered `Fusion_App::live_scripts` (997, T/includes/lib/inc/fusion-app/class-fusion-app.php#1865), `FusionSC_Widget::live_scripts` (998, B/shortcodes/fusion-widget.php#85), `Fusion_Panel::live_scripts` (999, T/includes/avada-app/class-fusion-panel.php#543) then `Fusion_Builder_Front::live_scripts` (999, B/front-end/class-fusion-builder-front.php#670). `fusion_enqueue_live_scripts` included `Fusion_Custom_Icon_Set::enqueue_scripts` (10). | Use scoped dependencies and early observation of initialization. The theme supplied the shared PHP library and minified shared JS. The Builder library copy was not the active app. |
| Live app | `fusion_library_frontend_combined` (jquery, underscore, backbone) → `fusion_avada_frontend_combined` (jquery, underscore) → `fusion_builder_frontend_combined` (jquery, underscore, backbone, isotope, packery, diff-dom). All three end in `fusion-frontend-combined.min.js` under different roots. | Assert all three identities and observed order. The three dependency lists alone do not impose that whole order. Bind once per load, then rebind frame listeners on replacement. |
| Live readiness | In the first transition, top-level `FusionEvents` appeared before `FusionApp`, then `fusion-data-updated`, `fusion-app-setup`, `FusionPageBuilderApp`, iframe DOM ready, `fusion-iframe-loaded`, then `fusion-builder-loaded`. Five models and three top-level metadata keys were present. The iframe had its own document and scripts. | Bind proof to the exact server capture used to populate this model. Wait for both shell and frame plus option hydration. Track generation changes on both sides, including inline blur, page-setting and layout events. Never fetch a second token for a potentially older rendered body. |
| Autosave / transition | Document `heartbeat-send`, `heartbeat-tick`, backend `#fusion_toggle_front_end`, template AJAX, redirect. Live and core use distinct lock targets. | Proof can be staged before send using the load-bound state and a narrowly scoped Heartbeat listener. Require both targets to match. The current vendor continuation can still run on any tick. Own the reviewed transition before its click handler and block standalone template writes server-side. |
| Ordinary Live and Save & Leave | `savePostContent`, `getAjaxData`, optional serializer, conditional post and metadata fields, native AJAX callback, then reset **or** immediate switch/exit. Reference source T/includes/lib/inc/fusion-app/fusion-app.js near 582, 1075, 1337 and 2047. | Data is available before dispatch. No tested public hook was found that atomically adds proof, waits for verification and suppresses every original completion. Use a reviewed version-bound entry and completion path or refuse the operation. Do not patch source, replace global AJAX or treat a success event as permission to navigate. |

### Server-side entry and mutation order

| Entry or hook | Registered handler and observed effects | Required boundary |
|---|---|---|
| First backend GET | T/includes/lib/inc/class-fusion-data-postmeta.php#291, #201 and T/includes/class-fusion-deprecate-pyre-po.php#99, then core lock acquisition | Complete authorized migration first. Bind a consistent raw state and its loaded model together. Refuse a mismatch or unknown migration. |
| `admin_action_editpost` → wp-admin/post.php → `edit_post` | The form submitted native custom-field rows. The trace showed `update_metadata_by_mid` on the Builder status and `_edit_last` before `wp_insert_post_data`. Template metadata was added through `wp_insert_post`. | Check the whole classic operation before the first metadata write. Preserve native authentication, capability, nonce, field validation, slashing and sanitization. `save_post` and insert-data filters alone are late. |
| `save_post` on the backend | Priority 10 registrations included `Fusion_Dynamic_CSS::reset_post_transient` and `post_update_option` (T/includes/lib/inc/class-fusion-dynamic-css.php#385, #409), `PyreThemeFrameworkMetaboxes::save_meta_boxes` (T/includes/metaboxes/metaboxes.php#359), `fusion_builder_save_meta` (B/inc/helpers.php#919), `Fusion_Hubspot::add_form` (B/inc/class-fusion-hubspot.php#184) and `FusionBuilder::metabox_settings_save_details` (B/inc/class-fusion-builder.php#2099). | Verify raw template, Builder status and complete `_fusion` rows. Treat Google Fonts, custom CSS, external integration and other side effects as separate unsupported changes until bounded. Registration did not establish an outbound call. |
| `wp_after_insert_post` | `wp_save_post_revision_on_insert` (9, wp-includes/revision.php#109) and `Fusion_Multilingual::wpml_translation_pt_taxonomies` (10). Nested revision saves and dynamic CSS option writes were visible. | Verify revision identity, prior history and unrelated rows. Separately review terms, translation plugins and irreversible cache effects. |
| `wp_ajax_heartbeat` | `wp_ajax_heartbeat` (1, wp-admin/includes/ajax-actions.php#3470). `heartbeat_received` registered `Fusion_Builder_Front::heartbeat_lock_post` (10, B/front-end/class-fusion-builder-front.php#1372), `wp_check_locked_posts` (10), `wp_refresh_post_lock` (10) and `heartbeat_autosave` (500, wp-admin/includes/misc.php#1424). | Validate the original proof before the first participating lock or autosave callback. Distinguish parent, isolated revision and lock-only outcomes by rereading storage. No lock action can refresh the editing baseline. |
| `wp_refresh_nonces` | `Fusion_App::fusion_refresh_nonces` (10, shared theme app PHP#2622) with core post, metabox and heartbeat refresh callbacks at 10. `heartbeat_send` includes `wp_auth_check` (10). | Authentication recovery may replace a nonce. It must never reissue a current editing snapshot for an older working copy. |
| Template, release | `wp_ajax_update_page_template_post_meta` → `Fusion_Builder_Admin::update_page_template_post_meta` (10, B/inc/class-fusion-builder-admin.php#821). `wp_ajax_fusion_release_post_lock` → `Fusion_Builder_Front::release_post_lock` (10, front PHP#1399). Core `wp_ajax_wp-remove-post-lock` → `wp_ajax_wp_remove_post_lock` (1, wp-admin/includes/ajax-actions.php#2923). | The first route can write independently. Gate it before priority 10. Track release separately from navigation and confirmation. Never clear another editor's lock to allow an MCP operation. |
| Live AJAX | `wp_ajax_fusion_app_save_post_content` → `Fusion_App::fusion_app_save_post_content` (10, shared theme app PHP#2121). Its shared `set_data` parser is near #420. `fusion_save_post_object` → `Fusion_Builder_Front::save_builder_content` (10, front PHP#1268) on content saves. | Enter before the native parser can act on additional scopes. Preserve all vendor and core checks. Scope post details, publish state and any taxonomy, term or object target up front. |
| Live completion | After the parent and revision writes, `fusion_save_post` dispatched `Fusion_Template_Builder::reset_all_caches` (10, B/inc/class-fusion-template-builder.php#2895) then `Fusion_Panel::fusion_panel_save` (10, T/includes/avada-app/class-fusion-panel.php#319). It wrote `_fusion`. The option-only request entered this hook without `wp_insert_post_data`. `fusion_builder_custom_save` and `fusion_save_data` fired with no registered handlers observed, then AJAX termination used `wp_die_ajax_handler`. | Inspect registrations on every supported build. No outer transaction or post-commit receipt was demonstrated around the terminating native handler. Reject any unreviewed extension, partial outcome, early response or side effect that cannot be safely bounded. |

**Design decision.** Instrumentation can attach to each reviewed form, Heartbeat and selected Live entry before transmission. Reliable control of every late callback remains unproven. The PHP handler terminates its own response and may reset caches outside database rollback. A simple before/after hook pair is insufficient. Keep the writer unavailable until a separately reviewed adapter can retain native checks, validate a signed load/session under the same locks as persistence, verify each intended mutation and one version advance, then independently verify the committed state before releasing a correlated response. Require a single composite transition or refuse it. A revision-only outcome never permits a parent transition.

Keep the current work, last submitted form, acknowledged baseline and unresolved result separate. A failure or lost response must retain both copies, warn on navigation and require explicit review without replay. Changes made after submission must survive any vendor timer. Preserve explicit local export, including work over 131,072 UTF-8 bytes. Keep the submission limit and do not silently persist private work to browser storage. On a successful transition, load the destination independently. Do not extend a page proof to global options, shared library/layout objects, terms, archives, menus, forms, off-canvas, other post types, multi-target payloads or unknown custom data.

## Request and response inventory

All AJAX rows used local WordPress `admin-ajax.php`. Listed names describe transport fields only. Form parameters arrive as strings, including numeric IDs and flags. Bracketed parameter names become nested arrays in PHP. JSON responses used booleans, strings, numbers and nested objects. No application-specific signed proof was supplied to Avada. Field names below identify controls only. Sensitive values were excluded.

| Operation | Request fields or conditional scope | Response and ordering |
|---|---|---|
| Backend edit / Save Draft | GET `post.php` with post and action. POST URL-encoded form with 182 pairs, 144 distinct names. | Edit 200. Save 302 then edit reload. Browser submits the form before leaving. |
| Preview | Same POST with 181 pairs, 143 distinct names. The save button field was absent. | 302 then preview tab. Parent persistence preceded the view. |
| Heartbeat | `action`, `screen_id`, `interval`, `_nonce`, `has_focus` and conditional `data` branches. `wp_autosave` contained `post_id`, `post_type`, `post_author`, `post_title`, `content`, `excerpt`, `catslist`, `_wpnonce` and sometimes `post_name`. `wp-refresh-post-lock` contained `post_id` and `lock`. Live used `fusion-post-lock-id`. | HTTP 200 with applicable `wp_autosave` and `wp-refresh-post-lock.new_lock` objects, `wp-auth-check` boolean and numeric `server_time`. The Live lock POST could change metadata with only auth and time in the response. The expired-nonce probe sent action, screen and nonce only. |
| Template and Live release | Each used `action`, `post_id`, `fusion_load_nonce`. Core's separate release action also reached PHP. | Template and Live release returned 200. Only the independent storage read established a change. Core page-hide beacon field capture was incomplete. |
| Live content and/or settings | Always observed `action`, `post_id`, `fusion_load_nonce`, `custom`, `builder_id`, `query[page_id]`, `option_name`. Conditional `post_content` is a string. `meta_values` and `post_details` are nested form-encoded strings. | Ordinary content plus layout returned 200 with boolean success and separate string outcomes under `data.success.content` and `data.success.page_options`. The layout-only POST omitted content and returned only the latter. Switch sent content only and returned the former. The full exit POST included all three optional scopes and both outcomes. |
| Failure controls | Intercepted locally before the relevant PHP save. One negative autosave result and one HTTP 409 with a failure array. | The first permitted a downstream native write. The second left the Save UI sending. Neither proves a deployed server-side rejection. No real partial commit, lost-response injection or stale-proof rejection was tested here. |

<details>
<summary>Observed form field names, with dynamic row identifiers normalized</summary>

**Backend fields outside Page Options**

`_wpnonce`, `_wp_http_referer`, `user_ID`, `action`, `originalaction`, `post_author`, `post_type`, `original_post_status`, `referredby`, `post_ID`, `meta-box-order-nonce`, `closedpostboxesnonce`, `post_title`, `samplepermalinknonce`, `content`, `fusion_settings_nonce`, `fusion_use_builder`, `save`, `wp-preview`, `hidden_post_status`, `post_status`, `hidden_post_password`, `hidden_post_visibility`, `visibility`, `post_password`, `mm`, `jj`, `aa`, `hh`, `mn`, `ss`, `hidden_mm`, `cur_mm`, `hidden_jj`, `cur_jj`, `hidden_aa`, `cur_aa`, `hidden_hh`, `cur_hh`, `hidden_mn`, `cur_mn`, `original_publish`, `parent_id`, `page_template`, `menu_order`, `_thumbnail_id`, `fusion_builder_nonce`, `_fusion_builder_custom_css`, `_fusion_google_fonts`, `avada_media`, `meta[row][key]`, `_ajax_nonce`, `meta[row][value]`, `metakeyselect`, `metakeyinput`, `metavalue`, `_ajax_nonce-add-meta`, `advanced_view`, `post_name`, `post_author_override`, `hue`, `saturation`, `lightness`, `alpha`, `container_hundred_percent_animation_speed`

**Backend Page Options** under `_fusion` (dots denote nested keys)

`tracking_code`, `space_head_close`, `space_body_open`, `space_body_close`, `layout`, `_page_transitions`, `bg_color`, `bg_image.url`, `bg_image.id`, `bg_full`, `_bg_repeat`, `_container_hundred_percent_animation`, `container_hundred_percent_animation_speed`, `container_hundred_percent_dots_navigation`, `display_header`, `header_100_width`, `header_bg_color`, `mobile_header_bg_color`, `header_bg_image.url`, `header_bg_image.id`, `header_bg_full`, `_header_bg_repeat`, `_displayed_menu`, `_slider_type`, `_wooslider`, `_elasticslider`, `slider_position`, `avada_rev_styles`, `fallback.url`, `fallback.id`, `slider_visibility`, `demo_slider`, `_page_title_bar`, `page_title_bar_bs`, `page_title_bar_text`, `page_title_alignment`, `page_title_custom_text`, `page_title_font_size`, `page_title_color`, `page_title_line_height`, `page_title_custom_subheader`, `page_title_subheader_font_size`, `page_title_subheader_color`, `page_title_100_width`, `page_title_height`, `page_title_mobile_height`, `page_title_bg_color`, `page_title_border_color`, `page_title_bg.url`, `page_title_bg.id`, `page_title_bg_retina.url`, `page_title_bg_retina.id`, `page_title_bg_full`, `page_title_bg_parallax`, `show_first_featured_image`, `hundredp_padding`, `main_padding.top`, `main_padding.bottom`, `content_bg_color`, `content_bg_image.url`, `content_bg_image.id`, `content_bg_full`, `_content_bg_repeat`, `_pages_sidebar`, `_pages_sidebar_2`, `default_sidebar_pos`, `responsive_sidebar_order`, `_sidebar_sticky`, `sidebar_bg_color`, `footer_widgets`, `footer_copyright`, `footer_100_width`, `seo_title`, `meta_description`, `meta_og_image.url`, `meta_og_image.id`, `seo_index`, `seo_follow`, `seo_canonical`

**Full Live exit post details**

`post_id`, `post_permalink`, `post_title`, `post_name`, `post_type`, `post_type_name`, `post_status`, `post_password`, `post_date`, `post_parent`, `menu_order`, `post_author`

**Full Live exit metadata**

`_fusion[bg_full]`, `_fusion[display_header]`, `_fusion[header_bg_full]`, `_fusion[slider_visibility]`, `_fusion[show_first_featured_image]`, `_fusion[main_padding][top]`, `_fusion[main_padding][bottom]`, `_fusion[content_bg_full]`, `_fusion[seo_index]`, `_fusion[seo_follow]`, `_fusion[page_transitions]`, `_fusion[header_bg_repeat]`, `_fusion[slider_type]`, `_fusion[wooslider]`, `_fusion[elasticslider]`, `_fusion[pages_sidebar]`, `_fusion[pages_sidebar_2]`, `_fusion[layout]`, `_wp_page_template`, `fusion_builder_status`

The full Live exit shape is one concrete projection. The 79 distinct backend Page Options names include leading underscores and nested image or padding fields. The Live projection used 20 keys across Page Options, template and Builder status. Other options, omitted controls, duplicates, empty strings, defaults and absent rows require separate interpretation. Never infer a reset from absence.

</details>

## Storage evidence

A separate process opened SQLite read-only at quiescent checkpoints, without WordPress or its object cache. It required no nonempty journal/WAL and a stable file size and modification time during each read. Each snapshot covers one parent row, metadata rows in ID order, revisions with their own metadata, the sample page, selected options and a separate uploads scan. The table is an operation ledger. The preceding row is the before-state. Background lock ticks and first-use initialization can occur between checkpoints. For attribution, use the PHP write traces above.

- All **43** samples showed a draft. The sentinel stayed at one parent, one metadata row, zero revisions and the same combined SHA-256 `da255d080f59767a5311b4b3aaab2fa9a460f9c9b558820103374eabf56fab6d`. The last independent read after shutdown matched the preceding snapshot apart from capture time.
- Across 14 parent-writing form, autosave and Live operations with captured content, the decoded request content SHA-256 matched the resulting stored body. The revision-only requests matched the isolated revision body instead. Matching submitted bytes does not prove the editor submitted everything the user had typed.
- Metadata includes `fusion_builder_status`, `_fusion`, `_wp_page_template`, `_edit_last` and `_edit_lock` when present. The Builder marker remained active. The template moved from absent to `100-width.php`, then to `default` at s07, and back to `100-width.php` at s09. The first save expanded the six-byte migrated Page Options row to 837 bytes. Fade yielded 841, Live Wide 638, Live Boxed 639 and the later full backend submission 865. These are distinct serializations. A no-op for content need not be a no-op for metadata.
- Selected options included theme and plugin identity, theme mods, Avada and Fusion state, CSS cache options, reading settings and permalink state. First load included changes to `avada_disable_builder`, `avada_disable_encoding` and `fusion_patcher_messages`. Preview changed `theme_mods_Avada` and produced a script and stylesheet. The first Live load added a second generated script. Subsequent sampled option changes were concentrated in `fusion_dynamic_css_ids` and `fusion_dynamic_css_posts`. SQL traces included these updates under nested revision saves. No claim is made about every option, filesystem effect, object cache or outbound integration.
- Body and Page Options hashes use stored bytes. Parent and collection hashes use SHA-256 of compact, key-sorted JSON with ordered row IDs and field/value digests. Columns show counts and 12-hex SHA-256 prefixes. A dash means the row was absent. Revision counts include the isolated autosave.

<details>
<summary>43 paired checkpoints, including failed, canceled and no-op operations</summary>

| Step | Completed action | Parent | Body B / hash | Meta rows / hash | Page Options | Revisions / hash | Options / hash | Uploads / hash |
|---|---|---|---|---|---|---|---|---|
| s00 | Create draft and active Builder marker | 217e868ca9e4 | 318 / 969ae8950123 | 1 / 135f95dab396 | – | 0 / 4f53cda18c2b | 18 / d257d1f7fb71 | 0 / 44136fa355b3 |
| s01 | First backend open | 217e868ca9e4 | 318 / 969ae8950123 | 3 / 6a5c52601548 | 35786c7117b4 | 0 / 4f53cda18c2b | 21 / 241c1e23e8ef | 0 / 44136fa355b3 |
| s02 | First Save Draft without manual edits | 5c5076d8905c | 438 / b5532ac2f660 | 5 / 657a507e09d5 | e0811ca4321b | 1 / dce8b5408d8d | 21 / 8cc16b75fc12 | 0 / 44136fa355b3 |
| s03 | Second Save Draft without edits | 2146144bf703 | 438 / b5532ac2f660 | 5 / 4dbfbff24cb3 | e0811ca4321b | 1 / dce8b5408d8d | 21 / 8cc16b75fc12 | 0 / 44136fa355b3 |
| s04 | Transitions option set to fade and saved | 2e64780c8dac | 438 / b5532ac2f660 | 5 / 109566eb576b | faf0fdb94577 | 1 / dce8b5408d8d | 21 / 8cc16b75fc12 | 0 / 44136fa355b3 |
| s05 | Native Preview after title change | 8a5065027eda | 438 / b5532ac2f660 | 5 / 682686b518c8 | faf0fdb94577 | 2 / cde8257575e8 | 21 / ea0b6aafd2f3 | 2 / f20f06ce54d7 |
| s06 | Author autosave | 0c5a8e8d86dc | 434 / 994a757838ce | 5 / f3f38854be52 | faf0fdb94577 | 2 / cde8257575e8 | 21 / a19cb987db62 | 2 / f20f06ce54d7 |
| s07 | Save Draft with default template | 5892ae308d9a | 438 / b5532ac2f660 | 5 / 5438344d6e3a | faf0fdb94577 | 3 / 7acb8b921f3d | 21 / 295eb5244203 | 2 / f20f06ce54d7 |
| s08 | Author autosave with explicitly queued lock | 853949280ba9 | 434 / 994a757838ce | 5 / 63a969b887ec | faf0fdb94577 | 3 / 7acb8b921f3d | 21 / 295eb5244203 | 2 / f20f06ce54d7 |
| s09 | Failed autosave envelope → template → Live | 853949280ba9 | 434 / 994a757838ce | 5 / 06055823a453 | faf0fdb94577 | 3 / 7acb8b921f3d | 21 / 295eb5244203 | 3 / 8231f1dfb900 |
| s10 | Clean Live Save click | 853949280ba9 | 434 / 994a757838ce | 5 / 06055823a453 | faf0fdb94577 | 3 / 7acb8b921f3d | 21 / 295eb5244203 | 3 / 8231f1dfb900 |
| s11 | Inline edit plus Wide, before save | 853949280ba9 | 434 / 994a757838ce | 5 / 2dad00bd0aae | faf0fdb94577 | 3 / 7acb8b921f3d | 21 / 295eb5244203 | 3 / 8231f1dfb900 |
| s12 | Live save, then Boxed during delayed reset | fbd1f368873b | 447 / 688c5e02b289 | 5 / 7f3a1ecaef77 | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s13 | Save click after flags cleared | fbd1f368873b | 447 / 688c5e02b289 | 5 / d138950b2a07 | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s14 | Prepare layout-only change | fbd1f368873b | 447 / 688c5e02b289 | 5 / d138950b2a07 | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s15 | Intercepted Live 409 | fbd1f368873b | 447 / 688c5e02b289 | 5 / d138950b2a07 | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s16 | Cancel reload, stay in Live | fbd1f368873b | 447 / 688c5e02b289 | 4 / 2e69ba77ac70 | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s17 | Native lock refresh | fbd1f368873b | 447 / 688c5e02b289 | 5 / b91209f63fef | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s18 | Return to backend | fbd1f368873b | 447 / 688c5e02b289 | 5 / 4cf1333b658e | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s19 | Author transition with changed title | d76f8e0cb335 | 429 / 8a59d9c55182 | 5 / 82f397de284a | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s20 | Before disconnect test | d76f8e0cb335 | 429 / 8a59d9c55182 | 5 / 82f397de284a | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s21 | Simulated reconnect and native Heartbeat | d76f8e0cb335 | 429 / 8a59d9c55182 | 5 / e381b9c7d9aa | e07c472cd0b2 | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s22 | Save Boxed only | d76f8e0cb335 | 429 / 8a59d9c55182 | 5 / 5b4e172e2b9d | 81533429103c | 4 / 2ffc04d74b55 | 21 / fba1e43f4d45 | 3 / 8231f1dfb900 |
| s23 | Save and Leave to backend, heading only | f5c6b698e1f9 | 446 / ab28c37bea59 | 5 / aa1aec29a4de | 81533429103c | 5 / 782e9ab02f3a | 21 / 2a5882f0bde1 | 3 / 8231f1dfb900 |
| s24 | Leave backend for list | f5c6b698e1f9 | 446 / ab28c37bea59 | 5 / ff1e286231bf | 81533429103c | 5 / 782e9ab02f3a | 21 / 2a5882f0bde1 | 3 / 8231f1dfb900 |
| s25 | Non-author Editor opens same draft | f5c6b698e1f9 | 446 / ab28c37bea59 | 5 / 943783b40074 | 81533429103c | 5 / 782e9ab02f3a | 21 / 4d6e7b548a3f | 3 / 8231f1dfb900 |
| s26 | Non-author combined autosave | f5c6b698e1f9 | 446 / ab28c37bea59 | 5 / f524bb725f47 | 81533429103c | 6 / ed0a5e5def3a | 21 / 5e2c4b335594 | 3 / 8231f1dfb900 |
| s27 | Non-author transition with revised title | f5c6b698e1f9 | 446 / ab28c37bea59 | 5 / 1a691388e08d | 81533429103c | 6 / d6da4e8a0fe5 | 21 / 5e2c4b335594 | 3 / 8231f1dfb900 |
| s28 | Prepare native link switch | f5c6b698e1f9 | 446 / ab28c37bea59 | 5 / 1a691388e08d | 81533429103c | 6 / d6da4e8a0fe5 | 21 / 5e2c4b335594 | 3 / 8231f1dfb900 |
| s29 | Save and switch, destination stopped | 65973a7a1691 | 446 / 036cf3ffc6fa | 5 / 1a691388e08d | 81533429103c | 7 / 59f0dfb6ae26 | 21 / 5df1324c02aa | 3 / 8231f1dfb900 |
| s30 | Leave Live for list | 65973a7a1691 | 446 / 036cf3ffc6fa | 4 / ab7a2fd2cd71 | 81533429103c | 7 / 59f0dfb6ae26 | 21 / 5df1324c02aa | 3 / 8231f1dfb900 |
| s31 | Author reopens backend | 65973a7a1691 | 446 / 036cf3ffc6fa | 5 / 343aab86ffea | 81533429103c | 7 / 59f0dfb6ae26 | 21 / 5df1324c02aa | 3 / 8231f1dfb900 |
| s32 | Builder Text Block modal edit | 65973a7a1691 | 446 / 036cf3ffc6fa | 5 / 639568a3d12f | 81533429103c | 7 / 59f0dfb6ae26 | 21 / 5df1324c02aa | 3 / 8231f1dfb900 |
| s33 | Transition after modal edit | 65973a7a1691 | 446 / 036cf3ffc6fa | 5 / 8ab97d59e51f | 81533429103c | 7 / 59f0dfb6ae26 | 21 / 5df1324c02aa | 3 / 8231f1dfb900 |
| s34 | Immediate inline heading Save click | 65973a7a1691 | 446 / 036cf3ffc6fa | 5 / 8ab97d59e51f | 81533429103c | 7 / 59f0dfb6ae26 | 21 / 5df1324c02aa | 3 / 8231f1dfb900 |
| s35 | Expired nonce response and reconnect exercise | 65973a7a1691 | 446 / 036cf3ffc6fa | 5 / 8ab97d59e51f | 81533429103c | 7 / 59f0dfb6ae26 | 21 / 5df1324c02aa | 3 / 8231f1dfb900 |
| s36 | Prepare title, layout and content | 65973a7a1691 | 446 / 036cf3ffc6fa | 5 / 8ab97d59e51f | 81533429103c | 7 / 59f0dfb6ae26 | 21 / 5df1324c02aa | 3 / 8231f1dfb900 |
| s37 | Save and Leave to backend, three scopes | 2d0b15a49d9f | 454 / 529e0190d073 | 5 / 1f3de09a27f4 | e07c472cd0b2 | 8 / ac785680ed05 | 21 / fc9b059a9ca3 | 3 / 8231f1dfb900 |
| s38 | Repeat Text Block modal edit | 2d0b15a49d9f | 454 / 529e0190d073 | 5 / 40140ef4d1f5 | e07c472cd0b2 | 8 / ac785680ed05 | 21 / fc9b059a9ca3 | 3 / 8231f1dfb900 |
| s39 | Explicit native Save Draft | c59f58bd0b4d | 1537 / c36a07714afe | 5 / 006fd50a52c6 | b2992b45106b | 9 / a6948cec82af | 21 / af5e7a931c30 | 3 / 8231f1dfb900 |
| s40 | Final author combined transition and Live readback | 2a934a180b6c | 1533 / cfd1a15a6d5a | 5 / 14442000a028 | b2992b45106b | 9 / a6948cec82af | 21 / af5e7a931c30 | 3 / 8231f1dfb900 |
| s41 | Leave Live, release lock | 2a934a180b6c | 1533 / cfd1a15a6d5a | 4 / 0cefef3c8290 | b2992b45106b | 9 / a6948cec82af | 21 / af5e7a931c30 | 3 / 8231f1dfb900 |
| s42 | Independent check after server shutdown | 2a934a180b6c | 1533 / cfd1a15a6d5a | 4 / 0cefef3c8290 | b2992b45106b | 9 / a6948cec82af | 21 / af5e7a931c30 | 3 / 8231f1dfb900 |

</details>

## Version and asset evidence

The server's registered handles and paths were joined to script responses by surface. The script appendix includes the SHA-256 of each captured external script body after HTTP decoding. Each matched its local file. Dynamic loads without a matched handle are labeled `dynamic`. Inline localization bodies, credentials and transient URL parameters are excluded. PHP hashes cover the reviewed runtime files and callback definitions. A file fingerprint alone does not prove every method ran.

<details>
<summary>Server and package fingerprints</summary>

| Local path | SHA-256 |
|---|---|
| `wp-admin/includes/ajax-actions.php` | `61ff4eda76e4e5e7c89f969fdec9241755fc048693d93c04cf31eddd40eb5cf6` |
| `wp-admin/includes/misc.php` | `4c0c4064cd04fcdbfa3f21932e184aee6ad46fa1de0d6e745d300e5e05be182f` |
| `wp-admin/includes/post.php` | `debf1698493dda263d28ad4ac287c94c2ffb3dc25146c00da64b283adebc1bb9` |
| `wp-admin/post.php` | `24c8c6d85260363f77aa17baf9a4a7ccddcba4cf5e91b56c30f49a2bbec62841` |
| `B/front-end/class-fusion-builder-front.php` | `1f2650e5c0deec35f0782c7e85e39fd1625ac230f6aea582432d05af6f3924fe` |
| `B/fusion-builder.php` | `bac5f574bb793b3da0a8c5d334e88809349abc458bdce8a724a3eb60c3fd819a` |
| `B/inc/class-fusion-builder-admin.php` | `68faeae1ce2e4226f6d3b14edb5e6f960db55f3acf7dd32f00349c95609d4b88` |
| `B/inc/class-fusion-builder.php` | `a21642d6ec7894db2de82302fdf17dbabeac185114628a67fd5488a583908270` |
| `B/inc/class-fusion-dynamic-data.php` | `bb9ceb0b9401c8a63252df99de88867f04dff42c92e96d191502dbed02da1f89` |
| `B/inc/class-fusion-element.php` | `71d5e14a5f8b51ffcb95936a2c7b873d4aecf7fe2891e5edf447c9a1e457be14` |
| `B/inc/class-fusion-form-builder.php` | `ee0e7437fe5635ee41f07ac1729c4e26e5b524042be0c4ab667a9a8f0b8578f8` |
| `B/inc/class-fusion-hubspot.php` | `8cffcfee359c4c1e609737c73259363283fed902553bdd3657efdd5cb010e8e6` |
| `B/inc/class-fusion-template-builder.php` | `a52fc30ada13c01f55829418dc1f85213cc0c694e4aa2d1443f913ec62383908` |
| `B/inc/helpers.php` | `ad8e56bfdea826f75c8e8b12c33b8996505442c1df596099603d6548ef44924c` |
| `B/shortcodes/fusion-widget.php` | `f251d32fe5dde020a746e48ac58b885116e018bd23952f5ed773b70cfe1f7c9e` |
| `C/fusion-core.php` | `74b178a92e4e9ede9e05f7b0da373777a4a4a6f79ff538a6f9120625e8864519` |
| `C/fusion-slider/class-fusion-slider.php` | `1c050930ae8b3666b160326490df1fb4ba16daec81db3f8b7e67dacc044bbf38` |
| `C/includes/class-fusion-portfolio.php` | `6b09dd6c752bf85db23d313c120b74e43679f0d89a5ab20cafc6c3d260241257` |
| `T/includes/avada-app/class-fusion-panel.php` | `69a6d235d79870e4ba5f8b0cee6f5f034c5daffbe4fde410520244c7312b1abe` |
| `T/includes/class-fusion-deprecate-pyre-po.php` | `faf6361625eedf4775936d4274be9085351bd900490c79feb62ead601cc54194` |
| `T/includes/lib/inc/class-fusion-data-postmeta.php` | `c9dd3d21146cd42e834335d7b760b0fef3b965166c3383f5616bcf3fcbb3de5d` |
| `T/includes/lib/inc/class-fusion-dynamic-css.php` | `065e6a9427edc6738c5fb110b8bf7a112544611dc480a29a2decb6aa1fe6d56c` |
| `T/includes/lib/inc/class-fusion-media-query-scripts.php` | `7340483cfb512c60ed3c3257098ab01c984cab8640f0f9fc02b93b0f00316a4c` |
| `T/includes/lib/inc/class-fusion-multilingual.php` | `ca7d159e1efb279cd74c4b293de68ba9442e32f1017c29ab674d0293114359a2` |
| `T/includes/lib/inc/class-fusion-patcher-checker.php` | `4b1806ddbc8ef1fea2d21d8648f93b2ab6aa183206eaf23008503f442a9023a8` |
| `T/includes/lib/inc/class-fusion-scripts.php` | `8e2c193d96a125b84e091af31e1aa2fa5144c18d576cb8ca084510f5e2253d70` |
| `T/includes/lib/inc/custom-icons/class-fusion-custom-icon-set.php` | `c4bcb97262c77ad0b8a75ca63649f6d72893246f6946c315cee037b4f3871ebe` |
| `T/includes/lib/inc/fusion-app/class-fusion-app.php` | `53997b47b126cb7a44110f752a34ae0318dd847efd75bf4cfc2b4c98d3cab227` |
| `T/includes/metaboxes/metaboxes.php` | `a61e39a2a33c9825e05d424788580e8577ded14b17e0031a58b3fcd4a724568f` |
| `T/style.css` | `86dbcde1d0ead63f8aa2548d3e78e0bb4a12a84cb33629fc41d6057eb7197f33` |
| `wp-includes/post.php` | `6ff8d19b7b12dead061ee2a24540542d13a0cae98526541b8527e7b52b9b3a53` |
| `wp-includes/revision.php` | `5f1f00b6e73069344e86a8814bc6325908b7669da605a1b90b74fc926c4d996b` |

</details>

<details>
<summary>Script inventory by surface and handle, 329 distinct entries</summary>

B = backend (177), P = preview (5), L = Live shell (100), I = Live iframe (163). Shared entries can appear in more than one surface. Surface codes are separate from the path prefixes above. The external Maps dependency and registrations without a matched script body were excluded.

| Surface | Handle | Source | SHA-256 |
|---|---|---|---|
| B | `autosave` | `wp-includes/js/autosave.min.js` | `4189d799362a425f68e0a85f4d421732f0e3bfb16aacc0b39ff22dd8b65eb2c3` |
| B | `avada-fusion-options` | `T/assets/admin/js/avada-fusion-options.js` | `0e4286dc96c1062c4b350113d9ce03abbd7b37fd25e9228e0e361eabc04827ea` |
| I | `awb-utils` | `T/includes/lib/assets/min/js/general/awb-utils.js` | `9cdf909707778ce173e8bfdbeb680750649a26af805a20b4ebd23e01626a34f0` |
| BIL | `backbone` | `wp-includes/js/backbone.min.js` | `9824888215d664c489cf631193c9e29a990e0b3e79bd9a1219f59ddda475fe6e` |
| BL | `fusion-builder-wp-editor-js` | `T/includes/lib/inc/fusion-app/assets/js/wpeditor/wp-editor.js` | `914226b8c679da8e9b534f2ffd75e336a8a04d74c475bd3c11f1f71db424ae71` |
| P | `fusion-scripts` | `wp-content/uploads/fusion-scripts/b9025931127c2f09accb29dda406be22.min.js` | `4e861d2e819c80115a5a136ae78453cab9e68d785d71c501e70a30936e50b24a` |
| L | `fusion_avada_frontend_combined` | `T/includes/avada-app/fusion-frontend-combined.min.js` | `f1372b728e8e1b7a1be23e395db7f36dd7eae80b1530923005b320cb7acfb8e8` |
| I | `fusion_avada_ptb_sliders` | `T/includes/avada-app/ptb-and-slider.js` | `9f7cfab038fc760d050e125a147475c585df6b6e58f12a7470a8604b2112d4bd` |
| B | `fusion_builder` | `B/js/fusion-builder.js` | `66d3aa45dd4500c61ec05404be0939e3d5a74ad7ca7a8ed7bf96ef8b4e1154f3` |
| L | `fusion_builder_frontend_combined` | `B/front-end/fusion-frontend-combined.min.js` | `0e69cdcfed1c901d4d7cbf45d17ec3e39a193c621aa0f61e1bd80134b9c04c14` |
| L | `fusion_library_frontend_combined` | `T/includes/lib/inc/fusion-app/fusion-frontend-combined.min.js` | `0f5f322e3f9b8097ac314c356a95ea14ecb950e89b7b813ecc279232a8977f67` |
| BL | `heartbeat` | `wp-includes/js/heartbeat.min.js` | `a5f83cd1d67cfb064597a5420fe2964401bcf3f7eaef0d6aa57fb4f3e1eea910` |
| BILP | `jquery-core` | `wp-includes/js/jquery/jquery.min.js` | `cb6f2d32c49d1c2b25e9ffc9aaafa3f83075346c01bcd4ae6eb187392a4292cf` |
| L | `medium-editor` | `T/includes/lib/inc/fusion-app/assets/js/medium-editor.min.js` | `9a8d6084bc433290d4aa27a4959f295e918b493b099c9f7882f797267649925d` |
| B | `post` | `wp-admin/js/post.min.js` | `9f0c5d798db3aef0de34a72d39f79c5290128bb3f179dd51b1f060f91b8279ac` |
| BIL | `underscore` | `wp-includes/js/underscore.min.js` | `61ccb2ff314af4b300014f1715b9e9b29f6aede9f25151e00722d5a4455c0ff2` |
| BL | `wp-tinymce` | `wp-includes/js/tinymce/plugins/compat3x/plugin.min.js` | `d8cd42778a4a221b675737a295cb352cfe7cc874f6113e84dad416485ecc246e` |
| BL | `wp-tinymce-root` | `wp-includes/js/tinymce/tinymce.min.js` | `4a74739272c2951dc668dc3da0de287df3061623db5d04cfeead3214b3cfc206` |
| BP | `admin-bar` | `wp-includes/js/admin-bar.min.js` | `6be3c1147b0af8bae5ef536661d17aeb6a838bf63579e3fdf48a0de74675244f` |
| B | `admin-comments` | `wp-admin/js/edit-comments.min.js` | `5d85bb1cfb37d0ea36676141e4c2a2b6f4d0f5124199ae16dea1fe1987c35f02` |
| B | `avada-admin-notices` | `T/assets/admin/js/avada-admin-notices.js` | `df3f2f4991aa82dd184d7b4f5620c1d35bd4372ab43c1d51e2b6b9a278c6cf84` |
| I | `avada-crossfade-images` | `T/assets/min/js/general/avada-crossfade-images.js` | `72d10df3ea427772ae20c5bec2f7a14878307d43d4d28a266dfe54acf1a25e22` |
| I | `avada-drop-down` | `T/assets/min/js/general/avada-drop-down.js` | `00f58f104e9ffa5e4f66f207c995a44be21c5aad4d015c357e71ffe1e68b2cae` |
| I | `avada-elastic-slider` | `T/assets/min/js/general/avada-elastic-slider.js` | `b62bdba9768e5c61c1a3c365af9028a304e0fc86a41f772c2425991c7da476d4` |
| I | `avada-fade` | `T/assets/min/js/general/avada-fade.js` | `041de198998dadd1f92b4258f1a7f26d5066fc67e1648d085b892eafb2998e3d` |
| I | `avada-faqs` | `C/js/min/avada-faqs.js` | `9c5b1b94dbb9f9dc98673b302e7b6f6c540ab321abdc067e79af84c3e274f0cd` |
| I | `avada-fusion-slider` | `C/js/min/avada-fusion-slider.js` | `b03ac8bdfb5edee6614315d99fb4d4d6aee957219128a61fdf2e82b4e1e72940` |
| I | `avada-general-footer` | `T/assets/min/js/general/avada-general-footer.js` | `23f6d8ade88324614ddd91e64b5849b2cafa1e11cb2adfa2399e906268cf0115` |
| I | `avada-header` | `T/assets/min/js/general/avada-header.js` | `aa7b6c2a42894276f3787889770af016cecc12eb8d600810ed064098f6077fee` |
| I | `avada-live-search` | `T/assets/min/js/general/avada-live-search.js` | `c8fdbe4e81cb8037c978eb4bda4f75e48a80c4ea8d4f0736d1937ea0b5680f2b` |
| I | `avada-menu` | `T/assets/min/js/general/avada-menu.js` | `2411e4b2ddb1ea4c13c3fb56cd0b7056088cebc5e37078c3478227279019ecb5` |
| I | `avada-parallax-footer` | `T/assets/min/js/general/avada-parallax-footer.js` | `ecc5347057c10d27ddc72b0027ffaf2c460a4b3c786210fa7319c5e96d84361b` |
| I | `avada-portfolio` | `C/js/min/avada-portfolio.js` | `b36fe744be8e3498526fb4dbc632489a5ffcb5c20b2c18569b0030b5493a9f1b` |
| I | `avada-quantity` | `T/assets/min/js/general/avada-quantity.js` | `c50507bb5e448b03bac03884ea7cf65ffacf9eb2a3d5709b941979ace0c2e109` |
| I | `avada-scrollspy` | `T/assets/min/js/general/avada-scrollspy.js` | `76a40c3931580642843a50ec8b233204c1eace3c5b4f15de08c8eb54975ff201` |
| I | `avada-select` | `T/assets/min/js/general/avada-select.js` | `0a92bd8c13865d2a46ba02200007304c2c4de3575beffb9737d6f0a8c1c0bacc` |
| I | `avada-sliding-bar` | `T/assets/min/js/general/avada-sliding-bar.js` | `b1ff72c9f43ed7dc53dc7bcbcdf209e538f9cffc94cdbd2bbcab6b28f56cc418` |
| I | `avada-to-top` | `T/assets/min/js/general/avada-to-top.js` | `86218602625447864adfed39796c294045f410b8886abd1b343773ce13c4205f` |
| B | `avada_upload` | `T/assets/admin/js/upload.js` | `baceb8ef27e836efd431c7279bd413e0549fee420124d51d490837da35a92475` |
| BL | `avadaredux-nouislider-js` | `T/includes/lib/inc/fusion-app/assets/js/nouislider/nouislider.min.js` | `b9a0f1ea4c1e25d0892b0ef3a06db136c5749fd2ff9ed47ce7a3ce3adf98c230` |
| I | `awb-animate` | `T/includes/lib/assets/min/js/general/awb-animate.js` | `0eb38016292c5306c457a6636ab3ddfbd976ce49842857d5a68204efdd121a85` |
| I | `awb-audio` | `B/assets/js/min/general/awb-audio.js` | `52d7192b7af71097dab418d8d4675355c45ae40e4a037a134ef7f71ec99e95bb` |
| I | `awb-background-particles` | `B/assets/js/min/general/awb-background-particles.js` | `fc90a80eeae3e85c0c8ee9c7de7e453f7484532d6aeb33d627ca14505c8d6388` |
| I | `awb-background-slider` | `B/assets/js/min/general/awb-background-slider.js` | `ecba697f0a9d20b5c537f5206c8611aa1c2a145e8927464872e0408ed0a0669a` |
| I | `awb-background-spotlight` | `B/assets/js/min/general/awb-background-spotlight.js` | `239ac658d5914f42e4f3f68ccb507f83532e065cc2a9a604abcd874d79c358db` |
| I | `awb-carousel` | `T/includes/lib/assets/min/js/general/awb-carousel.js` | `ce4df796b785ed4e1729d379263ead8db34a95bd6194daffe5c49fc216cbae0d` |
| I | `awb-collapse` | `B/assets/js/min/general/awb-collapse.js` | `b8815ee8241f8b116126b6c8bc47fd2503368a4214e0c401cd736f9d9fa16777` |
| BIL | `awb-color-picker` | `T/includes/lib/inc/fusion-app/assets/js/awb-color-picker.js` | `4eb065dd91a643caf943c29d91e5b69a01d0ae2a06dc0a9a92d50b97c34d205a` |
| BL | `awb-flatpickr` | `T/includes/lib/assets/min/js/library/flatpickr.js` | `18665c3f0ef95688fba9518c4c0aee96e503658d221547e57c801549b5626370` |
| I | `awb-form-rich-text` | `B/assets/js/min/general/awb-form-rich-text.js` | `c0e66e28165cb8808faf5b75fee84d73a089d3ce5bf729cb46134a4e709acdd5` |
| I | `awb-keyboard-focus` | `T/includes/lib/assets/min/js/general/awb-keyboard-focus.js` | `e74ace30957ecf16016a90eb23b369e8c07c2fe203bf0bd0c110cd1ddfb72a26` |
| I | `awb-lightbox` | `T/includes/lib/assets/min/js/general/awb-lightbox.js` | `59f9134109a035534616f961b3480c2ccfaccb812117703f9472415432baf2d4` |
| I | `awb-mega-menu` | `B/assets/js/min/general/awb-mega-menu.js` | `24de4f7ef5e84c42c26995bb992f01e0a9b5a3881e45e7be14483ddcc6a22d3b` |
| I | `awb-modal` | `T/includes/lib/assets/min/js/library/awb-modal.js` | `bcfac0fe6773469b6f8e7a01d6b2bf48c203f199110a4520672096d66e5fc774` |
| I | `awb-nav-list` | `B/assets/js/min/general/awb-nav-list.js` | `cc203f690c9b8a07af30d813206595bd292a4eba717d167e2e1a0867ed618af2` |
| BIL | `awb-palette` | `T/includes/lib/inc/fusion-app/assets/js/awbPalette.js` | `1bbb4348923d9a3a20f8cde6eef35b4ae8bf1838d9af334837e225dfd7502983` |
| I | `awb-panel-collapse` | `T/includes/lib/assets/min/js/library/awb-panel-collapse.js` | `ab1bc9aa7ff3fa434112d8cf5384d2167e59cdbeab5e5cfeeaa4dcdc0fb9141f` |
| I | `awb-popover` | `T/includes/lib/assets/min/js/library/awb-popover.js` | `9491f4d83b812a2340669475338f2dde78cfcf89112c432ec5d50c3233e3e64d` |
| I | `awb-recent-activity-tabs` | `B/assets/js/min/general/awb-recent-activity-tabs.js` | `235e78de37d45907d831c7f456f885db39de3faac5761e60f5e169a902e850ef` |
| I | `awb-scrollspy` | `T/assets/min/js/library/awb-scrollspy.js` | `b72a75590ed8e59583712dc953af40dd0d926ef820e788d880bc5263e5d8973b` |
| BL | `awb-select` | `T/includes/lib/inc/fusion-app/assets/js/awb-select.js` | `add7f2bcc1eac492ea504d9a3d4af9a691ddfc09f8f6f34f4ab59226f1f079f7` |
| I | `awb-tab` | `T/includes/lib/assets/min/js/library/awb-tab.js` | `b5de4de1285eef3b0e5c4bb13da9bcf211afe5bce64486981a1d85774d2832ba` |
| I | `awb-tabs-widget` | `T/includes/lib/assets/min/js/general/awb-tabs-widget.js` | `6afaae08a9346fc9ca891d0d80f8483905c1421bca9f918506150566d3912e9a` |
| I | `awb-tooltip` | `T/includes/lib/assets/min/js/library/awb-tooltip.js` | `be16a6524595a789e8c6b6689bd3fc4ce32073ba3d022334dec6530b5c1c7e33` |
| I | `awb-transition` | `T/includes/lib/assets/min/js/library/awb-transition.js` | `7a02fe0641bb59e958bedc894b97d74c6f30b47b01aba0d53b2ac3862e9b9e96` |
| BL | `awb-typography` | `T/includes/lib/inc/fusion-app/assets/js/awb-typography.js` | `a4556496eb71935a54b86c3cc1d13e2459e9c4846d637b895f12cc4dba553343` |
| BL | `awb-typography-select` | `T/includes/lib/inc/fusion-app/assets/js/awb-typography-select.js` | `e99797c52380b65c9fef2e5da537c2e62f5b72f660a8c402a505ffb9cbe39151` |
| BL | `awb-typography-sets` | `T/includes/lib/inc/fusion-app/assets/js/awb-typography-sets.js` | `9d1e593f09c26883e6798f515c0201235efdd14df3a66dff99086e77f6e90cde` |
| I | `awb-vertical-menu-widget` | `T/includes/lib/assets/min/js/general/awb-vertical-menu-widget.js` | `93a897eedca2d924b738067a03528933e4eb07d4c2f78d65276b6576b7f4d370` |
| BIL | `clipboard` | `wp-includes/js/clipboard.min.js` | `700c8bd73d93522ca53cdc35e2a71e96caf7c344bc7a8391f3af90c10b917033` |
| BIL | `code-editor` | `wp-admin/js/code-editor.min.js` | `50188ee89f0af9d906849a9f697fb32a337b384f8e9a1b4a7d2ac286c65675c3` |
| BL | `common` | `wp-admin/js/common.min.js` | `b0babdddaebb5e055acd08f48b11c0434759de95dc228b171f9e4235f92f0411` |
| BL | `csslint` | `wp-includes/js/codemirror/csslint.js` | `b4384e34ca9091f8da24f9f40071567d8ed7b213a230f6d7313e0e1d4ade2c2b` |
| I | `cssua` | `T/includes/lib/assets/min/js/library/cssua.js` | `daf181ab9ead5372eefb6fe5d87704d7abdbfa6c09e4c79a2a2f688c6fac5ada` |
| BL | `custom-html-widgets` | `wp-admin/js/widgets/custom-html-widgets.min.js` | `4abbbe9a6c0dc2395190bc873031cef8a0a5d90cb60f9972292229de0ea44f15` |
| L | `diff-dom` | `B/front-end/diffDOM.js` | `699492f309464fcfa44ef2e0c873ea896ef0a993bb085e322b0574f59fba9e88` |
| B | `dynamic` | `B/js/fusion-plugin.js` | `731f6b809a76a9cb5c0df208dcf86121ceb024de672bdc424bddb5cd0bf2396e` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/charmap/plugin.min.js` | `f7f129649dd03e78c621e54ce7cb2642acc80f52e8114b5dc3e3bb42b35e02b0` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/colorpicker/plugin.min.js` | `44b45ab8b7d470cb166bd4a3fde9994dbb7305d9274b4b470c91f98e4b14c9d1` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/fullscreen/plugin.min.js` | `22fdf660a5955b036bd037db797408d4c3461f4ac7c097a3b057240e9bfb4ba0` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/hr/plugin.min.js` | `043194ef7f5efece27728e81e821df49586aaac13e006346236b4d5fa627d109` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/lists/plugin.min.js` | `b916e1ec06e7e50dea51b744991c5bd142a7e28fdeac451678bd6a8b56d2672f` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/media/plugin.min.js` | `dfcd9e6e1a24dfe869481a6dff0c1919439c9aa44d7487bdc823b36389ce57a6` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/paste/plugin.min.js` | `26d131b5a88e878ed52573b651cf8c4c78ff40952920952b4eff3cd8e8d22265` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/tabfocus/plugin.min.js` | `19be5837567054ccc84016a2e1903bf5d4b7ab6c81e426be2272f2d67408e3fb` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/textcolor/plugin.min.js` | `22462f794e6941a18a19c6e92f1192a2a4768524c2755c3fec4478ac51afdd1c` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wordpress/plugin.min.js` | `018969ea13bb63c2137ccc9321d8a6443f559739af4f4c0608b4c3c3cc13a2d2` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wpautoresize/plugin.min.js` | `5a8d2a3ff3996469d0bb9ec5e04d795eb78e7817de1da773056128cf3ee804f0` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wpdialogs/plugin.min.js` | `064c64133a716984815e5502e52548bd67b031494324c1fae92303f7b6dfd709` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wpeditimage/plugin.min.js` | `93be8e22fbe9f74eae800bc2837d79c2b108e604922782dc31dd50234b408571` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wpemoji/plugin.min.js` | `e367c9292ae0c9fae81104c9d55416776c6dcb469eb8beb599c4f3d72cc7771f` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wpgallery/plugin.min.js` | `469195aa6ac77e4259b030adb5f8b82a872bb3991a633ce748de35090c3dccc4` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wplink/plugin.min.js` | `8d9cc235972820365475cb382b1c6837f506ac27bbcc76565fdd510b9115d75d` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wptextpattern/plugin.min.js` | `c162fce538ed2e99cf59fc46253ebe24229195af8a6a8c06b2878ac9908db06a` |
| B | `dynamic` | `wp-includes/js/tinymce/plugins/wpview/plugin.min.js` | `4582471b1fc16f466344b68eab004f571920a1c7e054f3051845730ef9ecbc4c` |
| B | `dynamic` | `wp-includes/js/tinymce/themes/modern/theme.min.js` | `cde16bbc126b91b95d00f6c87b736609fbc343f515bbee32d951b018e023c4e7` |
| BL | `editor` | `wp-admin/js/editor.min.js` | `076a91f006385890118a0a6347702f783a75f2a0759f38212996cf852e37be79` |
| B | `editor-expand` | `wp-admin/js/editor-expand.min.js` | `bde4fc357e5d6ec3e588a6b5a3320e187e13f5d2c00e2c406a4a85cf06c46091` |
| BL | `fontawesome-search-script` | `T/includes/lib/assets/fonts/fontawesome/js/icons-search-free.js` | `9bab0ac54c124a6ac38553769a7fc4a25c2637be783ffad943d72555b44e67b5` |
| L | `fuse` | `T/includes/lib/inc/fusion-app/assets/js/fuse.min.js` | `7d00aaffc5e14b7a74358f2f72baecd364317fc1fad43acf75fb049e32a844c4` |
| BL | `fuse-script` | `T/includes/lib/assets/min/js/library/fuse.js` | `56e038216bd7a2b0b2a9db7017154a29fa45965fb3e6ff60c53420d6c5be788a` |
| I | `fusion` | `T/includes/lib/assets/min/js/general/fusion.js` | `13f8c481869c63b38954a1c91545e33166bad409cd4d903468ef28dc86dfd489` |
| B | `fusion-admin-notices` | `T/includes/lib/assets/min/js/general/awb-studio-preview-admin.js` | `3b95c874047c740417d9fa39444c5e3938644304301c63a4c101ef69718fb6c4` |
| I | `fusion-alert` | `T/includes/lib/assets/min/js/general/fusion-alert.js` | `eb6481e44617b3e40d345b2df5e20965503b4ab87c9346a43894f93a601ccde7` |
| I | `fusion-animations` | `B/assets/js/min/general/fusion-animations.js` | `e7ef8ae2e7abfb3fe70a94b35f06db762aada5a5a51e7df4528b57095b34bb01` |
| I | `fusion-blog` | `T/includes/lib/assets/min/js/general/fusion-blog.js` | `f2c10d978dfb67bd9107a353b694e083a99ab8004256e6466ca74dfddf2c688d` |
| I | `fusion-button` | `T/includes/lib/assets/min/js/general/fusion-button.js` | `0ea469162d3f722f9770f897839af65f58188faadc78a35e572e3ab5f98d383e` |
| I | `fusion-chart` | `B/assets/js/min/general/fusion-chart.js` | `7fee22f808aae6055f9ffaad90ede6b5c42256e4a26184ba86177acb68ec0441` |
| I | `fusion-chartjs` | `B/assets/js/min/library/Chart.js` | `69a58d24f395704e2368c3bd096a8f6b7b24940646b07679abfffef4309055fd` |
| I | `fusion-circles-info` | `B/assets/js/min/general/fusion-circles-info.js` | `0725403a0ee7d4e1ca522766bad26f2470acca0e8eb72a627759160488243273` |
| I | `fusion-column` | `B/assets/js/min/general/fusion-column.js` | `9063b0d3ec1bf42b8d62f778904b3d85f88dd66af4626f589014c51f4912462e` |
| I | `fusion-column-bg-image` | `B/assets/js/min/general/fusion-column-bg-image.js` | `b435e1d1a99c73c64b21346328178ed15e2a983854daf8441ef1efd35e8c60d1` |
| I | `fusion-container` | `B/assets/js/min/general/fusion-container.js` | `f0c7123104e8e7247acbfd7a70a20bbca62f67cd2542ad88f63536188a4216d2` |
| I | `fusion-content-boxes` | `B/assets/js/min/general/fusion-content-boxes.js` | `122f2cbb4e20bbd2c3f652a13ccbe069bb5f4e82c64a28826390916670a6f420` |
| I | `fusion-count-down` | `B/assets/js/min/general/fusion-countdown.js` | `8afdfca2d409805f9a7fb6c0a31dc8e271ffb755b5cc4ec077a3b28290a4ce34` |
| I | `fusion-counters-box` | `B/assets/js/min/general/fusion-counters-box.js` | `090b5811c7b932313b1cd9e6115651970e08dc010f66f9c7aa28ea27a69b3a69` |
| I | `fusion-counters-circle` | `B/assets/js/min/general/fusion-counters-circle.js` | `378b6839191a077fda4674ecce422fde35ab00e02097ecfcdc25a5d49a518cd3` |
| I | `fusion-date-picker` | `T/includes/lib/assets/min/js/library/flatpickr.js` | `18665c3f0ef95688fba9518c4c0aee96e503658d221547e57c801549b5626370` |
| I | `fusion-equal-heights` | `T/includes/lib/assets/min/js/general/fusion-equal-heights.js` | `d3d1fc3b726f87e9440670838b6d33dc22ee1c854274724b27de90be75d1069c` |
| I | `fusion-flexslider` | `T/includes/lib/assets/min/js/general/fusion-flexslider.js` | `66d694013e81e290fff7365743274363c13cebf2cd0342a310f7278455c33f0b` |
| I | `fusion-flickr` | `B/assets/js/min/general/fusion-flickr.js` | `6e01e823865bbc4d2ee011a6270d0894ae10d5e86909557bd7d0f68673e6ce17` |
| I | `fusion-flip-boxes` | `B/assets/js/min/general/fusion-flip-boxes.js` | `e607ed678ed4bdfb6944ef2fdc5761960a0d189fd0848d181e58753d7c075e2a` |
| I | `fusion-form-js` | `B/assets/js/min/general/fusion-form.js` | `3b766165eb5fb293e35d7e1a31c4b8189b15b4c381b86ae4e9d9820feb644454` |
| I | `fusion-form-logics` | `B/assets/js/min/general/fusion-form-logics.js` | `ef448b50fed02c22c25552078798166bfca4934ebc655fafef894b8d1ffb0298` |
| I | `fusion-gallery` | `B/assets/js/min/general/fusion-gallery.js` | `e64a83eb0201ca138660ea5259438306bf68c604b91b13a3a3a9412e7cdab5f1` |
| I | `fusion-general-global` | `T/includes/lib/assets/min/js/general/fusion-general-global.js` | `80a6a8f6f640179bf8464fd074c7dc545086143173f0782c74844e561f80d8c7` |
| I | `fusion-google-map` | `T/includes/lib/assets/min/js/general/fusion-google-map.js` | `c1a86e550a4f5545c6fcba1048a700b37df8816eaf8ed8221162d73ad4864739` |
| I | `fusion-image` | `B/assets/js/min/general/fusion-image.js` | `4096087717559038a4286eb30e3a5469180271a05a0be945ae916e1f0ff00616` |
| I | `fusion-image-before-after` | `B/assets/js/min/general/fusion-image-before-after.js` | `036aaaa973d24352a342ee1090e1f850bb9e5eebddaed3879169e4d039b10bbf` |
| I | `fusion-image-hotspots-js` | `B/assets/js/min/general/fusion-image-hotspots.js` | `ccbf845e61fac3d85eee8a8d8b42e6512b3b012200f8d2e8ddc0c6bbe4b985ba` |
| I | `fusion-instagram` | `B/assets/js/min/general/fusion-instagram.js` | `68e719613ea8642cfda3fe84877032f5457bf37d86041dac57a6d6fbb542714f` |
| I | `fusion-js-fusion_post_cards` | `B/assets/js/min/general/fusion-post-cards.js` | `41656ed58165984903ad0fb7cb3c6f565638bd9b067a799721b8c9489681117d` |
| I | `fusion-leaflet` | `B/assets/js/min/library/leaflet.js` | `cab52beb05d33b24008f635c0bb9e9251c035dfd61637d9932815d8b642ef847` |
| I | `fusion-lightbox` | `T/includes/lib/assets/min/js/general/awb-lightbox-compat.js` | `78715f3b61ab9d22995103c1e0dfd83205fbe61a1ed9edd940566e2486eeda08` |
| I | `fusion-lottie` | `B/assets/js/min/general/fusion-lottie.js` | `a3d968835409c7a2a11a80c8cbb64cc2f891e7c581e5eedd52192caf56668cd9` |
| I | `fusion-magnify` | `B/assets/js/min/library/jquery.zoom.js` | `13aae807d8f6ab076fad3896529cb991e70b4275774167a75d106d674e919f97` |
| I | `fusion-menu` | `B/assets/js/min/general/fusion-menu.js` | `cd7c89936866e28d855223c0f5cfeaae941f67d53478c90a0ef1ff3c08c72fd2` |
| I | `fusion-modal` | `B/assets/js/min/general/fusion-modal.js` | `0e19faf0a539d09a276473d2e2b1604a7343e56557f1c1b06b3c6f227ac4db9c` |
| I | `fusion-news-ticker` | `B/assets/js/min/general/fusion-news-ticker.js` | `e94da063619f93b0a8a206718614dd61e5f3ff7a40e6225e8f6658989c706d05` |
| I | `fusion-non-responsive` | `T/includes/lib/assets/min/js/general/fusion-non-responsive.js` | `8c63040fc5cc25538aed3bb201882be3aee61fb5b10b072edb48c24b279b6691` |
| I | `fusion-open-street-map` | `B/assets/js/min/general/fusion-open-street-map.js` | `3e3f991d5620654e8d2bb9c2205bea22f2773c4967c912ea363e822ed613f529` |
| I | `fusion-parallax` | `T/includes/lib/assets/min/js/library/fusion-parallax.js` | `ca7d4771ec00140a7eeab39dcf5b0a4cb5e7e31bd520b579f7e1d601f664feca` |
| B | `fusion-patcher-checker` | `T/includes/lib/assets/min/js/general/fusion-patcher-admin-menu-notices.js` | `3a18aa3289d05a5cf55764e5cbf0ec68a3f5962e60ef91fff57828cc6a9925d4` |
| I | `fusion-popover` | `T/includes/lib/assets/min/js/general/fusion-popover.js` | `b01f9bf551327b76e2bf940dc7dd2b35f8caa6b6aae082efa825cc82c7fc75c8` |
| I | `fusion-privacy` | `C/js/min/fusion-privacy.js` | `44c26510d297a778ae7083e438f6a212a439f514df0a6b030911711390cd6a0c` |
| I | `fusion-progress` | `B/assets/js/min/general/fusion-progress.js` | `6ba93bd8bcc00e40de9a08f170f8abc5d9d090a7f351a6f3c4033564346357b2` |
| I | `fusion-recent-posts` | `B/assets/js/min/general/fusion-recent-posts.js` | `74215b6302c1043c1698e18503cf1bf0af1e826547cefa94c0fa1d0521d04741` |
| I | `fusion-responsive-typography` | `T/includes/lib/assets/min/js/general/fusion-responsive-typography.js` | `7b8a4eb9611c5296520d38ecbbf4574961480bac6fac33bc89d0c7674188bd9a` |
| I | `fusion-scroll-progress` | `B/assets/js/min/general/fusion-scroll-progress.js` | `84888e1dc3a472ab7df97eec573a0956f2efb7ff65673010b4d2afeab1c00dc6` |
| I | `fusion-scroll-to-anchor` | `T/includes/lib/assets/min/js/general/fusion-scroll-to-anchor.js` | `9c73c5ebf83ea5adeb295d6fe02e01af1cb8488cb455d1f7f01412f70d985a39` |
| I | `fusion-sharing-box` | `T/includes/lib/assets/min/js/general/fusion-sharing-box.js` | `a792f7db45f1010788acfba96efb85b9ac7acb6b33c44dcf792f84849e271c0b` |
| I | `fusion-stripe-button` | `B/assets/js/min/general/fusion-stripe-button.js` | `63662988ed6690126cc93de7587280715c5f708dbcaea3ac2fc615fc14683df4` |
| I | `fusion-syntax-highlighter` | `B/assets/js/min/general/fusion-syntax-highlighter.js` | `2b160b4cebed4d40b670aa170c813eb53e83c3569fb2f4c57c5fbe5289ead86b` |
| I | `fusion-table-of-contents-js` | `B/assets/js/min/general/fusion-table-of-contents.js` | `6bef4d4d4f6d1bbec2b539c2a1ba9e459aafd81aea9f922f5c196028ee989924` |
| I | `fusion-tabs` | `B/assets/js/min/general/fusion-tabs.js` | `b30ac6afad07b9f12e357732b609f116c9e6b489b0e28d4022187de78417db9a` |
| I | `fusion-title` | `B/assets/js/min/general/fusion-title.js` | `70a986931b541eb9a83f492088144434226e933ba437486a489dbe84d441f863` |
| I | `fusion-toggles` | `B/assets/js/min/general/fusion-toggles.js` | `36032a4c8657f92a67e04b6625c6714563b9351164a65a8a04579c5575e1d940` |
| I | `fusion-tooltip` | `T/includes/lib/assets/min/js/general/fusion-tooltip.js` | `4ea735c25bb36d6130e169c43dd545f9ab091b791672b1538046ebedef3308f6` |
| I | `fusion-video` | `B/assets/js/min/general/fusion-video.js` | `45f204715c81186cb753e332c32fd4514b0de23e210957a5fdebaff4aafdd7c9` |
| I | `fusion-video-bg` | `T/includes/lib/assets/min/js/library/fusion-video-bg.js` | `53e29ca5f3be127b12f467d450b2e284648c1f983ea2ce98b6b91db8592be410` |
| I | `fusion-video-general` | `T/includes/lib/assets/min/js/library/fusion-video-general.js` | `ea2dd31704608166bfd31e6c1b54027061ea568cd9aa1163656843a5907ac45d` |
| I | `fusion-youtube` | `T/includes/lib/assets/min/js/library/fusion-youtube.js` | `07586a4a2a4866f986737042f5dc3af01ea7e5520c0c6b55ce4e4d4d667d51b3` |
| L | `fusion_builder_faq_element` | `C/shortcodes/previews/front-end/elements/view-faq.js` | `5727c05d85fe164943f3e34671236da2c902ffb79476c8e7764eb8fbab83818d` |
| L | `fusion_builder_fusionslider_element` | `C/shortcodes/previews/front-end/elements/view-fusionslider.js` | `ac4cfc3a91600f13d36652bb775318ca7f2fd5f4e9e5b9c4f3a473625a4827df` |
| L | `fusion_builder_portfolio_element` | `C/shortcodes/previews/front-end/elements/view-portfolio.js` | `b3bc1c69721b5f8c91f8cc832e15a999369a06bfd09525d8ceddebb5f94e59ce` |
| L | `fusion_builder_privacy_element` | `C/shortcodes/previews/front-end/elements/view-privacy.js` | `9ef45e7733edf01fa1da1d674507d859912a89916a23ec1dbb7112150534c8cd` |
| L | `fusion_builder_project_details_element` | `C/shortcodes/previews/front-end/elements/view-project-details.js` | `7679ef5c3fc7d7f3195a2b2ac497bdfa2c543e10b67880308b69ba81126daa40` |
| B | `fusion_chart` | `B/shortcodes/js/fusion-chart.js` | `4ddc8188951185177df4cb70a2f8d82fff4e7141a394c378e4570f631b8e3cca` |
| L | `fusion_chart_custom_settings_view` | `B/inc/templates/custom/front-end/js/fusion-chart-settings.js` | `813bab72fec4f4e5357adb7a2b999eb780c33d38709c5f733b976de914b6e30b` |
| B | `fusion_chart_custom_settings_view` | `B/inc/templates/custom/js/fusion-chart-settings.js` | `4e079f1fbfd2f2eda039510d7a265bc31e9815cc186cc26c0886fd21468898d1` |
| L | `fusion_chart_dataset_custom_settings_view` | `B/inc/templates/custom/front-end/js/fusion-chart-table-settings.js` | `c348f72f340ec884087032251c3a3956fa6b2a87a775a65ecc8f6ecad3d3367c` |
| L | `fusion_hubspot_api` | `B/assets/admin/js/fusion-hubspot-oauth.js` | `55a02a315dfa6f26a61501457bf2a403dec69682b4692e2353aac54ea8fe5253` |
| L | `fusion_mailchimp_oauth` | `B/assets/admin/js/fusion-mailchimp-oauth.js` | `5d53cd5712c108bcbc96829b339086f7491bf4a466047d085a6f9a14a8662863` |
| L | `fusion_pricing_column_custom_settings_view` | `B/inc/templates/custom/front-end/js/fusion-pricing-column-settings.js` | `275876847bbb3e5612418cdbac65e0b837534f4a5e718138889dcac14a137f09` |
| B | `fusion_pricing_table` | `B/shortcodes/js/fusion-pricing-table.js` | `8fb683890626b1bc3e1386ae20606dd284c10d64dad7d4bd85857548bcf7f5fe` |
| B | `fusion_pricing_table_custom_settings_view` | `B/inc/templates/custom/js/fusion-pricing-table-settings.js` | `9610261257936f21c3f918f021dad2cc6df68545e68d360f8dfa9040530bced4` |
| B | `fusion_widget` | `B/shortcodes/js/fusion-widget.js` | `7f9a73641d0fd9e61bbfbf73c0b2e11743a19fe0a4d456ba3f921d0873f5715e` |
| L | `fusion_widget_custom_settings_view` | `B/inc/templates/custom/front-end/js/fusion-widget-settings.js` | `496c1b228110c4ad1e12b230aa095ec0c4f6d0275082e258faa53be7eb0259ad` |
| B | `fusion_widget_custom_settings_view` | `B/inc/templates/custom/js/fusion-widget-settings.js` | `c2ec855d72d50c92e7fc8d6a07daad668fe1bea90230a2278e8dfb66fa674461` |
| I | `google-maps-infobox` | `T/includes/lib/assets/min/js/library/infobox_packed.js` | `2ef1b9ffc3e6308fa59d273360a9f2d9019755dec54637cbdbb31a0acd2a546a` |
| I | `gsap` | `B/assets/js/min/library/gsap.js` | `97c1ae0b27060a6ecb4d26ceb2fc3368f18716e7740d07d6247a2c5d37ffa669` |
| I | `gsap-scroll-trigger` | `B/assets/js/min/library/ScrollTrigger.js` | `f3a501caf4cd46815559c370d3445741f978baa9ff4728d1a23aa6a275ced290` |
| BL | `hoverIntent` | `wp-includes/js/hoverIntent.min.js` | `ed5b5df9ceacfe76857ac51964972b0b417a215b2f50e837fd6b64bad7339c40` |
| BP | `hoverintent-js` | `wp-includes/js/hoverintent-js.min.js` | `443feed322344a434640a69836e166337b3ca74b23b3e5f2709743d6511cf015` |
| BL | `htmlhint` | `wp-includes/js/codemirror/htmlhint.js` | `c98df425ddf7845e3e91bdf73bf9a03b3a479b22e13267746ee6342e4abe6b09` |
| B | `icon-picker` | `T/assets/admin/js/icon-picker.js` | `26b4662e2a893f82613d14f3b8f8fe335b9de01814c2eea4517862c985881809` |
| B | `image-edit` | `wp-admin/js/image-edit.min.js` | `4749c1f630ada12e91a3b7f2240fc101963d355484f8f22e774ae6a04e9f6c8e` |
| IL | `images-loaded` | `T/includes/lib/assets/min/js/library/imagesLoaded.js` | `f4886099ec25916c2e0b02f703550ff4a52087784ee3cb00842972dd06a4b183` |
| B | `imagesloaded` | `wp-includes/js/imagesloaded.min.js` | `b65b3de1bc923b9355248a0d941a0eaee15dfb9a6b8eadb51323a8df6189dcd1` |
| B | `imgareaselect` | `wp-includes/js/imgareaselect/jquery.imgareaselect.min.js` | `4e3ac656300b0a7e435b05a6b017bb8d030445db230030a904bfbbbd8a0bfaff` |
| BIL | `iris` | `wp-admin/js/iris.min.js` | `ab52d53b8df3da6c127e38e08336523b1c5a7917cd850a2254ef58c3553dcf0d` |
| IL | `isotope` | `T/includes/lib/assets/min/js/library/isotope.js` | `c902fb0315f4f4f16a9fb635e9991be4ff296944990f1409907658504cabc969` |
| BIL | `jquery-color` | `wp-includes/js/jquery/jquery.color.min.js` | `29f9f1c0e5771615cdec0ff6f130adaac968e5f452db77313b95dcc553b9c1ef` |
| I | `jquery-count-down` | `B/assets/js/min/library/jquery.countdown.js` | `d9ccaed2a77abbdf56c4743c36bb0224cd1fbb6ff6ea65ebe31075ff986ad6ec` |
| I | `jquery-count-to` | `B/assets/js/min/library/jquery.countTo.js` | `cf2dae24d93b89d66c28b7f8f9baa0078c4a1fd0058df16c1d01885b54c03234` |
| I | `jquery-easing` | `T/includes/lib/assets/min/js/library/jquery.easing.js` | `3437dc2ef24d364abfc86de4928331f240518be3f564cad52cd8211ac61f8985` |
| I | `jquery-easy-pie-chart` | `B/assets/js/min/library/jquery.easyPieChart.js` | `fe32d436599cb3a48dda9aef3c8f90e236765fcd508cd2558c59bf4c17dba63e` |
| I | `jquery-elastic-slider` | `T/assets/min/js/library/jquery.elasticslider.js` | `5a145b2ec6a24367652696cc8cc3b7e0c1a979c77157b477cfe86822393b174c` |
| I | `jquery-event-move` | `B/assets/js/min/library/jquery.event.move.js` | `e2d91793962deeaccec9bddba212aac0f4324f8853f25523f84bcfeaa4191146` |
| I | `jquery-fade` | `T/includes/lib/assets/min/js/library/jquery.fade.js` | `836e98f92408ccb7250927acef9b494fbacc18678ef18888f835101557bddd37` |
| I | `jquery-fitvids` | `T/includes/lib/assets/min/js/library/jquery.fitvids.js` | `fb75861a634752914d515e2334dcab82ed875363997b0d97916b88e1992eba92` |
| I | `jquery-flexslider` | `T/includes/lib/assets/min/js/library/jquery.flexslider.js` | `2bc9e6904417a06094ad191a7f71144aac796c38c0c4109c789f58e583803965` |
| I | `jquery-fusion-maps` | `T/includes/lib/assets/min/js/library/jquery.fusion_maps.js` | `1694ddc0d32b5b7165570058bd196827d7ceca4652b87ae1d045e4b9fb9d2c23` |
| I | `jquery-infinite-scroll` | `T/includes/lib/assets/min/js/library/jquery.infinitescroll.js` | `50f2240cf503a6eaa7e14730c0a975596c1088057c02dbce3ad1b9e6e0d120dc` |
| BILP | `jquery-migrate` | `wp-includes/js/jquery/jquery-migrate.min.js` | `2d6c259781f90000bfdb4807db5345824e2b60cbd986f735283d1ce621bb42f3` |
| B | `jquery-query` | `wp-includes/js/jquery/jquery.query.js` | `d67e44159482fe8f3fff8ce93dcfa2cff2407f2fa1f3296dacf1595cc26692ac` |
| I | `jquery-request-animation-frame` | `T/includes/lib/assets/min/js/library/jquery.requestAnimationFrame.js` | `f12f6cd09c19ed20e47f475398cf24712f1398b390c31f676cf25195fa969863` |
| I | `jquery-sticky-kit` | `T/includes/lib/assets/min/js/library/jquery.sticky-kit.js` | `837e7a5bbb73df3487498d0099f2e5702c1cdfea997180f07e0201675afe62c9` |
| I | `jquery-title-textillate` | `B/assets/js/min/library/jquery.textillate.js` | `c76075fe012f3bdf00fb04048c4510135d947c46b1a98494061b91bc77411bd8` |
| BIL | `jquery-touch-punch` | `wp-includes/js/jquery/jquery.ui.touch-punch.js` | `196bed4faf0fe38b89a496b1f41319b2a8077263f85819f8ad42933e0a2e2e52` |
| BL | `jquery-ui-autocomplete` | `wp-includes/js/jquery/ui/autocomplete.min.js` | `917af6516f2c7fe9faa2f872104799744d61173f8651489e6a211d976c3e5b64` |
| BL | `jquery-ui-button` | `wp-includes/js/jquery/ui/button.min.js` | `1149c7811f62ac8ceafa2feb64a31b27b26292852489054ce6b09653dd9a4d64` |
| BL | `jquery-ui-checkboxradio` | `wp-includes/js/jquery/ui/checkboxradio.min.js` | `1eafacf40419a21bad0b2dce2681d5762a7346e4d01162c23aff19d720ed0645` |
| BL | `jquery-ui-controlgroup` | `wp-includes/js/jquery/ui/controlgroup.min.js` | `9179e8fccaba93e07ea044eb223cae78b9a950d95f0e3a415ac5b5fd301e75ab` |
| BIL | `jquery-ui-core` | `wp-includes/js/jquery/ui/core.min.js` | `b7a27a4b4abfc300eaf7d9151afeef8df2663d98586e38f59f91bbe98ef30af7` |
| BL | `jquery-ui-dialog` | `wp-includes/js/jquery/ui/dialog.min.js` | `4f75756758677610cf65478bafac4eeeb034cccb59106e00f3b79f20e9fa257e` |
| BL | `jquery-ui-draggable` | `wp-includes/js/jquery/ui/draggable.min.js` | `56295f994aa474e8d12f8eb679de17457a46c5b52b568c9461d5f1188a9c8c78` |
| L | `jquery-ui-droppable` | `wp-includes/js/jquery/ui/droppable.min.js` | `4adf958e050b7c0e044dd7a434def94c2235f58c2b36917cb2061d44e18f9fc9` |
| BL | `jquery-ui-menu` | `wp-includes/js/jquery/ui/menu.min.js` | `0d5a68953e2cdd3e29269bc1f7d709efc3a23428a0f71ba9e12a955d5bf4a80e` |
| BIL | `jquery-ui-mouse` | `wp-includes/js/jquery/ui/mouse.min.js` | `7719ed89b8e03dc6cad563107c6ce580cd366bd8f43e6dc0ce45d16c3b6ba315` |
| L | `jquery-ui-overrides` | `B/front-end/jquery-ui-overrides.js` | `275d86337b72f19de7ec9353863dd8a3ea2d2b67bc6b9f023fdbadd971ade022` |
| BL | `jquery-ui-resizable` | `wp-includes/js/jquery/ui/resizable.min.js` | `1a17c80a3fa8a454a392b303bbf83e18b3babc492438e2d971629cbeec1a2758` |
| BL | `jquery-ui-slider` | `wp-includes/js/jquery/ui/slider.min.js` | `b250c7e6edacf2090b7ca2202fe4504254312671112fcb5fcce9eff32bbe41c1` |
| BIL | `jquery-ui-sortable` | `wp-includes/js/jquery/ui/sortable.min.js` | `44b4f801e5ce3dfdf4f7c0a9aa51d22c4c1ec8d230c6d32f7c005debda6a6d12` |
| BL | `jquery-ui-tabs` | `wp-includes/js/jquery/ui/tabs.min.js` | `1c81938b92a4055d4a2469f9f0fcaabdc0551777bdbf7e7dd2eef50340f56b10` |
| B | `jquery.biscuit` | `T/assets/admin/js/jquery.biscuit.js` | `21a04ea653df768b90060fcb3f01f7e8ee6c82ba170d7b4d8f88893a11f6b7a9` |
| BL | `jsonlint` | `wp-includes/js/codemirror/jsonlint.js` | `ed87a523bc38710c76238bb5751b78b055ee8af9096ef4a3f2a2a1801adc4af6` |
| I | `lite-vimeo` | `B/assets/js/min/library/lite-vimeo-embed.js` | `9798a19a9dc3ba30ed18fdcd1961abe782f32b0892e51c0ad5a46c7ba7d11dcb` |
| I | `lite-youtube` | `B/assets/js/min/library/lite-yt-embed.js` | `4bdc6fe5cfc69b2ec26bd6a06a2e19a49d9c032c7a8648177e4c361a1dc427fa` |
| I | `lottie-interactivity` | `B/assets/js/min/library/lottie-interactivity.js` | `0e208981b551ffe13b8830a508de311854879450f5830b7d1f76ff1943684b85` |
| I | `lottie-player` | `B/assets/js/min/library/lottie-player.js` | `d14c47ee8f3062a6657914dddf1f0940f8d00188919f6bf501f8b33f69f240af` |
| B | `mce-view` | `wp-includes/js/mce-view.min.js` | `494829bff2bfcdafccb5183f3772dda19032a35ea4b21053e73dbd25299bb637` |
| BL | `media-audio-widget` | `wp-admin/js/widgets/media-audio-widget.min.js` | `35164740a9d4598e69be8b3615951d29d33f344a2e6c7be891bffc7ec54bdb81` |
| BIL | `media-audiovideo` | `wp-includes/js/media-audiovideo.min.js` | `9f385c360ad39561d77e5a05fea98681401932418c59969dad1b3e804c65c159` |
| BIL | `media-editor` | `wp-includes/js/media-editor.min.js` | `81ccfef9f90c6f32f76e8eebc7db023ea7cef2ad3680e77a0b00cae7b8155c4b` |
| BL | `media-gallery-widget` | `wp-admin/js/widgets/media-gallery-widget.min.js` | `67688f4cb6b2c5634cc2410c80f708961af530c71941dd2387d5835e6d7fa7ec` |
| BL | `media-image-widget` | `wp-admin/js/widgets/media-image-widget.min.js` | `e4b764bdcb3b83f96e4c4762081d107df57a54d7e53d5cee596c6c4d2234dcdb` |
| BIL | `media-models` | `wp-includes/js/media-models.min.js` | `979e54bcfb48e6984c5c91e69cc618416d32d81497ae5da69cfe20609d63fd5f` |
| BL | `media-upload` | `wp-admin/js/media-upload.min.js` | `30cac3693b641b4c3ef678eacd92f8dc38ac68c498bd4f9d92e832471ada8b78` |
| BL | `media-video-widget` | `wp-admin/js/widgets/media-video-widget.min.js` | `f750d2d72e568ea9f8f5c3958b65e8332731956954383a0c25bf83ad2bf1c921` |
| BIL | `media-views` | `wp-includes/js/media-views.min.js` | `8a552f6040e7669535209bff3d895cbb1648bc41bed9ff0ff2e186bd447e3bc8` |
| BL | `media-widgets` | `wp-admin/js/widgets/media-widgets.min.js` | `9bbd5c521373f6f3747cb977c64ee6d178762426c157b9b0a69a871f2f523021` |
| BIL | `mediaelement-core` | `wp-includes/js/mediaelement/mediaelement-and-player.min.js` | `b15c3ea03d50c2430490e7416733a254feea4237bb60b54181bd3473ebe4149f` |
| BIL | `mediaelement-migrate` | `wp-includes/js/mediaelement/mediaelement-migrate.min.js` | `6d161e98e47ae150b51211443eef37040fb6269dcf85ad2048548066dca99e6f` |
| I | `modernizr` | `T/includes/lib/assets/min/js/library/modernizr.js` | `60fb34c608071bc34a0e6abbd5ad25f9185f30a0ac5d8e28f6c5912e0041b02a` |
| B | `moment` | `wp-includes/js/dist/vendor/moment.min.js` | `e64ca0ee1742abf4d738a814b7fc96dfae89cf9c90084dbef8dd78eeaf2e8758` |
| BIL | `moxiejs` | `wp-includes/js/plupload/moxie.min.js` | `418c78089b8f4d2842b22a02eceda281056200977443b014cb7c553c0c4f37c9` |
| IL | `packery` | `T/includes/lib/assets/min/js/library/packery.js` | `f1b9ba831f58f0f9370f4ad678039618551bb72d61ed489d4b951c884497ab44` |
| BIL | `plupload` | `wp-includes/js/plupload/plupload.min.js` | `b0069bc7672025c216451d39e7bfd4d74776acd2d44f48a3edb9aa8f37fa6b7f` |
| B | `postbox` | `wp-admin/js/postbox.min.js` | `792ab96e0b87db0be081e5fc1140c73f558f372c2fcff5580b93a2852e3acc6b` |
| BL | `quicktags` | `wp-includes/js/quicktags.min.js` | `7fc1c384eed2bd0e96a526374f0e116e724f8d9dd160c1260e1a9713df9ff0e0` |
| L | `rangy-classapplier` | `T/includes/lib/inc/fusion-app/assets/js/rangy-classapplier.js` | `8c979b75ee5ebe4448b762c281fbd8c51af37a933cd9a8b83c58809bbf7a4bcb` |
| L | `rangy-core` | `T/includes/lib/inc/fusion-app/assets/js/rangy-core.js` | `2afbe765dbd61b1faa0adb32b7a2eb982715b144e0400638a22b7c3f2aa36a5c` |
| B | `react` | `wp-includes/js/dist/vendor/react.min.js` | `d949f1c3687aedadcedac85261865f29b17cd273997e7f6b2bfc53b2f9d4c4dd` |
| B | `react-dom` | `wp-includes/js/dist/vendor/react-dom.min.js` | `35f4f974f4b2bcd44da73963347f8952e341f83909e4498227d4e26b98f66f0d` |
| B | `react-jsx-runtime` | `wp-includes/js/dist/vendor/react-jsx-runtime.min.js` | `0c41e1fde48e7ad1b6d739f79e8d34230e0aaed41b58fcf44479252890c8070a` |
| B | `sack` | `wp-includes/js/tw-sack.min.js` | `c5e0847c324fd07f5f10699edda1eb9795ddc663884efd6d7ad2f43b3568da75` |
| B | `select2` | `T/includes/lib/inc/fusion-app/assets/js/select2/js/select2.full.min.js` | `3686249e2c01f0cf355dbc353444505d592932ad8a16fde4efb520b222ab5bf1` |
| B | `selectwoo-js` | `T/assets/admin/js/selectWoo.full.min.js` | `11796b7907b4448ee321422addd3604b9facbb1df058c40a4778761a9e766da4` |
| BIL | `shortcode` | `wp-includes/js/shortcode.min.js` | `88d22d83af1b6a5a266b51048004fb4ad7e2ca34bef788d61182a9108d658a1d` |
| B | `slider_preview` | `T/assets/admin/js/fusion-builder-slider-preview.js` | `3ae9d5bdf44f73e599c1ebfc8c459485505037b28acdc3cf4055255f0ef2db12` |
| I | `split-type` | `B/assets/js/min/library/SplitType.js` | `ecd6ccdfb376a9c0caca0b1796dfe4e31b03848fb83135484cb630a81677857b` |
| B | `suggest` | `wp-includes/js/jquery/suggest.min.js` | `9b7e574146adb2e34f5d1210cea786679805a648a73ac03ddab6fefaec903de3` |
| B | `svg-painter` | `wp-admin/js/svg-painter.js` | `3e3335d2499ed745d587392cd5c8ef4d3c4f1076d5cbe5b37e972904d6f27cea` |
| I | `swiper` | `T/includes/lib/assets/min/js/library/swiper.js` | `facd2bb0ee1b35a8511be7b385f4dc1a869297eac256476be2f50b02cd0a530d` |
| B | `tags-box` | `wp-admin/js/tags-box.min.js` | `61146f3d98d80489ec71ee490f96f72c21c367b256b4cebf2536dfa9c8059a2d` |
| B | `tags-suggest` | `wp-admin/js/tags-suggest.min.js` | `a311334c062c19e78d44c19dfe212e363c51145bfee24732f7d6e7baf3816690` |
| BL | `text-widgets` | `wp-admin/js/widgets/text-widgets.min.js` | `25dc01e82dc413f0368e04a62798c8a466d601169aace2806a0f9139d16a9af3` |
| BL | `thickbox` | `wp-includes/js/thickbox/thickbox.js` | `09e865ed12b883017a5c8b4fbca253756a65409b3ff8a6b6d3305a0e88c48cfc` |
| BIL | `utils` | `wp-includes/js/utils.min.js` | `a2687fe8e299a3aad2d4701478f7a7ea3689ef4f470372e3484cf28b84b019b1` |
| I | `vimeo-player` | `T/includes/lib/assets/min/js/library/vimeoPlayer.js` | `96ca55dc8dbb9a5840da4d0bf776b5df2d54629b91cacd2e2f50df3955fc4171` |
| L | `webfont-loader` | `T/includes/lib/inc/fusion-app/assets/js/webfontloader.js` | `4ce6ad3f45767cb2e08cedc7a692716734450bc3db199c025227c54e9cbec670` |
| BL | `wnumb-js` | `T/includes/lib/inc/fusion-app/assets/js/wNumb.js` | `fdaa25c064853e6077d045b764d6811b69edda5cb4c27d53a01d4d1df5ea7243` |
| B | `word-count` | `wp-admin/js/word-count.min.js` | `8aac336dbcba85411bc289bcf8d74e38bd91f76e85eb3cf67091a848e72e58a2` |
| BIL | `wp-a11y` | `wp-includes/js/dist/a11y.min.js` | `1110d342a7031617a862f62bca8765ab7d2251db6b9e8541e7aa599d6c93cf69` |
| B | `wp-ajax-response` | `wp-includes/js/wp-ajax-response.min.js` | `8d275025fb9da7efc50b6858ac5845782d211c59c839fa09b279b2e3f5f53f71` |
| B | `wp-api-fetch` | `wp-includes/js/dist/api-fetch.min.js` | `23d6e213d4f206b6124bb596022dae038fb7b24bf99c58d1ac19de751f19480f` |
| BIL | `wp-api-request` | `wp-includes/js/api-request.min.js` | `1a234275545ba883616ac6b4151a0f06d9bb097146e806e40317a263bbf1c51e` |
| BL | `wp-auth-check` | `wp-includes/js/wp-auth-check.min.js` | `f49056ecb3532fa38333864975d05e63854d258f10e802ba0fcee2cbec613995` |
| B | `wp-autop` | `wp-includes/js/dist/autop.min.js` | `a2592299da52a5dbe7bb25d2c55460b9260992c022f653608467fd334a0d9d14` |
| BIL | `wp-backbone` | `wp-includes/js/wp-backbone.min.js` | `b6bee8b3a178c2bd515c16765604f7acdd2f5094bc4592d84b7122f84afc6f3c` |
| B | `wp-blob` | `wp-includes/js/dist/blob.min.js` | `84e6a0541e61f345695c6b5722dad0f4ddfd06ba097699b50ba1bcfe7b2608ce` |
| B | `wp-block-editor` | `wp-includes/js/dist/block-editor.min.js` | `1c287beb1ddeabe710e9711441f810c064e444f867e2cc24674306dbcce5f43e` |
| B | `wp-block-serialization-default-parser` | `wp-includes/js/dist/block-serialization-default-parser.min.js` | `16630fa80c7e5f8fa63b1b71b6d23c39e2b8a4ecd3e60af0b069b24a2b0524f2` |
| B | `wp-blocks` | `wp-includes/js/dist/blocks.min.js` | `b7b3b36f1ae58fba27a75d3a2dd855eb668978b1e864886e14605298ffe122dd` |
| BIL | `wp-codemirror` | `wp-includes/js/codemirror/codemirror.min.js` | `128307d55dcdeb3770fa708a55ea941963557fb61610c6cd5dde34f69f2d6961` |
| B | `wp-commands` | `wp-includes/js/dist/commands.min.js` | `360641aebc68cca71c1ae473f8986df8dc0e380ca98206ea5b0a1b7e9b64b3ed` |
| B | `wp-components` | `wp-includes/js/dist/components.min.js` | `dbbb92187e8ad11ca4eab6a0f281b2128dc4b6449f76d4c7935815d99d02e4f3` |
| B | `wp-compose` | `wp-includes/js/dist/compose.min.js` | `1428a29e47c5e411ae961a3f74d1f2de7ecd92aff551cd107972eabe77a9f3d1` |
| B | `wp-core-commands` | `wp-includes/js/dist/core-commands.min.js` | `3b81691d88d53e684e8c37779b65854ee80977a45ddb44bb57e778d1d866b005` |
| B | `wp-core-data` | `wp-includes/js/dist/core-data.min.js` | `a1e7b9389cdb3da74e1a3b7a8e13b97d93593824d876dde0f0568462e93f88b1` |
| B | `wp-data` | `wp-includes/js/dist/data.min.js` | `029b79d151aec3663dfde55bc4c07a7fc8aa27197df35d7dd537fc6bf8de325d` |
| B | `wp-date` | `wp-includes/js/dist/date.min.js` | `0e9e8d497cd52a1c156bff173b958a53ce6bdcb6735278a815fb9dc966e268e4` |
| B | `wp-deprecated` | `wp-includes/js/dist/deprecated.min.js` | `2ab9dbd26cd65ea861695da8738b921d21913b5bb99b52c82234071730ad202e` |
| B | `wp-dom` | `wp-includes/js/dist/dom.min.js` | `1fe82d89d918e98dd02b09690de9ff0916ff96d7c2ccdfa5417624fd7c095b9c` |
| BIL | `wp-dom-ready` | `wp-includes/js/dist/dom-ready.min.js` | `99aaf7045a5c801db73f65f4108f8ef0893178c0fb726b70d986641845588ec1` |
| B | `wp-element` | `wp-includes/js/dist/element.min.js` | `287baa2571bd78af2a4da17099050baeb6720624b58e996dab59b7538ddd8e30` |
| B | `wp-embed` | `wp-includes/js/wp-embed.min.js` | `51f2cdd4f7e97288a74d803275b0550ec9eb938210ad5ab7fb1409548acf7554` |
| B | `wp-escape-html` | `wp-includes/js/dist/escape-html.min.js` | `8aa496f29312a851197faa02fadbbbdc1c8b52cff7f402193af4bb1e30e39e04` |
| BIL | `wp-hooks` | `wp-includes/js/dist/hooks.min.js` | `fc774906082b59dedcfc55b8ef127783b6d056578ff4586a8ebbdb81bbe286f1` |
| B | `wp-html-entities` | `wp-includes/js/dist/html-entities.min.js` | `910e6b75423bf9208043ba0e86aced7a3fe568dd7738709c11d272bf54ee4f61` |
| BIL | `wp-i18n` | `wp-includes/js/dist/i18n.min.js` | `5083905862c2b7aa8a84c4f2313d359d2288fb25fbe1ff577fa7325eff2ed2d9` |
| B | `wp-is-shallow-equal` | `wp-includes/js/dist/is-shallow-equal.min.js` | `01377b36c739d6e87242869952d931acd3bfec2e69ac0c1bf1f73c7c49f6e7af` |
| B | `wp-keyboard-shortcuts` | `wp-includes/js/dist/keyboard-shortcuts.min.js` | `449d5d2d17fa86e3dd7ce556201e7719bd64900016e0b0e106050a28a0b09c93` |
| B | `wp-keycodes` | `wp-includes/js/dist/keycodes.min.js` | `50106b78ab5e296f40401dc587bfa446feb939955d024bbff235185f00651ad4` |
| B | `wp-lists` | `wp-includes/js/wp-lists.min.js` | `15f508d89006508e3ed91a3c92e71bf52ada8f81deb39e33ca900f8ad05d3781` |
| BIL | `wp-mediaelement` | `wp-includes/js/mediaelement/wp-mediaelement.min.js` | `79cb399203843f65199bec32bc4abac5dfd20f141d3e4ec1424bf00c7108fa45` |
| B | `wp-notices` | `wp-includes/js/dist/notices.min.js` | `30e7d087429e6261dfa76f48d9bb28be9c0d397b7b6633491d94d3040e6e80dc` |
| BIL | `wp-plupload` | `wp-includes/js/plupload/wp-plupload.min.js` | `a38530d25bc58981bdd5d9196149d06290318917dc9cc8edeb7c65d073383e02` |
| B | `wp-preferences` | `wp-includes/js/dist/preferences.min.js` | `5e8244df3b31c49f6f61a5d3f49c8be538515de8aa1c7bda6e67a6885e69e40f` |
| B | `wp-preferences-persistence` | `wp-includes/js/dist/preferences-persistence.min.js` | `731cda319c59a16f1468bb000d4ccf2593c4bb10d1bb705f540b6d63490643ed` |
| B | `wp-primitives` | `wp-includes/js/dist/primitives.min.js` | `2249ae4a0ccda2a88f78afc79d4b096359e6e93f35ce02ba398c2a51127a51fa` |
| B | `wp-priority-queue` | `wp-includes/js/dist/priority-queue.min.js` | `c71e28191f3cfb20032b7315c9faea92fb9c87d0f092eeb03900e52a0fa6c442` |
| B | `wp-private-apis` | `wp-includes/js/dist/private-apis.min.js` | `0b836fe0d7fcf71c930e43e00b5c0e9cfcb4e3dae6f6cd23a01465edaade4a83` |
| B | `wp-redux-routine` | `wp-includes/js/dist/redux-routine.min.js` | `4b622f8093a6dea7606355c5fcb76b011fc8b769496a4c1fb6a33ef7a67c6269` |
| B | `wp-rich-text` | `wp-includes/js/dist/rich-text.min.js` | `aed77c7f6041906c8b64759e62298b082758c7cb289fe78de4bc88a1600f31df` |
| B | `wp-router` | `wp-includes/js/dist/router.min.js` | `3ccd3c3f4458e271454a4bc2c59e61a8d9586a02f09c999a45710b52f61c37b1` |
| B | `wp-sanitize` | `wp-includes/js/wp-sanitize.min.js` | `ba6705498c0364e9aeb9416ab78db24b90d409677d21bfe9c9f5559fc958216f` |
| B | `wp-shortcode` | `wp-includes/js/dist/shortcode.min.js` | `816e3228e64d0c5b8267d159b58dc909444db07154f38c99a97afac8a16e47b3` |
| B | `wp-style-engine` | `wp-includes/js/dist/style-engine.min.js` | `1178d7c464ee1d93a4729272d021df5ac51f234d3e771db5a809b5eb914e4a6b` |
| B | `wp-theme` | `wp-includes/js/dist/theme.min.js` | `9d4ae2eadd67f7d248b65b783df1a18285e786112a2ac8576fb8743b107152a5` |
| B | `wp-token-list` | `wp-includes/js/dist/token-list.min.js` | `5f2ecd0170d52a0d3097b6bbff6a115f356a017e84a40a1d5d8868cc620851ff` |
| B | `wp-tooltip` | `wp-includes/js/wp-tooltip.js` | `f201eccc26c2c712926e9e403eb99879f2033ee3b1e19c01bb9c91c3abbded07` |
| B | `wp-undo-manager` | `wp-includes/js/dist/undo-manager.min.js` | `fe85ce8446b2365ae73e1dd569b17149b71d40cababf70fe593bc92c40f6c1fe` |
| B | `wp-upload-media` | `wp-includes/js/dist/upload-media.min.js` | `2e658085d14c7d6fa09df217f446da3fbcbcc234ac06a2da3f945c4e2ea5360e` |
| B | `wp-url` | `wp-includes/js/dist/url.min.js` | `4a6d8852888c66c0bbdbed8e33a40207ada3ed198b0dd9097b1e1a113facd9da` |
| BIL | `wp-util` | `wp-includes/js/wp-util.min.js` | `900f2dd9f6b66295a51f90c15a9271145b7964d8032725b4647ac44b409ceffa` |
| B | `wp-warning` | `wp-includes/js/dist/warning.min.js` | `3d8d2ebbd6de050ef55a6144cda8b0fe3b83fd9d6ff13f810e695a0b3d0fe1e0` |
| BL | `wplink` | `wp-includes/js/wplink.min.js` | `2e992599818f292d88a444616f0dd89241fea6946697512d93948a1ff15f9232` |

</details>

## Disposition

The isolated browser and loopback server were stopped. The temporary installation, local accounts, database and disposable credentials were removed after verification. Only sanitized observation data and checksums were retained privately outside the checkout. No commercial source was changed, no hosted site was contacted, and no persistent MCP ability or adapter was installed, registered or distributed.

**Next gate requires separate authorization.** Prove interception before native early writes and before the transition continuation, including rejected preview and standalone template requests. Demonstrate protection under the actual delayed reset, save-and-exit, switch, interrupted response and mixed Heartbeat cases. Verify a refreshed lock cannot revive stale work, review cache and transaction behavior on the target database engine, and keep unsupported builds and scopes blocked. Desktop/mobile rendering acceptance, real reauthentication, takeover, durable recovery, provider restoration and licensed mixed-writer concurrency remain open.
