#!/usr/bin/env bash
set -euo pipefail
root="$RUNNER_TEMP/avada-wp"
# This random generation is outside the disposable web root and database.
export MCP_CI_GENERATION_FILE="$RUNNER_TEMP/classic-avada-ci-generation"
python3 -I tests/integration/editor-generation.py init "$MCP_CI_GENERATION_FILE"
wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/abilities.php"
export MCP_ADMIN_PASSWORD="$(wp --path="$root" user application-password create ci-admin integration-admin --porcelain)"
export MCP_EDITOR_PASSWORD="$(wp --path="$root" user application-password create ci-editor integration-editor --porcelain)"
echo "::add-mask::$MCP_ADMIN_PASSWORD"
echo "::add-mask::$MCP_EDITOR_PASSWORD"
php -S 127.0.0.1:8089 -t "$root" > "$RUNNER_TEMP/avada-http.log" 2>&1 &
server=$!
trap 'kill "$server" 2>/dev/null || true' EXIT
for i in $(seq 1 30); do
    if curl -fsS "http://127.0.0.1:8089/?rest_route=/" >/dev/null; then break; fi
    sleep 1
done
python3 -I tests/integration/mcp_http_test.py

# Exercise preview implementations against real WP posts and metadata with a
# synthetic, explicitly non-vendor registry in this disposable environment.
wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/preview-fixture.php"

wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/specialized-fixture.php"

# Install the synthetic design schema only in this disposable CI environment.
# Run through the real Abilities API and HTTP adapter, not just direct PHP.
mkdir -p "$root/wp-content/mu-plugins"
cp "$GITHUB_WORKSPACE/tests/integration/design-runtime-fixture.php" "$root/wp-content/mu-plugins/classic-avada-ci-design.php"
wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/design-ability.php"
export MCP_REGISTRY_PAGE_ID="$(wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/registry-page-fixture.php")"
before_pages="$(wp --path="$root" post list --post_type=page --post_status=any --format=count)"
MCP_DESIGN_FIXTURE=1 python3 -I tests/integration/mcp_http_test.py
after_pages="$(wp --path="$root" post list --post_type=page --post_status=any --format=count)"
test "$before_pages" = "$after_pages"
echo "Actual page count unchanged by draft previews."
MCP_VERIFY_REGISTRY_PAGE=1 wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/registry-page-fixture.php"
wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/page-read-guard.php"
wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/local-extension-audit.php"
wp --path="$root" eval 'if ( get_option("fusion_options") !== ["responsive"=>"1","mobile_zoom"=>"on","site_width"=>"1200px","unrelated_fixture"=>"keep"] ) { throw new RuntimeException("HTTP preview mutated actual option storage."); }'


