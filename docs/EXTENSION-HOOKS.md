# Static extension hook inventory

Use this diagnostic to prioritize manual review of additional extensions before considering any hosted draft editing. A plugin can react to a page save by changing another record, purging caches or contacting another service. A transaction over the selected page cannot undo every such effect.

The [inventory class](../tools/ExtensionHooks.php) reads one explicitly chosen local plugin directory or single file in a trusted CLI process. It tokenizes PHP source as data. It never includes the inspected file, loads WordPress, looks up credentials, activates a plugin or sends requests. Determine the active set separately under authorized access. Keep plugin identities, private mappings, file paths and source outside shared reports.

## Private invocation

Use a trusted standalone PHP CLI with the tokenizer extension, no automatic prepend or append file, and a stable local filesystem. Do not bootstrap WordPress for this scan. Set `HOOK_TARGET` privately to one absolute canonical path. Run from the trusted checkout.

```sh
export HOOK_TARGET
php -d auto_prepend_file= -d auto_append_file= -r '
    require "tools/ExtensionHooks.php";
    $result = AvadaMcp\Tools\ExtensionHooks::scan((string)getenv("HOOK_TARGET"));
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
'
```

Do not pass the site root, all plugins, a network mount or an untrusted path. Scan one selected extension at a time and avoid overlapping parent and child directories. A single-file scan covers only that file. Dependencies loaded from elsewhere require separate review.

## Object cache drop-in

To inventory a cache drop-in in place, use the same standalone CLI and supply the absolute canonical path to one regular `.php` file.

```php
$result = AvadaMcp\Tools\ExtensionHooks::cacheSurface($absoluteFile);
```

This mode reads at most one candidate of up to 262,144 bytes. It rejects directories, links, hidden paths, non-PHP targets, leading non-PHP markup and parser failures. Inline markup between PHP blocks is ignored. It never follows source-level includes, calls a cache API, reads configuration from another file or starts WordPress. The same two-second budget applies during token traversal. The parser or a filesystem operation can finish later.

The result sets both `authorized` and `runtime_verified` to false. It reports the standard issue and input counts and three fields restricted to 21 public WordPress object cache function names. These cover initialization, individual and bulk operations, replacement, counters, flushing, feature checks, group registration, blog switching, reset and close.

| Field | Meaning |
| --- | --- |
| `declarations` | Counts of named functions in the global namespace, including wrappers and conditional definitions |
| `conditional` | Subset nested in other blocks, including alternative conditional syntax and declarations inside functions |
| `missing` | Names without a declaration in this file |

An incomplete scan withholds all three fields' contents. A complete scan still requires review. It excludes calls, imports, methods, namespaced definitions, comments and string examples. A wrapper may delegate to another implementation or return a constant. Branches may never run. WordPress compatibility helpers and separately loaded code may supply missing functions. Declaration counts cannot establish effective cache support, invalidation behavior or consistency across workers. Keep file identity and implementation details private.

## Active PHP snippets

Code stored in the database can register additional hooks outside a plugin's own files. A separately authorized, bounded reader can pass a single active, untagged PHP body to the same tokenizer in memory.

```php
$result = AvadaMcp\Tools\ExtensionHooks::snippet($body);
```

Keep the body on the authorized machine. Use a standalone PHP CLI without WordPress, automatic includes, custom error handlers or diagnostic logging. The method accepts a string and performs no database or filesystem lookup. Determine active status, PHP type and execution scope independently. Do not strip tags, decode other formats or adapt unsupported data to force a result.

Apply row and byte limits before fetching the bodies and a cumulative time limit in the caller. Process one row at a time. Account for skipped rows and unverified scopes as incomplete. Keep names, IDs, scopes, individual lengths, source, parser diagnostics and credentials out of shared reports. Aggregate only the fixed counts across the selected set.

Each invocation accepts up to 262,144 original bytes. `files` counts the one body admitted to parsing and `bytes` excludes the temporary PHP opening tag. Empty, NUL-containing, tagged, mixed-markup and compiler-halt inputs are unsupported. A parser failure increments `issues.syntax`. The two-second budget is checked during token traversal, so a single parser call can finish later. Incomplete inputs can contribute partial counts.

The snippet response adds `effects`. These counts flag potential call sites anywhere in the body, including uncalled functions and inactive branches. They do not associate a call with a particular hook.

| Field | Selected signals |
| --- | --- |
| `effects.save` | Native post, attachment, revision, autosave and term assignment changes |
| `effects.metadata` | Metadata mutation APIs and thumbnail changes |
| `effects.outbound` | HTTP requests, mail, cURL execution, sockets and selected download helpers |
| `effects.database` | Query and CRUD methods, including reads, options changes and scheduled work |
| `effects.cache` | Object cache mutations, cache cleaning and transient changes |
| `effects.file_write` | File opens, writes, uploads, logging and filesystem mutations. Even read-only opens can match. |
| `effects.indirect` | Variable or expression calls, callback dispatch, hook invocation, code-loading constructs and process invocation |

An indirect signal makes the result incomplete. Direct signals still require manual review. Method names can match unrelated receivers. Aliases, wrappers, unusual language constructs and APIs outside the selected vocabulary can be missed. A callback reference alone does not prove execution. The file inventory retains its original hook-only response.

## Read the counts

The response always sets `authorized` to false. A status of `review_required` means no enumerated limitation was encountered. A status of `incomplete` means the scan found unclassified hooks, indirect snippet calls or another limitation. Both outcomes require further review.

