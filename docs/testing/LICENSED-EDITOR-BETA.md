# Classic Avada MCP 0.4.0-beta.1 — licensed local verification

**Decision** — The installable ZIP is ready for an isolated preview beta. Existing-draft persistence is a separate, version-pinned experiment for a disposable local installation. No hosted write rollout, production compatibility claim or merge is implied.

The [original runtime observation](LICENSED-EDITOR-RUNTIME.md) at `9eb2386` informed the integration. The signed local edit engine and registration are in `4961114`, the standard ZIP build in `d2cf316` and the [licensed adapter](../../lab/licensed/README.md) and opt-in test client in `38f3cb8`. The evidence below was collected during implementation, including corrections and reruns. Public CI contains no commercial runtime.

## Installation and method

- A fresh single-site WordPress 7.2 installation ran on PHP 8.4.27 with MySQL Community 8.4.6, InnoDB and a private Unix socket. PHP served only loopback. The test used Chromium 151.0.7922.34, Avada Classic 7.17.3, Builder 3.17.3, Core 5.17.3 and official MCP Adapter 0.7.4. The server and browser blocked outbound requests. No hosted site or staging data was used.
- The theme and plugins came from licensed archives. All 4,738 commercial files had matching SHA-256 values before testing and after shutdown. The adapter checks [41 reviewed runtime files](../../lab/licensed/reviewed.json) at activation of the protected paths.
- One signed, ledger-owned synthetic page was created in the local installation. Its initial ordinary backend Save Draft established a normalized 738-byte source, default Page Options, a full-width template, active Builder status and a baseline revision before the guard was enabled. Existing-page tests used only that draft. A separate page served as a sentinel.
- The browser used the real Builder settings dialog, TinyMCE, Live editable headings, layout controls, WordPress Heartbeat and native PHP save handlers. Playwright controlled request delivery for failure tests. The lab did not load the synthetic save handlers. Public WordPress CI separately exercises structural edits, simultaneous requests and reverts against synthetic fixtures.
- An independent read-only database connection captured 69 snapshots in the first installation without loading WordPress. Checks included parent columns, metadata row IDs and raw values, revision rows and metadata, selected options, sentinel and generated uploads. The stable digest excludes lock and last-editor bookkeeping. Comparisons also checked all non-lock metadata separately. Hashes in the table are 12-character SHA-256 prefixes. No credentials, private source, full form bodies or signed proofs are included.

## What the ZIP exposes

The exact `classic-avada-mcp-0.4.0-beta.1.zip` tested contains 31 allowlisted files under one plugin directory. Its SHA-256 is `efc38a7c6ec1bcb087ca67477b957ed6906abb7a0fc0d297941dbd542b58bcea`. After disabling both local opt-ins and removing the private loader, a new authenticated MCP session reported the expected versions, **27 of 27 read-only tools**, `write_tools_enabled=false` and `draft_write_scope=closed`. The lab endpoint returned HTTP 404.

Registry discovery returned 144 distinct element IDs across all pages. Inspection returned the same 1,874-byte source hash as SQL. A Title replacement preview returned a different proposed hash with `persisted=false`. The draft, metadata, revisions, sentinel, selected options and uploaded files matched the pre-call snapshot. These checks cover the selected storage. Other tables and caches were outside this observation.

The standard plugin retains separately gated draft creation. Existing-page edits, signed reverts, the native adapter and browser testing utilities remain outside the ZIP. Nothing in this test authorizes a hosted write.

## Licensed results