# Default read-only behavior was tested above. Opt in ONLY on this disposable
# loopback WordPress installation, never in the licensed staging environment.
MCP_DRAFT_MODE=disabled wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/draft-write-fixture.php"
cp "$GITHUB_WORKSPACE/tests/integration/local-draft-opt-in.php" "$root/wp-content/mu-plugins/classic-avada-ci-draft-scope.php"
MCP_LOCAL_DRAFT_TEST=1 python3 -I tests/integration/mcp_http_test.py
MCP_DRAFT_MODE=direct wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/draft-write-fixture.php"
# Two independent PHP processes contend for the same canonical plan.
MCP_DRAFT_MODE=race wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/draft-write-fixture.php" > "$RUNNER_TEMP/draft-race-a.json" &
race_a=$!
MCP_DRAFT_MODE=race wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/draft-write-fixture.php" > "$RUNNER_TEMP/draft-race-b.json" &
race_b=$!
wait "$race_a"
wait "$race_b"
python3 -I - "$RUNNER_TEMP/draft-race-a.json" "$RUNNER_TEMP/draft-race-b.json" <<'PY'
import json, sys
results = [json.load(open(p)) for p in sys.argv[1:]]
assert sorted(r["status"] for r in results) == ["created", "duplicate_refused"], results
print("Concurrent local draft attempts acquired exactly one durable reservation.")
PY
wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/draft-storage-verify.php"
MCP_VERIFY_REGISTRY_PAGE=1 wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/registry-page-fixture.php"
# Repository-only existing draft update experiment. It never registers an
# MCP ability and is excluded from the distributable plugin.
edit_fixture="$GITHUB_WORKSPACE/tests/integration/existing-draft-edit.php"
export MCP_CI_EDIT_ID="$(MCP_CI_EDIT_MODE=setup wp --path="$root" eval-file "$edit_fixture")"
MCP_CI_EDIT_MODE=checks wp --path="$root" eval-file "$edit_fixture"
wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/structural-draft-edit.php"
umask 077
export MCP_CI_EDIT_PROOF="$RUNNER_TEMP/ci-existing-edit-proof.json"
MCP_CI_EDIT_MODE=race_preview wp --path="$root" eval-file "$edit_fixture" > "$MCP_CI_EDIT_PROOF"
MCP_CI_EDIT_MODE=race_apply wp --path="$root" eval-file "$edit_fixture" > "$RUNNER_TEMP/edit-race-a.json" &
edit_a=$!
MCP_CI_EDIT_MODE=race_apply wp --path="$root" eval-file "$edit_fixture" > "$RUNNER_TEMP/edit-race-b.json" &
edit_b=$!
wait "$edit_a"
wait "$edit_b"
python3 -I - "$RUNNER_TEMP/edit-race-a.json" "$RUNNER_TEMP/edit-race-b.json" <<'PY'
import json, sys
results = [json.load(open(p)) for p in sys.argv[1:]]
assert sorted(r["status"] for r in results) == ["refused", "updated"], results
assert next(r for r in results if r["status"] == "refused")["reason"] == "stale_snapshot", results
print("Two concurrent existing-draft update attempts: one verified update, one stale snapshot refusal.")
PY
MCP_CI_EDIT_MODE=race_verify wp --path="$root" eval-file "$edit_fixture"
rm "$MCP_CI_EDIT_PROOF" "$RUNNER_TEMP/edit-race-a.json" "$RUNNER_TEMP/edit-race-b.json"
unset MCP_CI_EDIT_ID MCP_CI_EDIT_PROOF
# A separate owned synthetic draft models editor-open tokens. Each autosave
# path runs in a fresh CLI process because core defines DOING_AUTOSAVE.
export MCP_CI_EDITOR_ID="$(MCP_CI_EDIT_VARIANT=editor MCP_CI_EDIT_MODE=setup wp --path="$root" eval-file "$edit_fixture")"
for mode in manual classic_parent classic_revision rest_parent rest_revision cleanup; do
    MCP_CI_EDITOR_MODE="$mode" wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/versioned-editor-session.php"
done
unset MCP_CI_EDITOR_ID
# Mixed native/MCP contention and restore-generation protocol on a separate
# fixture. The file lock and row-lock barriers coordinate real CLI processes.
integrity="$GITHUB_WORKSPACE/tests/integration/editor-integrity.php"
export MCP_CI_INTEGRITY_ID="$(MCP_CI_EDIT_VARIANT=mixed MCP_CI_EDIT_MODE=setup wp --path="$root" eval-file "$edit_fixture")"
export MCP_CI_INTEGRITY_DIR="$(mktemp -d "$RUNNER_TEMP/ci-integrity-XXXXXX")"
for leader in mcp native; do
    if [ "$leader" = mcp ]; then follower=native; else follower=mcp; fi
    rm -f "$MCP_CI_INTEGRITY_DIR"/{leader_locked,follower_attempt,follower_done}
    MCP_CI_INTEGRITY_MODE=prepare wp --path="$root" eval-file "$integrity" > "$MCP_CI_INTEGRITY_DIR/proof.json"
    MCP_CI_INTEGRITY_MODE=worker MCP_CI_RACE_KIND="$leader" MCP_CI_RACE_ROLE=leader wp --path="$root" eval-file "$integrity" > "$MCP_CI_INTEGRITY_DIR/leader.json" &
    leader_pid=$!
    MCP_CI_INTEGRITY_MODE=worker MCP_CI_RACE_KIND="$follower" MCP_CI_RACE_ROLE=follower wp --path="$root" eval-file "$integrity" > "$MCP_CI_INTEGRITY_DIR/follower.json" &
    follower_pid=$!
    wait "$leader_pid"
    wait "$follower_pid"
    python3 -I - "$leader" "$MCP_CI_INTEGRITY_DIR" <<'PY'
