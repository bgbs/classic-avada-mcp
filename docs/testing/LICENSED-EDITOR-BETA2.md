# Beta 2 licensed editor verification

**1 January 2027 UTC · Disposable loopback installation only**

The standard Beta 2 ZIP exposed 27 read-only tools. A separately built [local companion](../../lab/licensed/README.md) edited two explicitly selected, ledger-owned drafts. The tests uncovered a stale configuration problem in the initial companion. The corrected build refuses active PHP OPcache and rejects old tagged submissions after scope closure. Use only the corrected build identified below.

## Tested builds

| Local archive | Files | SHA-256 |
| --- | ---: | --- |
| `classic-avada-mcp-0.4.0-beta.2.zip` | 31 | `1896e1e1a9cdae69ecf36175972505f40b01cd7bb74488a052fcc5c964eea621` |
| `classic-avada-mcp-local-editor-0.4.0-beta.2.zip` | 12 | `13cfe0c1a0da637256912484d0ac69bdb8be346af0d5d9efe2368800f16324e3` |

The [first implementation](https://github.com/bgbs/classic-avada-mcp/commit/104985258eed49f50a12670bb222501d5a87cfac) passed its [foundation checks](https://github.com/bgbs/classic-avada-mcp/actions/runs/53110449079) and [disposable WordPress checks](https://github.com/bgbs/classic-avada-mcp/actions/runs/53110449070). Its companion predates the grant-cache correction. The correction and this report share a follow-up commit. Only the standard plugin is uploaded by the packaging workflow.

## Environment and evidence

- WordPress 7.2, PHP 8.4.27 development server with four additional workers, private socket-only MySQL 8.4.6, official MCP Adapter 0.7.4 and Chromium 151.0.7922.34. External HTTP, mail delivery, browser requests to other origins and WP-Cron were blocked. The installation used fresh synthetic data.
- Unmodified licensed Avada 7.17.3, Builder 3.17.3 and Core 5.17.3. The final check matched all 4,738 commercial archive files, all 41 reviewed runtime hashes, 4,127 WordPress manifest entries, 331 adapter files and every installed file from both Beta 2 ZIPs.
- Two approved local creation plans produced 508 and 510 bytes. Both raw sources matched their plans before native priming. The creation scope was closed. An ordinary backend Save Draft established 774 and 776 bytes, one matching revision per page, Page Options, active Builder and the full-width template. Each draft began at version 1. A separate sentinel stayed outside the allowed set.
- An independent SELECT-only connection used consistent snapshots of parent columns, non-lock metadata including row IDs, revisions and their metadata, version rows, creation records and the sentinel. Lock presence was recorded separately. The checks cover selected rows. WordPress housekeeping, every database table and external side effects were outside the audit.
- Tests used actual authenticated HTTP MCP sessions, Avada backend TinyMCE controls, Live inline headings, Page Options and native PHP handlers. A private test hook synchronized workers at the locking boundary. A separate temporary hook exercised rollback. Neither hook was packaged.

## Access and concurrent editing

| Exercise | Observed outcome |
| --- | --- |
| Default, scoped and closed discovery | Standard endpoint always reported 27 read-only tools, writes false and creation scope closed. Only the selected local administrator could use the three additional tools on the separate scoped endpoint. It returned 404 before opt-in and after removal. |
| Builder discovery after deactivation | 144 unique IDs. 142 reported registered render shortcodes. `fusion_builder_blank_page` and `fusion_builder_next_page` did not. Discovery does not establish element-level rendering or editing support. |
| Cross-page proof and sentinel | Substituting the other selected page gave `invalid_receipt`. Targeting the sentinel gave `wrong_fixture`. Neither changed protected rows. Reducing the page list invalidated a prior proof even for a retained page. |
| Locked draft | A same-owner editor lock produced `editor_lock_present`. Only normal Live exit released locks for MCP tests. |
| Signed apply and inverse | Independent reads matched the preview and exact restored body. Both operations added one revision on the primed page. Replayed apply and revert returned `stale_snapshot`. A signed revert also failed after intervening native edits. |
| Duplicate request | The first simultaneous TCP connections reached a single worker. Both timed out at the test barrier without a save. After checking storage and obtaining a fresh preview, the test waited for the first arrival before starting the second. Two distinct workers then produced one update, one stale refusal and one increment. This also passed on the corrected build. |
| MCP first | Two workers reached the barrier. MCP committed. The old backend transition received HTTP 409 `stale_load`, kept the edited text available for export and stayed on the backend page. |
| Native first | Live Builder committed one heading change. The concurrent signed MCP submission returned `stale_snapshot`. Both mixed orders used the same administrator and a normal second-tab lock release before dispatch. |
| Different pages | Separate workers applied two independent signed proposals. Both hashes matched. Both signed inverses restored their respective pre-edit bytes, with matching new revisions and unchanged non-lock metadata. |
| Unexpected template mutation | An injected save hook changed the template. MCP returned `rolled_back` with `unexpected_metadata_or_settings_changed`. Independent snapshots matched the original parent, metadata, history, version and sibling. |
| Generation rotation | With unchanged database bytes, external rotation invalidated a signed update and an open native session. They returned `stale_snapshot` and HTTP 409 `stale_load`. No actual backup was restored. |
| Unsupported writes | REST page update and REST autosave returned 409 `guarded_draft`. A combined Heartbeat autosave returned 409 `autosave_disabled`. Independent template submission returned 409 `unsupported_route`. Protected storage matched. The companion blocks autosaves, including revision-only requests. |
| Fresh editor | A reopened backend saved a Text Block and entered Live. A Live heading and Wide layout committed together in one version increment. Save & exit reopened the backend with Wide retained. |

## Configuration failure and retest

During rapid grant replacement, a different designated administrator appeared to retain access. A missing-generation negative test then **committed one signed edit** on disposable draft A, from version 10 to 11. The intended negative-test payload became the stored body. It matched the signed hash with one matching revision. Non-lock metadata, sibling, sentinel and ledger hashes stayed unchanged. The test was stopped and the scope closed. The edit was retained as evidence through the rest of the disposable run.

Read-only diagnostics compared the loaded scope with the actual file on disk. The PHP development server had active Zend OPcache despite `opcache.enable_cli=0`. Multiple workers still saw the former administrator and valid generation path after the file was replaced, including after removal of the definition. Requests reflected the new configuration after the cache revalidation interval. No generation check was bypassed against a genuinely missing loaded file.

The corrected companion returned HTTP 403 with OPcache active. The disposable workers were restarted with `-d opcache.enable=0`. Read-only checks then followed immediate configuration changes on disk. The wrong designated administrator received HTTP 403 `rest_forbidden` for initialization and a previously initialized tool call. A missing generation refused a fresh signed submission with `external_generation_unavailable` and a native open with HTTP 409 `generation_unavailable`. Removing the scope gave HTTP 404 `rest_no_route`. A real backend tab opened before closure received 409 `editor_scope_closed` on Save & open Live and retained unsaved work. Both independent snapshots matched throughout these refusals.

A fresh duplicate race and signed revert on the uncached build ended at version 13 on A. A verified Live save with encrypted recovery on B advanced to version 8 and reopened the correct backend page with Wide retained. Operators must quiesce in-flight requests and close tabs before disabling or uninstalling the companion. Closing a scope cannot recall a request already in flight.

## Encrypted recovery

The [optional recovery control](../../lab/licensed/RECOVERY.md) was off for new sessions. In two separate tests the browser dropped a response after an independently confirmed native commit. Each produced a single revision and no automatic resubmission. The first test verified a full browser restart, wrong-key rejection and explicit discard. In the second, further unsaved text was entered after the interrupted submission. After the encrypted checkpoint completed, the private Chromium renderer was deliberately crashed and the browser restarted with the same isolated profile.

The sibling showed zero matching copies. The original page showed one. Review with the retained key recovered distinct current and submitted text, the previous baseline, a changed-version warning and an unresolved outcome. Neither page changed during review. An injected IndexedDB failure before dispatch produced zero save requests. A separate acknowledged Live save was recovered with the correct verified submission and no unresolved outcome.

Recovery requires the key and the original browser profile. It cannot recover uncheckpointed input, expired or evicted data, or a lost key. Copies expire after 24 hours with cleanup during listing. Expiry and tamper cases were checked in the isolated Web Crypto tests. No automatic merge, restore or retry is provided.

## Final storage and limits

| Draft | Version | Revisions | Body bytes | SHA-256 prefix |
| --- | ---: | ---: | ---: | --- |
| A | 13 | 13 | 1,885 | `d909cc609632` |
| B | 8 | 8 | 1,880 | `4faf4c4a00a1` |

Both remained unpublished with active Builder, Page Options, full-width templates, exact latest revision bytes and no editor lock. Both creation records and the unrelated sentinel matched their original hashes. Removing the grant and deactivating the companion restored standalone operation with 27 read-only tools. The private browser, server workers and database were stopped. The disposable installation, test copies, profile, proofs, keys and database were removed.

This verification covers two bounded, ledger-owned test drafts on the pinned local stack. Arbitrary pre-existing pages, other commercial versions, real restore procedures, shared caches, unreviewed callbacks and hosted editing remain outside the verified boundary. The Cloudways clone and original staging installation were untouched. Hosted editing requires separate approval and a separately reviewed deployment design.
