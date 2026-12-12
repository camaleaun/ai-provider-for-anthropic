<?php

/**
 * Plugin Name:       AI Provider for Anthropic
 * Plugin URI:        https://github.com/WordPress/ai-provider-for-anthropic
 * Description:       AI Provider for Anthropic for the WordPress AI Client, with optional per-user Claude subscription tokens (personal fork, not affiliated with Anthropic).
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Version:           1.1.0
 * Author:            WordPress AI Team
 * Author URI:        https://make.wordpress.org/ai/
 * License:           GPL-2.0-or-later
 * License URI:       https://spdx.org/licenses/GPL-2.0-or-later.html
 * Text Domain:       ai-provider-for-anthropic
 *
 * @package WordPress\AnthropicAiProvider
 */

declare(strict_types=1);

namespace WordPress\AnthropicAiProvider;

use WordPress\AiClient\AiClient;
use WordPress\AnthropicAiProvider\Provider\AnthropicProvider;

if (!defined('ABSPATH')) {
    return;
}

require_once __DIR__ . '/src/autoload.php';

// Version of this fork. Keep in sync with the "Version:" header above and with
// USER_AGENT_VERSION in src/Authentication/AnthropicApiKeyRequestAuthentication.php.
define('ANTHROPIC_AI_PROVIDER_VERSION', '1.1.0');

Subscription\TokenStorage::register();
Subscription\UserToken::register();
Subscription\RestController::register();
Subscription\ConnectorScreen::register();

/**
 * Registers the AI Provider for Anthropic with the AI Client.
 *
 * @since 1.0.0
 *
 * @return void
 */
function register_provider(): void
{
    if (!class_exists(AiClient::class)) {
        return;
    }

    $registry = AiClient::defaultRegistry();

    if ($registry->hasProvider(AnthropicProvider::class)) {
        return;
    }

    $registry->registerProvider(AnthropicProvider::class);
}

add_action('init', __NAMESPACE__ . '\\register_provider', 5);
