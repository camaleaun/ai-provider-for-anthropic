<?php
/**
 * Per-user storage of the Claude subscription token.
 *
 * Each user keeps their own token in user meta, encrypted (see Crypto). The
 * site-wide key of the Anthropic connector stays for API keys only: a token
 * pasted there is refused, so a subscription is never shared by the whole site.
 *
 * @package WordPress\AnthropicAiProvider
 */

namespace WordPress\AnthropicAiProvider\Subscription;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, writes and protects the per-user token.
 */
class TokenStorage {

    const META        = 'anthropic_oauth_token';
    const SITE_OPTION = 'connectors_ai_anthropic_api_key';

    /**
     * Hooks the checks.
     */
    public static function register(): void {
        add_filter( 'sanitize_option_' . self::SITE_OPTION, array( __CLASS__, 'refuseTokenInSiteKey' ) );
        add_action( 'admin_notices', array( __CLASS__, 'maybeWarn' ) );
    }

    /**
     * Whether a value is a subscription token.
     *
     * @param mixed $value Value.
     * @return bool
     */
    public static function isToken( $value ): bool {
        return is_string( $value ) && 0 === strpos( $value, 'sk-ant-oat' );
    }

    /**
     * Removes whitespace: the terminal wraps long tokens over several lines.
     *
     * @param string $value Pasted value.
     * @return string
     */
    public static function clean( string $value ): string {
        return (string) preg_replace( '/\s+/', '', $value );
    }

    /**
     * Shows only the end of a token, like the Connectors screen does for keys.
     *
     * @param string $token Token.
     * @return string
     */
    public static function mask( string $token ): string {
        return str_repeat( "\u{2022}", 12 ) . substr( $token, -4 );
    }

    /**
     * Reads a user's token. Returns '' when there is none or it cannot be read,
     * for example after the wp-config.php secrets changed.
     *
     * @param int $user_id User ID.
     * @return string
     */
    public static function get( int $user_id ): string {
        if ( $user_id <= 0 ) {
            return '';
        }

        $stored = get_user_meta( $user_id, self::META, true );
        if ( ! is_string( $stored ) || '' === $stored ) {
            return '';
        }

        $plain = Crypto::decrypt( $stored );

        return null === $plain ? '' : $plain;
    }

    /**
     * Saves a user's token, encrypted. Fails when it is not a token or when there
     * is no strong secret to encrypt with (it is never stored in plain text).
     *
     * @param int    $user_id User ID.
     * @param string $token   Token.
     * @return bool
     */
    public static function save( int $user_id, string $token ): bool {
        $clean = self::clean( $token );
        if ( $user_id <= 0 || ! self::isToken( $clean ) ) {
            return false;
        }

        $encrypted = Crypto::encrypt( $clean );
        if ( null === $encrypted ) {
            return false;
        }

        return false !== update_user_meta( $user_id, self::META, $encrypted );
    }

    /**
     * Removes a user's token.
     *
     * @param int $user_id User ID.
     */
    public static function delete( int $user_id ): void {
        delete_user_meta( $user_id, self::META );
    }

    /**
     * The site-wide key is for API keys only: a subscription token pasted there
     * is dropped instead of being shared with every user.
     *
     * @param mixed $value Submitted value.
     * @return mixed
     */
    public static function refuseTokenInSiteKey( $value ) {
        if ( is_string( $value ) && self::isToken( self::clean( $value ) ) ) {
            return '';
        }

        return $value;
    }

    /**
     * Warns on the Connectors screen when a token cannot be stored.
     */
    public static function maybeWarn(): void {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || false === strpos( (string) $screen->id, 'connectors' ) ) {
            return;
        }

        if ( ! Crypto::isAvailable() ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'AI Provider for Anthropic: wp-config.php has no strong secret (LOGGED_IN_KEY and LOGGED_IN_SALT, or ANTHROPIC_TOKEN_ENCRYPTION_KEY), so a subscription token will not be saved.', 'ai-provider-for-anthropic' ) . '</p></div>';
        }
    }
}
