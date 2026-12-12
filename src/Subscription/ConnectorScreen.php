<?php
/**
 * The "Use a Claude subscription | Use an API key" choice on the Anthropic card.
 *
 * The card itself is core's. A small script adds the choice inside it, and shows
 * the setup steps when "Use a Claude subscription" is picked. An API key still
 * goes to the card's site-wide field; a subscription token is sent to this
 * plugin's REST endpoint and kept per user (TokenStorage), then sent as a Bearer
 * token by UserToken.
 *
 * @package WordPress\AnthropicAiProvider
 */

namespace WordPress\AnthropicAiProvider\Subscription;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the script on the Connectors screen.
 */
class ConnectorScreen {

    /**
     * Hooks the script.
     */
    public static function register(): void {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
    }

    /**
     * Loads the script on Settings > Connectors.
     *
     * @param string $hook_suffix Current admin page.
     */
    public static function enqueue( $hook_suffix ): void {
        if ( 'options-connectors.php' !== $hook_suffix ) {
            return;
        }

        // The file's modified time is part of the version, so an edited script is not served from cache.
        $script  = dirname( __DIR__, 2 ) . '/assets/subscription-ui.js';
        $version = ANTHROPIC_AI_PROVIDER_VERSION . '-' . (int) filemtime( $script );

        wp_enqueue_script(
            'anthropic-subscription-ui',
            plugins_url( 'assets/subscription-ui.js', dirname( __DIR__, 2 ) . '/plugin.php' ),
            array(),
            $version,
            true
        );

        $site_key = get_option( TokenStorage::SITE_OPTION, '' );
        $token    = TokenStorage::get( get_current_user_id() );

        wp_localize_script(
            'anthropic-subscription-ui',
            'anthropicSubscription',
            array(
                // The token is the current user's own; the key is the site's.
                'hasToken'        => '' !== $token,
                'masked'          => '' !== $token ? TokenStorage::mask( $token ) : '',
                'hasKey'          => is_string( $site_key ) && '' !== $site_key,
                'restUrl'         => rest_url( RestController::ROUTE_NAMESPACE . '/token' ),
                'nonce'           => wp_create_nonce( 'wp_rest' ),
                'statusSaved'     => __( 'Saved for your user:', 'ai-provider-for-anthropic' ),
                'removeLabel'     => __( 'Remove token', 'ai-provider-for-anthropic' ),
                'saving'          => __( 'Saving...', 'ai-provider-for-anthropic' ),
                'savedOk'         => __( 'Token saved for your user.', 'ai-provider-for-anthropic' ),
                'savedUnverified' => __( 'Token saved. Anthropic could not be reached to check it.', 'ai-provider-for-anthropic' ),
                'removed'         => __( 'Token removed.', 'ai-provider-for-anthropic' ),
                'failed'          => __( 'Could not save the token.', 'ai-provider-for-anthropic' ),
                'emptyToken'      => __( 'Paste the token first.', 'ai-provider-for-anthropic' ),
                'useSubscription' => __( 'Use a Claude subscription', 'ai-provider-for-anthropic' ),
                'useApiKey'       => __( 'Use an API key', 'ai-provider-for-anthropic' ),
                'noteSubscription' => __( 'The OAuth token is valid for one year. Usage counts toward your Claude subscription.', 'ai-provider-for-anthropic' ),
                'noteApiBefore'   => __( 'Usage is billed through your Anthropic account. Create a key in the', 'ai-provider-for-anthropic' ),
                'consoleLabel'    => __( 'Claude Console', 'ai-provider-for-anthropic' ),
                'consoleUrl'      => 'https://platform.claude.com/settings/keys',
                'noteApiAfter'    => __( ', then paste it below.', 'ai-provider-for-anthropic' ),
                'install'         => __( 'Install', 'ai-provider-for-anthropic' ),
                'installUrl'      => 'https://code.claude.com/docs/en/setup',
                'installAfter'    => __( ', if you don’t have it yet.', 'ai-provider-for-anthropic' ),
                'run'             => __( 'Run this in a terminal, then sign in with your Claude account:', 'ai-provider-for-anthropic' ),
                'command'         => 'claude setup-token',
                'copy'            => __( 'Copy', 'ai-provider-for-anthropic' ),
                'copied'          => __( 'Copied', 'ai-provider-for-anthropic' ),
                'paste'           => __( 'Paste the token below.', 'ai-provider-for-anthropic' ),
                'oauthLabel'      => __( 'OAuth token', 'ai-provider-for-anthropic' ),
                'oauthHint'       => __( 'Paste OAuth token', 'ai-provider-for-anthropic' ),
            )
        );
    }
}
