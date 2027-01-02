<?php
// WP-CLI eval-file evaluates this fixture in its own bootstrap scope.

function integration_check(bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$names = \AvadaMcp\Foundation\AbilityRegistrar::TOOLS;
foreach ($names as $name) {
    $ability = wp_get_ability($name);
    integration_check($ability instanceof WP_Ability, 'Missing ability: ' . $name);
    integration_check(empty($ability->get_meta()['show_in_rest']), 'Unexpected direct REST exposure.');
}

$context = wp_get_ability($names[0]);
wp_set_current_user(0);
integration_check(is_wp_error($context->execute([])), 'Anonymous ability execution must fail.');
wp_set_current_user(get_user_by('login', 'ci-editor')->ID);
integration_check(is_wp_error($context->execute([])), 'Editor ability execution must fail.');
wp_set_current_user(get_user_by('login', 'ci-admin')->ID);
$result = $context->execute([]);
integration_check(!is_wp_error($result) && is_array($result), 'Admin ability execution failed.');
$header = get_file_data(AVADA_MCP_FILE, ['version' => 'Version']);
integration_check($header['version'] !== '' && $header['version'] === $result['mcp_version'], 'Packaged plugin and context versions differ.');
integration_check($result['abilities_available'] && $result['adapter_available'], 'Missing real API or adapter.');
integration_check(!$result['theme']['active'] && !$result['builder']['installed'] && !$result['core']['installed'], 'Non-Avada environment must be reported accurately.');
integration_check(!$result['write_tools_enabled'] && !$result['compatibility_verified'], 'Preview should never claim certified compatibility or write access.');

$listing = wp_get_ability($names[1])->execute(['limit' => 1]);
integration_check(is_array($listing) && !$listing['registry_ready'] && $listing['total'] === 0, 'Missing Builder must yield an empty registry.');
integration_check(is_wp_error(wp_get_ability($names[1])->execute(['limit' => 101])), 'Invalid list limit must fail validation.');
integration_check(is_wp_error(wp_get_ability($names[2])->execute(['element' => 'missing'])), 'Unknown element must return error.');

echo "Real WordPress ability registration, roles, validation and missing dependencies passed.\n";
