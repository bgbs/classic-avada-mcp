# Manual licensed draft check

Use only the isolated [licensed lab](../../lab/licensed/) on an unproxied HTTP loopback server. The lab must already be pinned to one synthetic draft owned by the signed-in administrator. Keep staging and existing work out of this test. Use Node.js 22+, Playwright 1.46+ and a private OS temporary location outside the repository and web root. Disable tracing, HAR capture and credential logging.

From a local Playwright harness at the repository root, supply a signed-in dashboard `page`, the exact `http://127.0.0.1:<port>` origin and a positive integer `ownedDraftId`. The server verifies ownership. The helper uses the browser context's cookies and obtains the REST nonce in memory.

```js
const createClient = require('./tests/licensed/draft-client.cjs');
const client = createClient(page, { origin, ownedDraftId });
console.log(await client.run('list'));
console.log(await client.run('inspect'));
const preview = await client.run('preview');
console.log(preview);
```

Writes default to disabled. For an authorized write test, set `allowWrites: true` in the constructor **before** previewing. The preview targets the first editable Title returned by inspection. Check its byte offset, replacement heading, revision count and hash. A lock refusal ends the check. Leave the lock intact.

After approving the exact preview, run each command separately in the same client. Inspect the result and independent storage evidence before proceeding. Each submission requires the approved preview hash.

| Command | Expected result |
| --- | --- |
| `await client.run('apply', preview.afterHash)` | Updated draft |
| `await client.run('replay', preview.afterHash)` | Optional stale update refusal |
| `await client.run('revert', preview.afterHash)` | Original body restored with a new revision |
| `await client.run('replay-revert', preview.afterHash)` | Optional stale revert refusal |

Stop on `ok: false` or lost responses. Never retry an uncertain save, including with a new client. Replay tests require an acknowledged change and different current content. The helper compares hashes through MCP. Independent database and native editor checks remain separate.

`client.dir` is a fresh mode-0700 temporary directory. Treat its mode-0600 signed proofs, attempt markers and verified results as private. Keep them out of Git and reports. Remove the directory after verification and reconciliation.

## Native checks on the same private fixture

Use the actual Builder UI in an authenticated Chromium context. Keep the PHP server on loopback and restrict the browser to that origin. Capture database rows independently before each test, at the point of commitment and after any response interruption. Do not record cookies, nonce fields, signed payloads or request bodies in traces.

| Exercise | Actions and assertions |
| --- | --- |
| Initialization | Wait for `#ca-lab[data-ready="true"]`. Confirm a fresh editor sees the stored draft and version. If the panel is absent or unavailable, stop. |
| Native saves | Change one plain Text Block through the backend element settings. Use Save Draft and check the database. Reopen. For Live, edit one visible Title in the preview frame and optionally change the layout through Page Options. Verify the scopes, stored bytes, revision and single version advance. |
| Stale editor | Keep the first tab open. Observe a normal native lock release from another session. If a lock remains, stop the MCP step. After a separately confirmed signed edit, attempt the old Save or transition. Require conflict, retained work, unchanged storage and no navigation. |
| Native first | Obtain an unlocked preview. Open and save a fresh native change. Confirm that the original client refuses the obsolete preview. Check direct server refusal with a designated negative test proof only. |
| Partial draft | Settle one visible change and leave a second edit partially synchronized. Save & exit must refuse if the serialized body lacks either change. Verify both visible values can still be recovered. |
| Response handling | For the single reviewed POST use a Playwright route handler and `route.fetch({maxRetries:0,maxRedirects:0})`. Hold the reply while independently checking storage. Exercise late editing, a wrong session ID or a dropped reply on separate operations. Wait for `route.fulfill` or `route.abort` to finish before removing the route. Never issue another save for reconciliation. |
| Recovery | Use TinyMCE Undo while holding the response. Drop the reply and confirm `data-unresolved` remains true even with `data-dirty` false. Export, preserve current and submitted copies privately, and check a fresh native tab against SQL. |
| Render | Inspect the actual draft preview at desktop and phone widths. Compare the two heading bounds, text order and horizontal overflow. A visible preview is only a rendering check. |

Use `php tests/licensed/guard.php` and `node tests/licensed/source-coverage.cjs` for the dependency-free contract checks. These do not perform any native editor or database operation.
