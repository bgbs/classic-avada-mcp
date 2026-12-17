# Lossless shortcode engine — first milestone

The new internal LosslessDocument parser partitions source into byte-addressed raw, escaped and shortcode tokens. It retains source bytes rather than trying to reconstruct them from normalized attributes. Balanced pairs and parent links describe the shortcode hierarchy. Unknown tags are preserved, and descendants of unknown enclosing tags cannot be edited.

The old parser/serializer remain in the inactive legacy source path. This new engine is deliberately not exposed as a write-capable MCP tool yet. It makes no database writes, invokes no shortcodes, and has no WordPress dependency.

## API and safeguards

- parse(source, editableTagsToAttributes, knownStandaloneTags) accepts explicit tag/attribute allowlists. No prefix automatically confers write permission.
- serialize() reconstructs the original byte partition without whitespace, quote or encoding normalization.
- tokens() returns source-order spans with original bytes, parent and pair indexes. Offsets are bytes, not characters.
- diagnostics() reports malformed or uncertain syntax; the engine refuses previews if diagnostics exist.
- preview_attributes(expectedSha256, edits) replaces only existing allowed attribute values, in a single immutable batch. It rejects stale hashes, duplicates, overlapping ranges, positional or duplicate source attributes, unsupported encodings and edits in unknown wrappers. It reparses the result before returning it.
- No insertion, deletion, relocation, arbitrary inner content editing, publishing or persistence yet.

The scanner treats HTML tag attributes, comments and script/style/pre/code/textarea contents as opaque. Simple escaped shortcodes, explicit self-closing syntax, unknown tags and nested same-tag pairs are preserved. Unknown bare tags, complex escaped pairs, quoted brackets, malformed markup and crossed/unbalanced pairs conservatively block editing. WordPress's own shortcode grammar has context-specific behavior; this is not a substitute for licensed builder validation.

## Test fixtures and next gates

Run php tests/lossless.php. Synthetic fixtures cover exact byte reconstruction (including CRLF, UTF-8, mixed HTML and text), source span coverage, unknown wrappers, nested tags, quoted/unquoted values, escaped and malformed syntax, read-only previews, duplicate edits and stale source hashes.

Next: compare token semantics with the actual licensed Builder and Core registries and representative page exports; improve contextual parsing, explicitly validate allowed attributes/values, and implement safe tree-level structural edits, revisions and concurrency checks. Never persist previews until those gates pass.