import json, pathlib, sys
leader, directory = sys.argv[1], pathlib.Path(sys.argv[2])
a = json.loads((directory / "leader.json").read_text())
b = json.loads((directory / "follower.json").read_text())
assert a["status"] == ("updated" if leader == "mcp" else "saved"), a
assert (b["status"], b["reason"]) in (
    [("conflict", "editor_version_conflict")] if leader == "mcp"
    else [("refused", "editor_lock_present"), ("refused", "stale_snapshot")]
), b
print("Mixed concurrent race:", leader, "committed first; other writer refused.")
PY
    MCP_CI_INTEGRITY_MODE=race_verify MCP_CI_RACE_LEADER="$leader" wp --path="$root" eval-file "$integrity"
done
MCP_CI_INTEGRITY_MODE=prepare wp --path="$root" eval-file "$integrity" > "$MCP_CI_INTEGRITY_DIR/proof.json"
mv "$MCP_CI_GENERATION_FILE" "$MCP_CI_GENERATION_FILE.disabled"
MCP_CI_INTEGRITY_MODE=missing_generation wp --path="$root" eval-file "$integrity"
mv "$MCP_CI_GENERATION_FILE.disabled" "$MCP_CI_GENERATION_FILE"
python3 -I tests/integration/editor-generation.py rotate "$MCP_CI_GENERATION_FILE"
MCP_CI_INTEGRITY_MODE=generation wp --path="$root" eval-file "$integrity"
MCP_CI_INTEGRITY_MODE=cleanup wp --path="$root" eval-file "$integrity"
rm -rf "$MCP_CI_INTEGRITY_DIR"
unset MCP_CI_INTEGRITY_DIR MCP_CI_INTEGRITY_ID
# Install a test-only HTTP adapter AFTER CLI tests. Its fixture ID and
# private generation are scoped to the new loopback PHP server process.
kill "$server" 2>/dev/null || true
wait "$server" 2>/dev/null || true
export MCP_CI_HTTP_EDITOR_ID="$(MCP_CI_EDIT_VARIANT=integrity MCP_CI_EDIT_MODE=setup wp --path="$root" eval-file "$edit_fixture")"
cp "$GITHUB_WORKSPACE/tests/integration/editor-http-fixture.php" "$root/wp-content/mu-plugins/classic-avada-ci-editor-http.php"
php -S 127.0.0.1:8089 -t "$root" > "$RUNNER_TEMP/avada-editor-http.log" 2>&1 &
server=$!
for i in $(seq 1 30); do
    if curl -fsS "http://127.0.0.1:8089/?rest_route=/" >/dev/null; then break; fi
    sleep 1
