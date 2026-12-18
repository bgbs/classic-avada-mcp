#!/usr/bin/env bash
set -euo pipefail
root="$RUNNER_TEMP/avada-wp"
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
wp --path="$root" eval 'if ( get_option("fusion_options") !== ["responsive"=>"1","mobile_zoom"=>"on","site_width"=>"1200px","unrelated_fixture"=>"keep"] ) { throw new RuntimeException("HTTP preview mutated actual option storage."); }'
