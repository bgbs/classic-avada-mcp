#!/usr/bin/env bash
set -euo pipefail
root="$RUNNER_TEMP/avada-wp"
mkdir -p "$root"
wp --path="$root" core download --version="$WP_VERSION"
wp --path="$root" config create --dbname=wordpress --dbuser=root --dbpass=ci-local-only --dbhost=127.0.0.1:3306
wp --path="$root" config set WP_ENVIRONMENT_TYPE local
wp --path="$root" config set WP_DEBUG true --raw
wp --path="$root" config set WP_DEBUG_DISPLAY false --raw
wp --path="$root" core install --url=http://127.0.0.1:8089 --title='Disposable MCP CI' --admin_user=ci-admin --admin_password=ci-local-only-admin --admin_email=admin@example.invalid --skip-email
wp --path="$root" user create ci-editor editor@example.invalid --role=editor --user_pass=ci-local-only-editor
wp --path="$root" plugin install https://github.com/WordPress/mcp-adapter/releases/download/v0.7.4/mcp-adapter.zip --activate
# Exercise the exact allowlisted plugin tree that ships, without a checkout
# autoloader or a legacy implementation silently satisfying dependencies.
package="$(python3 -I tools/package.py --out "$RUNNER_TEMP")"
wp --path="$root" plugin install "$package" --activate
wp --path="$root" plugin list --fields=name,status,version
