# Single-use draft approval rehearsal

This repository-only experiment runs on a **disposable local installation**. Both ZIPs exclude it. There is no hosted enabling flag. The standard server still has 27 read-only tools with creation disabled. The [preflight](../../docs/HOSTED-PREFLIGHT.md) and [measured results](../../docs/testing/HOSTED-EDIT-REHEARSAL.md) explain what remains unverified.

## Why this is separate

Beta 2 detected stale PHP configuration on workers running OPcache. The Beta 2 editor still requires uncached PHP. This test uses a different approach for one narrowly bounded operation. A fixed process configuration pins a local draft for the lifetime of the server. An external operator grants an exact signed change in a private data file. The server reads that file directly on discovery and submission. A cached PHP definition cannot authorize a save.

The rehearsal keeps the native editor closed on the selected page, even between approvals. It denies ordinary editor opens, supported form, AJAX, REST, autosave and revision routes, and applies WordPress API protections scoped to that page. It preserves ordinary authorization checks. Native browser editing is a separate [Beta 2 companion](../licensed/README.md) test. Never run both at once.

## Prepare one private fixture

1. Use the licensed disposable site and signed creation process from the [local companion instructions](../licensed/README.md) through native priming and initial version setup only. Keep the site on unproxied IPv4 loopback, with four regular plugins, external mail and HTTP blocked, cron disabled and no external cache. Leave all creation and editor grants absent. Use only a newly generated, owned draft with its original completed reservation, no lock and an ordinary matching latest revision. Check the sentinel and Page Options independently.
2. Verify a fresh, complete private local recovery point before testing. Record its actual completion time. Never include the external approval directory, generation, private test proofs or a browser profile in the restore set. Do not perform a restore as part of the test.
3. Stop the local web workers. Prepare a new absolute, canonical private directory outside the document root and backup set. The operator and the isolated local process use the same OS user for this experiment. The directory must have mode 0700 and each regular control file mode 0600, without links. Use a new empty `journal` and initialize `generation` with `python3 -I tests/integration/editor-generation.py init /absolute/private/directory/generation`. Store a `profile.json` containing only the exact root `origin` (HTTP on 127.0.0.1 with the real high port), integer `blog_id`, `user_id` and `page_id`. Do not truncate or replace an existing journal.
4. A private local MU loader may require the absolute path to `lab/rehearsal/bootstrap.php` in the checkout. In the disposable startup configuration, define `CLASSIC_AVADA_REHEARSAL` as an array containing `directory` (the private path), `page_id` (the pinned integer) and `mu` (the reviewed, key-sorted map of MU loader basenames to SHA-256 digests, including this loader). Review every file before pinning it. A new pin, PHP change or removal requires quiescing requests, closing tabs and restarting workers. The operator commands never change these pins.
5. Run the PHP development server only on that loopback origin. A four-worker run can use `PHP_CLI_SERVER_WORKERS=4`. For the cache test verify OPcache is actually active in the web workers. Use a private Chromium profile restricted to that origin and sign in as the selected test administrator. Do not capture request bodies, headers, signed proofs or browser traces in logs.

## Run an approved local operation

Use the normal read-only endpoint to inspect the exact source and offsets. The separate endpoint `/?rest_route=/mcp/classic-avada-rehearsal` initially advertises just `classic-avada-rehearsal-preview`. Supply `page_id`, `source_hash` and one `replace_text` operation with the original byte `target` and bounded plain `text`. Only Title and Text Block targets supported by the shared engine are eligible. Compare the returned changes, after hash, version and revision count with a standard preview and independent storage. Preserve the proof privately.

Use the operator CLI **outside WordPress**. The directory and web root must be actual absolute paths. For a local approval, feed a private JSON object to standard input with exactly five fields. Do not generate approvals automatically from tool responses.