done
python3 -I tests/integration/editor-http-test.py
node tests/integration/editor-conflict-client-test.mjs
node tests/integration/editor-transition-client-test.mjs
# Browser assets are copied only to the disposable loopback fixture and
# removed before the test adapter is removed. No distributed UI changes.
browser_root="$root/wp-content/classic-avada-ci-browser"
mkdir -p "$browser_root"
cp tests/integration/editor-browser-fixture.html "$browser_root/index.html"
cp tests/integration/editor-browser-live.html "$browser_root/live.html"
cp tests/integration/editor-browser-bridge.mjs "$browser_root/editor-browser-bridge.js"
cp tests/integration/editor-transition-client.mjs "$browser_root/editor-transition-client.js"
"$RUNNER_TEMP/avada-browser-venv/bin/python" -I tests/integration/editor-browser-test.py
rm -rf "$browser_root"
rm "$root/wp-content/mu-plugins/classic-avada-ci-editor-http.php"
MCP_CI_INTEGRITY_ID="$MCP_CI_HTTP_EDITOR_ID" MCP_CI_INTEGRITY_MODE=cleanup wp --path="$root" eval-file "$integrity"
unset MCP_CI_HTTP_EDITOR_ID
MCP_VERIFY_REGISTRY_PAGE=1 wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/registry-page-fixture.php"
rm "$root/wp-content/mu-plugins/classic-avada-ci-draft-scope.php"
MCP_DRAFT_MODE=disabled wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/draft-write-fixture.php"


# Hosted grant controls in the SAME disposable CI database, with an invented
# .invalid origin and minimal synthetic theme metadata. No external requests.
kill "$server" 2>/dev/null || true
mkdir -p "$root/wp-content/themes/Avada"
printf '/*\nTheme Name: CI Synthetic Avada-shaped Theme\nVersion: 7.17.3\n*/\n' > "$root/wp-content/themes/Avada/style.css"
printf '<?php // Synthetic theme placeholder only.\n' > "$root/wp-content/themes/Avada/index.php"
wp --path="$root" option update home https://staging.example.invalid
wp --path="$root" option update siteurl https://staging.example.invalid
wp --path="$root" config set WP_ENVIRONMENT_TYPE staging
cp "$GITHUB_WORKSPACE/tests/integration/staging-grant-fixture.php" "$root/wp-content/mu-plugins/classic-avada-ci-stage-grant.php"
stage_fixture="$GITHUB_WORKSPACE/tests/integration/staging-draft-fixture.php"
for variant in success publish_guard content_guard; do
    grant_file="$RUNNER_TEMP/stage-grant-$variant.json"
    MCP_CI_STAGE_VARIANT="$variant" wp --path="$root" eval-file "$stage_fixture" > "$grant_file"
    if [ "$variant" = success ]; then
        for mode in expired too_long stale_backup future_backup wrong_site wrong_origin bad_signature dual wrong_runtime; do
            MCP_CI_STAGE_GRANT_FILE="$grant_file" MCP_CI_STAGE_GRANT_MODE="$mode" MCP_CI_STAGE_TEST=closed wp --path="$root" eval-file "$stage_fixture"
        done
        for mode in wrong_user role_denied filtered_origin; do
            MCP_CI_STAGE_GRANT_FILE="$grant_file" MCP_CI_STAGE_GRANT_MODE="$mode" MCP_CI_STAGE_TEST=denied wp --path="$root" eval-file "$stage_fixture"
        done
        wp --path="$root" config set WP_ENVIRONMENT_TYPE production
        MCP_CI_STAGE_GRANT_FILE="$grant_file" MCP_CI_STAGE_TEST=closed wp --path="$root" eval-file "$stage_fixture"
        wp --path="$root" config set WP_ENVIRONMENT_TYPE staging
    fi
    MCP_CI_STAGE_GRANT_FILE="$grant_file" MCP_CI_STAGE_VARIANT="$variant" MCP_CI_STAGE_TEST=execute wp --path="$root" eval-file "$stage_fixture"
    rm "$grant_file"
done
rm "$root/wp-content/mu-plugins/classic-avada-ci-stage-grant.php"
wp --path="$root" option update home http://127.0.0.1:8089
wp --path="$root" option update siteurl http://127.0.0.1:8089
wp --path="$root" config set WP_ENVIRONMENT_TYPE local
MCP_DRAFT_MODE=disabled wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/draft-write-fixture.php"
MCP_VERIFY_REGISTRY_PAGE=1 wp --path="$root" eval-file "$GITHUB_WORKSPACE/tests/integration/registry-page-fixture.php"
echo "Default writer restored to closed; original fixture page and metadata unchanged."