| Exercise | Observed outcome |
| --- | --- |
| Current backend save | A real Text Block change reached `post.php` with WordPress form fields and nonce. The guard checked the native redirect, stored parent, options, revision and version before issuing its acknowledgment. |
| Preview and transition | A fresh Preview saved the explicit local change and opened the rendered page. A fresh backend transition saved once and opened Live. Failed Preview and stale transition stayed on the editor. The independent template handler returned 409 `unsupported_route`. |
| Live save and exit | Live serialized content and Wide layout through its native AJAX handler. Both completion scopes and storage were checked. Later heading and Boxed edits remained dirty beyond 2.4 seconds and the stored page stayed unchanged. A separate Save & exit reopened the backend with a fresh version. |
| Locks and MCP | The same administrator's active lock and a residual lock row both produced `editor_lock_present`. A normal Live exit released the lock. No test removed a lock to let MCP proceed. The presence of an open tab did not guarantee a lock row. |
| MCP wins | With old backend and Live tabs still open after another Live session released its lock, an authenticated MCP edit committed. Both older saves returned HTTP 409 `stale_load`. The transition was blocked. The visible conflict message and exports retained both copies. Parent, metadata and revisions matched the post-MCP snapshot. |
| Native wins | Separate backend and Live saves each invalidated a previously signed MCP update. Both direct submissions and a signed revert after an intervening edit returned `stale_snapshot`. The normal client also refused on a source mismatch before dispatch. |
| Signed update and revert | The lab advertised exactly three tools. Preview matched a separate read-only preview. Apply advanced one version and created a native revision. Revert restored the precise original source with a new revision. Replaying each proof returned `stale_snapshot`. The checked-in [client](../../tests/licensed/README.md) also completed its own preview, apply, inspection and revert. |
| Heartbeat and reconnect | Current lock plus auth check returned 200. An expired nonce produced `nonces_expired` and refreshed nonces. Processing the tick and a valid renewal left the editor proof byte-identical. A stale renewal returned 409. Rotating the external generation alone invalidated an existing session's lock request and Preview. No provider restore was performed. |
| Autosaves and permissions | Combined Heartbeat autosaves returned 409 `autosave_disabled`. Administrator and non-author Editor REST autosaves were blocked with `guarded_draft`. The non-author could edit the page under core permissions, authenticated at HTTP 200 and received 403 at the lab endpoint. Neither parent updates nor isolated autosave revisions were allowed. This manual-save profile deliberately supports neither form of autosave. |
| Failure after persistence | A local fault hook altered the template during a backend Preview. A second hook returned a malformed nested Live success after the parent write. Both rolled back, respectively `metadata_changed` and `missing_ack`. The SQL parent, non-lock metadata, revision history and tracked options were preserved. Invalid nonce, changed title and publication attempts were refused. |
| Cross-tab metadata | Two Live tabs shared a snapshot and had distinct session IDs. A layout-only change committed with one version increment and no new content revision. Substitution of the second session ID in the response blocked exit and reported an unknown outcome. The second tab's save then returned `stale_load`. |
| Exact byte boundary | ASCII and multibyte samples at 131,072 and 131,073 UTF-8 bytes round-tripped through the backend source and export. Both warned on navigation. Only the smaller size was eligible. Direct oversized submissions returned 409 `content_size_limit`. The boundary test checked eligibility, without committing a maximum-size body. |
| Work arriving during save | A real commit completed while its acknowledgment was held. New 131,073-byte work remained exportable and dirty after 2.6 seconds. The late matching acknowledgment did not trigger the requested navigation or replace that work. |
| Lost response and Undo | Playwright dropped the response after an actual commit. In one run native TinyMCE Undo restored the exact 1,881-byte local baseline while the verified database contained 1,890 bytes. The UI reported clean local equality and an unresolved outcome independently, warned on navigation, disabled retry and exported both copies. Fresh sessions were opened after independent inspection. |
| Unknown model field | An unrecognized top-level design property added to the live backend collection was visible in the export. Submission was disabled and no storage change followed. |

Both execution orders above used real, ordered requests on a single PHP development server. They do not establish multi-worker licensed contention behavior. The server checks the signed snapshot under row locks, holds the external generation lock through the operation, verifies the savepoint and reads back the result. The local adapter intercepts reviewed submissions before the vendor completion path. WordPress and Avada still perform native persistence.

## Storage checkpoints

| Checkpoint | Version | Body bytes / digest | Revisions / digest | Non-lock metadata |
| --- | ---: | --- | --- | --- |
| Primed native baseline | 1 | 738 / d37466698f7c | 1 / 0bea24f27c8b | 52de280bf229 |
| Backend Text Block | 2 | 1857 / 2891f1f88a47 | 2 / 857eff3e6843 | 52de280bf229 |
| Live content and layout | 3 | 1868 / 48329cd128a1 | 3 / cd68f00907a3 | 1917de922f3a |
| MCP apply | 4 | 1872 / 09ee70f86416 | 4 / 793a4a753534 | 1917de922f3a |
| Exact revert | 5 | 1868 / 48329cd128a1 | 5 / b53944e60b32 | 1917de922f3a |
| MCP first, before and after stale requests | 6 | 1872 / e7a2c113e0a5 | 6 / a7ed646d8aa1 | 1917de922f3a |
| Backend first | 8 | 1879 / d885fa726f34 | 8 / 8be3a9e45f6b | 0ddb9002b7ff |
| Live first and fault rollback checks | 9 | 1883 / e6cfdbb41bd5 | 9 / 0d28104f890b | b543aa6d7410 |
| Pending Undo, lost acknowledgment | 12 | 1890 / b39e1331000e | 12 / 5586cdfb1d9e | d13693364c71 |
| Later edit retained | 13 | 1880 / 0328757903b4 | 13 / 7ee094bb1e23 | d13693364c71 |
| Metadata only | 14 | 1880 / 0328757903b4 | 13 / 7ee094bb1e23 | 7e109b46a727 |
| Checked-in client apply | 15 | 1870 / 227bca056b75 | 14 / 635af0108359 | 7e109b46a727 |
| Checked-in client revert | 16 | 1880 / 0328757903b4 | 15 / 33b0d6ee65c2 | 7e109b46a727 |
| Reconciled Preview | 17 | 1880 / 4287e684174b | 16 / ee27fa949877 | 0ddb9002b7ff |
| Live exit, reopen and default ZIP verification | 18 | 1874 / 64f42fe6df7d | 17 / 81370b921ac9 | 0ddb9002b7ff |