| Field | Meaning |
| --- | --- |
| `action` | `apply` for one reviewed preview, or `revert` for a separately approved inverse |
| `proof` | Exact reviewed `proof` or verified `revert_proof` |
| `reviewed_digest` | Independently confirmed `approval_digest` or `revert_approval_digest` from the corresponding response |
| `backup_at` | Integer Unix time of the verified recovery point |
| `expires_at` | Integer Unix time, at most 300 seconds ahead, within receipt validity and 24 hours of the backup |

```sh
php tools/rehearsal-control.php status "$CONTROL" "$WEBROOT"
php tools/rehearsal-control.php approve "$CONTROL" "$WEBROOT" < "$PRIVATE_APPROVAL"
php tools/rehearsal-control.php revoke "$CONTROL" "$WEBROOT"
```

Run commands individually. Use revoke to cancel a pending approval. Discovery may be cached by clients, so request a fresh tool list. The only possible additional tool is `classic-avada-rehearsal-apply` or `classic-avada-rehearsal-revert`. Submit just the corresponding proof and the literal boolean `confirm_apply=true` or `confirm_revert=true`. A preview or an inverse receipt by itself never grants authority. Approval of an inverse must be independent of the preceding edit.

## Failure and recovery contract

- The CLI records a digest, action, binding and timing information. The log omits raw contents, signatures and credentials. The binding includes the exact site, user, page, blog and external generation. The storage engine also verifies the signed content, version, metadata, revisions, current capabilities and ownership under database locks.
- Authorize, claim and revoke use a nonblocking exclusive file lock on the pre-existing journal. A competing operator can get `approval_busy`. This means an operation may already be running. Wait for independent evidence. A revocation cannot cancel a completed commit.
- The worker creates an exclusive spent marker and synchronizes it and the journal **before** calling the writer. Each matched approval is consumed even on stale proof, rollback or interruption. A mismatched request cannot consume it. The lock spans native persistence and the post-commit read. The worker checks the claim after the database wait, immediately before native dispatch and again on return.
- `closed` describes authority only. It cannot tell whether a submission was received or committed. After every attempt, inspect storage independently, including the parent bytes, latest revision, version, metadata, ledger and unrelated sentinel. A missing response, damaged journal or unverified rollback requires manual reconciliation. Never resubmit automatically, clear a spent marker or reset the version. Do not issue another grant to work around uncertain state.
- Stop the disposable server before changing the fixed enrollment. Close any outstanding grant, verify the endpoint and storage state, then tear down only the temporary installation and private test artifacts.

The OS user, filesystem, fixed loader and WordPress process are trusted here. A shared account that can modify these files is not an independent approval authority. Power-loss durability, compromised plugins, arbitrary SQL, PHP-FPM, multi-host locking, disaster recovery and persistent caches were outside this test. Hosted use requires a separate operator-controlled trust boundary and deployment review.

## Cached page results

The [shared-cache regression](../../docs/testing/CLONE-COMPATIBILITY.md) showed that signing a cached preview can preserve a discarded edit. On the enrolled local WordPress 7.2 server, the rehearsal loader checks successful standard page inspections, page and attribute previews, Page Options reads and previews, and receipt verification. This affects **all page IDs on that disposable server**. It grants no access. It also runs when an external cache blocks the separate rehearsal endpoint.

The result filter compares the WordPress page, reported content digest where applicable, raw Builder status, Page Options, template and edit lock to one bounded SQL read. Missing or duplicate values, mismatches and query failures withhold the result. An absent metadata key on both sides is allowed. The filter does not evict anything, issue another call or modify a grant. Preserve the evidence and stop on an unverified result.

This check assumes the normal WordPress ability execution path and a trusted single MySQL connection outside any write transaction. Earlier short circuits, transformed metadata, cached full responses, other options, later mutations and arbitrary hooks are outside that assurance. WordPress 6.9 lacks this result hook. The offline comparison tests there exercise the method directly. Neither Beta 2 ZIP includes the check.
