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

## Read the counts

The response always sets `authorized` to false. A status of `review_required` means no enumerated limitation was encountered. A status of `incomplete` means the scan found unclassified hooks or encountered a limitation. Both outcomes require further review.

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

Run `php tests/hosted/extension-hooks.php` to exercise category assignment, dynamic calls, ignored comments and strings, parser failures, redaction, directory and file limits, link refusal and non-execution using isolated local fixtures.
