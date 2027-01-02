# Extension compatibility and rollback beyond the page cache

**2 January 2027 UTC · Beta 3 · Hosted editing remains closed**

A local WordPress save updated two autoloaded Avada CSS options inside a transaction. MySQL rolled back the save, including both options. A new WordPress process still read the discarded values from Redis. Clearing the probe's post and metadata entries restored agreement for the page alone. Both option values still differed from storage.

The discrepancy reproduced with and without the four additional public plugins. This finding applies to the local cache implementation. The hosted commercial implementation was inspected statically only.

## Boundaries and evidence

- On the dedicated clone, existing SSH access was used for file inventories, in-place PHP tokenization and bounded SQL reads in read-only transactions. Both virtual host mappings, the configured environment and the stored origins agreed. No WordPress web request, editor visit, Redis connection, plugin change, backup, restoration or write operation was made there. The three Avada trees and all nine additional plugin trees matched their initial inventories at the end.
- The [licensed variant](LICENSED-CACHE-BETA3.md) was reconstructed from the original archives and the five previously approved differing Avada files. All 4,096 relative paths and file digests matched in the disposable installation before and after testing.
- Five other private plugin directories and both active snippet bodies stayed on the clone. Only aggregate findings and file digests were used outside the application. Local plugin settings, users, database, salts and cache were independent. No hosted credentials or configuration were imported.
- The public plugins came from independently verified WordPress.org releases. Of 3,506 installed files, 3,505 were identical to the local copies. A single readme differed. Both readme versions matched the official checksum list. All executable files matched. The desktop lab used fresh default settings without any hosted snippets.
- The sanitized report excludes extension identities, source, credentials, site identifiers, option keys and values. Per-plugin findings remain in the private operator record.

## In-place findings

| Surface | Evidence | Limit |
| --- | --- | --- |
| Active snippets | Two active rows parsed without syntax errors. Seven direct registrations fell outside the save, metadata, revision and cache categories. Four indirect expressions were flagged. | One analysis was incomplete. The indirect calls and runtime effects remain unverified. No snippet was executed by the diagnostic. |
| Five private plugins | 506 files admitted to static hook analysis. Twelve save, ten revision, two cache and 51 dynamic registrations. The custom fields extension accounted for the direct save and revision counts. | 23 unsupported observations. Registration does not prove execution. |
| Commercial cache | The installed drop-in matched the packaged loader byte for byte. It had no direct definitions of the 21 reviewed WordPress cache functions. All 21 were declared elsewhere in the plugin tree. | Effective features, web process configuration, active connection and invalidation behavior remain unknown. |
| Cache client | Hosted CLI reported PhpRedis 6.3.0. The local client was built privately at the same version for the local PHP ABI. | CLI parity does not establish PHP-FPM parity. |

The [diagnostic guide](../EXTENSION-HOOKS.md) describes the parser, listener counts, runtime scope and limits.

## Isolated runtime tests

WordPress 7.2, PHP 8.4.27 with OPcache and four additional development workers, socket-only MySQL 8.4.6, Chromium 151, Avada 7.17.3, Builder 3.17.3, Core 5.17.3, Adapter 0.7.4 and standard Classic Avada MCP 0.4.0-beta.3. The four added public extensions cover site administration, snippets, mail and backups. The local cache test used Redis 7.2.17, PhpRedis 6.3.0 and the community Redis Object Cache 2.6.5 drop-in. Outbound browser traffic was blocked. The extension test PHP processes were restricted to local database and Redis sockets. No mail delivery or scheduled tasks were enabled.

The approved synthetic control draft matched all 483 bytes before native priming. The backend save produced 749 bytes and one matching revision. Live Builder opened and released the editor lock on exit. A local recovery archive passed file readback and two matching SQL exports. A second synthetic draft isolated rollback tests. The standard endpoint exposed 27 tools and reported its write scope closed.

Each nine-call set covered page and element inspection, Page Options, the three associated preview tools and verification of all three receipt types. The healthy traces included two initial page calls plus both nine-call sets.

| Scenario | Measured result |
| --- | --- |
| Four added plugins, no external cache | All 20 authenticated calls succeeded. |
| Same plugins and private shared Redis | All 20 succeeded again. Cross-process bulk set, get, delete and absence checks passed on isolated keys. |
| Healthy ability intervals, each configuration | 72 metadata-read dispatches and 13 revision-related dispatches. Zero monitored content-save, metadata-change, option-change, cache invalidation, outbound or scheduling dispatches. These counts omit bootstrap and shutdown. |
| Stale lock after rollback | All nine calls to the probe were refused by the page guard. All nine calls to the unaffected sibling succeeded. |
| Stale content after rollback | All nine probe calls were refused. Three used the independent guard and six used existing validation of stale inputs. |
| Local post and metadata invalidation | All nine original requests succeeded again. This did not verify option-cache consistency. |
| Write preflight | Blocked by the extension set, runtime pin, loader, drop-in and external cache checks. No guard was relaxed. |

## Why the options matter

During the local native save, monitoring counted 15 content, four revision, three metadata-read, one metadata-change, six option-change and five cache dispatches. Two option-change events had a listener registered by an added administration plugin. That observation alone cannot assign responsibility for the cache discrepancy.

A clean cache namespace and an independent SELECT-only connection separated the database and cache observations.

| Checkpoint | SQL | Raw shared cache |
| --- | --- | --- |
| Before the save | Control and probe matched their baselines | Both selected CSS option values matched |
| After explicit rollback | The complete options table, both CSS rows, probe page, metadata and revision history matched the baseline | Both CSS values differed. A new WordPress process also observed both discrepancies. |
| After targeted post and metadata eviction | The same rows still matched | Both CSS values still differed |
| Repeat with the four public additions excluded from that process | No code files from those four plugins loaded. The same two options rolled back. | Both values differed again, with zero selected listeners on the option events. |
| New isolated namespace, all four additions loaded | Baseline unchanged | Both values matched again |

The control removes the four plugins' execution from the test request. It cannot rule out effects from earlier activation or establish what a hosted configuration would do. No global cache flush was performed. There is no evidence from this test of a visible styling change or a hosted cache incident.

The enrolled control retained version 1, one matching revision, no lock and the same body, metadata, settings, ownership and sibling checks. Both Beta 3 packages rebuilt byte for byte. The disposable services, cache, temporary copies and test credentials were removed.

## Next development gate

Keep external-cache writes refused. A future isolated writer must prevent another process from observing tentative **option and post data** and must reconcile affected keys on rollback or interruption. Exercise a concurrent reader during the save and after failure. Verify raw SQL and fresh cache reads independently. Do not treat a valid page receipt as evidence that site-wide styling data is current. The [previous hosted gates](HOSTED-EDIT-REHEARSAL.md#hosted-decision) still apply.