Successful native editor activity changed selected dynamic CSS options and theme modifications. Generated uploads grew from zero to three files. The sentinel digest remained identical across all 69 snapshots. Native cache files, callbacks outside the transaction and unrelated tables are outside rollback coverage.

## Findings corrected during the run

1. The form field named `action` shadowed the DOM form URL. The first request missed the handler and returned HTML. SQL confirmed no change. The adapter now reads the action attribute explicitly. It also moves its panel away from the element dialog's Save control.
2. The backend sent an empty root parent field and expanded the plain Text Block with default attributes. The adapter accepts the two observed root representations and pins the exact expanded opening tag by digest.
3. Live duplicated the column type, reordered attributes, dropped empty Text Block parameters and added paragraph wrappers. The adapter retains the stored bytes for the reviewed equivalent cases. Conflicting or changed shortcode attributes fail closed. Live also omitted five `default` and two empty Page Options values. The backend restored these keys. The comparator permits only those named omissions and the intended layout change.
4. TinyMCE's presentation markup inflated the initial size check. WordPress paragraph removal now supplies the comparable source. Both the visual and source representations are captured for recovery.
5. The first Playwright response interruption hit `Route is already handled!` after a commit. An independent read confirmed version 10 and the expected text. The request was never replayed. Corrected tests used distinct edits. Chromium also logged two `AbortError` events reporting a skipped transition during backend-to-Live navigation. Both target loads and their stored results were checked separately.

## Follow-up review

Commit `ba506f3` adds a check for a partially serialized second element, limits date normalization to a floating draft timestamp, and verifies storage after rollback before returning a conflict. An uncertain rollback returns HTTP 503 and `needs_review`. Commit `52d09a0` adds precommit byte-budget checks for a future signed revert, including the original parent and an additional full revision. The tests cover a shrinking update whose inverse would exceed either budget.

### Second licensed installation

A separate fresh site used the same WordPress, PHP, Avada, Builder, Core, Adapter, Chromium and ZIP versions. A new approved 499-byte draft became 765 bytes after native initialization. Thirteen independent database checkpoints captured the focused retest. The separate sentinel was unchanged throughout.

- A Text Block saved through the backend at version 2, producing 1,860 bytes and two revisions. A test hook that changed the draft date returned 409 `unsupported_date_edit`. The malformed nested Live outcome returned 409 `missing_ack`. Independent reads matched the original parent, revision history, non-lock metadata and version after both rollbacks.
- The first model comparison also refused a valid Live save. The licensed serializer dropped two empty fields on each column and 51 empty Text Block fields. Commit `8bc6934` permits those field types to lose empty controls when comparing the model. Submitted shortcode attributes still undergo separate storage validation.
- The corrected Live content plus Wide layout save returned HTTP 200, advanced to version 3 and reopened the backend with the intended layout and 1,863 bytes (`9a96e3bb814c`). With one settled heading and a second pending DOM edit, Save & exit stopped before submitting and both values were in the export. The database remained at version 3.
- Following native lock release, the checked-in lab client applied a signed edit (version 4, 1,870 bytes, four revisions) and reverted it (version 5, 1,863 bytes, five revisions). Both the original content digest and non-lock metadata matched. The focused retest verified all 4,738 commercial files and all 31 installed beta files against their archives.

The second pass concentrated on the tightened checks. The larger failure and recovery matrix above was run on the first installation. The [foundation jobs](https://github.com/bgbs/classic-avada-mcp/actions/runs/52920850334) and [WordPress 6.9 and 7.2 integration jobs](https://github.com/bgbs/classic-avada-mcp/actions/runs/52920850098) passed at `52d09a0`, including both revert capacity regressions.

## Remaining limitations and cleanup

Use a site dedicated to this one fixture. The lab restricts ordinary form POSTs, autosaves, some AJAX handlers and lock requests across that installation. Other paths such as bulk operations and native revision restoration are outside its coverage. While the local creation scope is active, the standard endpoint can also advertise the separate draft creation tool. The 27-tool measurement used the default closed scope. Durable recovery across a full reload, automatic reconciliation, arbitrary settings or elements, other versions and plugins, persistent object caches, multi-worker licensed races and actual disaster recovery remain unverified. One fresh editor session is required after a verified save. Keep the tab open and export any local work before leaving. No automatic retry is safe after an uncertain outcome.

Both test drafts stayed unpublished. On the first site the loader and local grants were removed, the standalone ZIP was checked again, Chromium and the HTTP and database servers were stopped, and all commercial hashes were rechecked. Both disposable installations, their MySQL data, temporary users, proofs and raw captures were removed. No deployed application, commercial source or main branch was changed.