| Field | Meaning |
| --- | --- |
| `files`, `bytes` | Files and source bytes admitted to tokenization, including syntax failures |
| `registrations` | Direct registration expressions detected, including dynamic arguments. Repeated declarations count separately. |
| `categories.save` | Native persistence, lifecycle, status, selected AJAX and REST save hooks |
| `categories.metadata` | Post metadata, template and Page Options hook names |
| `categories.revision` | Revision or autosave hook names |
| `categories.cache` | Cache, purge or invalidation hook names |
| `categories.other_literal` | Other directly supplied literal hooks |
| `categories.dynamic` | Unresolved names, interpolations, expressions, escaped literals, argument unpacking, empty names or the catch-all hook |
| `issues.unsupported` | Rejected targets, hidden entries, links, special files, archives, method-style registrations or no eligible file |
| `issues.limit` | Traversal or input budget reached. Affected files or subtrees can be missing from counts. |
| `issues.unreadable`, `issues.syntax` | Filesystem or parser failure. No raw diagnostic is returned. |

Only direct calls to the standard action and filter registration functions are counted. The classifier examines the first argument, including a first named hook argument. Literal hook names receive one category, preferring revision, then cache, metadata and save. These are naming heuristics. The same hook in different files can register many callbacks. Conditional registrations can be dormant. Aliases, wrappers, indirect calls, dynamic code, custom loaders, client-side behavior and direct database writes can escape detection. Unrelated code can also use the same function names. Zero matches never establish safety.

## Bounds and follow-up

A scan considers PHP, INC and PHTML extensions on a Unix filesystem. It refuses symlinks, hard-linked files, device crossings and hidden paths. The limits per invocation are 256 KiB per candidate, 8 MiB of admitted source, 768 files, 8,192 visited entries including directories and depth 12. A two-second budget is checked between entries. A filesystem operation or active parser call can finish later. Oversized files are skipped. A cumulative limit stops traversal, so partial results depend on filesystem order. Keep the scan separate from any write operation or transaction.

Review unresolved registrations and the actual callbacks behind relevant hooks under separate authorization. Verify which handlers run under the intended web request, their order and any secondary storage, queue or external effects. Record unsupported dependencies and stop at a blocker. Never change plugin settings or enable editing merely to improve a count. See the [hosted preflight](HOSTED-PREFLIGHT.md) for the separate application, storage and operator checks.

Run `php tests/hosted/extension-hooks.php` to exercise category assignment, snippet call detection, cache declaration scope, dynamic calls, ignored comments and strings, parser failures, redaction, input limits, link refusal and non-execution using isolated local fixtures.

## Observe a local request

Use [LocalHookTrace](../tools/LocalHookTrace.php) only on a disposable single-site installation with `WP_ENVIRONMENT_TYPE=local`. It accepts PHP CLI or the loopback PHP development server. The caller selects up to 32 actual plugin directory basenames from a trusted local configuration. Keep this code outside the web root. Do not expose a route for configuring or starting the observer.

```php
$trace = AvadaMcp\Tools\LocalHookTrace::begin($selectedDirectories);
try {
    $result = $ability->execute($testInput);
} finally {
    $summary = $trace->finish();
}
```

The observer subscribes to the WordPress `all` hook for this interval only. It inspects the hook name and existing listener registrations without executing the listeners itself or storing arguments. Normal WordPress callbacks continue to run. Keep the interval short. The observer adds overhead and its presence can be detected by other code.

- `dispatches` counts calls into the monitored hook names. The fixed families cover content, revisions, metadata reads and changes, options, cache invalidation, outbound HTTP and mail, and scheduling. Some filters run even if the underlying operation is later cancelled.
- `with_selected` counts dispatches with one or more listeners defined under the selected plugin directories at entry. It does not prove that any listener executed or changed data. Shared libraries, generated code and subsequent additions or removals can affect attribution.
- `unresolved` counts listeners without a reliable source location. An unresolved listener, observer exception or limit makes the trace incomplete. The limits are 20,000 monitored dispatches and 100,000 listener observations. Never infer permission from a trace.

For a browser run, a private harness can start observation immediately before an ability executes and end it on completion. Arrange shutdown cleanup for failed operations and label those traces separately. Do not compare a shutdown trace directly to a successful callback interval. Bootstrap, direct SQL, arbitrary outbound clients and unmonitored hooks need separate controls.

## Check shared option cache entries

The [local option audit](../tools/LocalOptionAudit.php) compares raw cached strings for explicitly selected Avada options with a bounded database read. Run it from a fresh PHP CLI process with the isolated external cache and a trusted, current MySQLi connection. Supply a private list of one to 32 unique Avada, Fusion or AWB option keys. The caller must select them independently. Never accept a list from a web request or print the keys or their values.

```php
$summary = AvadaMcp\Tools\LocalOptionAudit::compare($selectedKeys);
```

The diagnostic reads the existing `alloptions` object and requests fresh data from the cache backend. It performs no eviction or repair. WordPress bootstrap itself can populate a missing cache entry. When possible, compare a clean baseline, a new process after rollback and a control using a separate disposable cache namespace. Independently verify the database and exact post state.

A `matched` result covers only the requested rows at that moment. A `drift` result means one or more cache strings differed from their stored bytes. Missing or non-string entries are unavailable. Incomplete evidence without a detected difference returns `unverified`. No outcome authorizes persistence.

See [the extension compatibility report](testing/EXTENSION-COMPATIBILITY.md) for an observed rollback discrepancy outside the page and metadata cache. Run `php tests/hosted/local-hook-trace.php` for the offline observer contract. The WordPress integration suite checks the option audit against SQL and a simulated shared-cache response.
