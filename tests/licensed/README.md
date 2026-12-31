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
