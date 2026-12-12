<?php
/**
 * Removes every user's encrypted token when the plugin is deleted.
 *
 * @package SubscriptionAuthForClaude
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_metadata( 'user', 0, 'anthropic_oauth_token', '', true );
