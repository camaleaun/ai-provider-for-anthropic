<?php
/**
 * Gives each user their own subscription token.
 *
 * The provider sends a token (sk-ant-oat...) as `Authorization: Bearer` (see
 * AnthropicApiKeyRequestAuthentication). Here the token is chosen per user.
 *
 * The token is per user: it is handed to the AI client only for its owner, and a
 * request that carries a token that is not the current user's is blocked.
 *
 * @package WordPress\AnthropicAiProvider
 */

namespace WordPress\AnthropicAiProvider\Subscription;

defined( 'ABSPATH' ) || exit;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AnthropicAiProvider\Authentication\AnthropicApiKeyRequestAuthentication;


/**
 * Per-user token selection and the guard.
 */
class UserToken {

    const HOST       = 'api.anthropic.com';
    const PROVIDER   = 'anthropic';

    /**
     * Whether we replaced the site's key with a user's token on this request.
     *
     * @var bool
     */
    private static $applied = false;

    /**
     * Token that verify() is checking right now. It is not stored yet, so guard() lets it through.
     *
     * @var string
     */
    private static $verifying = '';

    /**
     * Hooks the request filters.
     */
    public static function register(): void {
        add_filter( 'pre_http_request', array( __CLASS__, 'guard' ), 10, 3 );
        
        // After core passes the site's API key to the AI client (init, priority 20).
        add_action( 'init', array( __CLASS__, 'applyForCurrentUser' ), 21 );
        add_action( 'set_current_user', array( __CLASS__, 'applyForCurrentUser' ) );

        // The AI plugin only looks for API keys; a user's token is a credential too.
        add_filter( 'wpai_has_ai_credentials', array( __CLASS__, 'hasCredentials' ) );
    }

    /**
     * Tells the AI plugin that the current user has credentials when they saved a token.
     *
     * @param bool $has_credentials What the AI plugin found.
     * @return bool
     */
    public static function hasCredentials( $has_credentials ): bool {
        return $has_credentials || '' !== TokenStorage::get( get_current_user_id() );
    }

    /**
     * Gives the AI client's Anthropic provider the current user's token, if they
     * have one. Without one, the site's API key (if any) stays in place.
     */
    public static function applyForCurrentUser(): void {
        if ( ! did_action( 'init' ) || ! class_exists( AiClient::class ) ) {
            return;
        }

        $token = TokenStorage::get( get_current_user_id() );

        try {
            $registry = AiClient::defaultRegistry();
            if ( ! $registry->hasProvider( self::PROVIDER ) ) {
                return;
            }

            if ( '' !== $token ) {
                // Use the provider-specific authenticator so subscription tokens
                // receive Anthropic's Bearer auth and OAuth beta headers.
                $registry->setProviderRequestAuthentication( self::PROVIDER, new AnthropicApiKeyRequestAuthentication( $token ) );
                self::$applied = true;
            } elseif ( self::$applied ) {
                // The user changed to someone without a token: put the site's key back.
                self::$applied = false;
                if ( function_exists( '_wp_connectors_pass_default_keys_to_ai_client' ) ) {
                    _wp_connectors_pass_default_keys_to_ai_client();
                }
            }
        } catch ( \Exception $e ) {
            wp_trigger_error( __METHOD__, $e->getMessage() );
        }
    }

    /**
     * The Bearer token of a request to Anthropic, when it is a subscription token.
     *
     * @param array  $args Request args.
     * @param string $url  URL.
     * @return string Token, or '' when the request carries none.
     */
    private static function bearerToken( array $args, string $url ): string {
        if ( self::HOST !== wp_parse_url( $url, PHP_URL_HOST ) || empty( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
            return '';
        }

        foreach ( $args['headers'] as $name => $value ) {
            if ( 0 === strcasecmp( (string) $name, 'authorization' ) && is_string( $value ) && 0 === stripos( $value, 'Bearer ' ) ) {
                $token = trim( substr( $value, 7 ) );
                return TokenStorage::isToken( $token ) ? $token : '';
            }
        }

        return '';
    }

    /**
     * Blocks a request whose token is not the current user's own.
     *
     * @param false|array|\WP_Error $pre  Preempted response.
     * @param array                $args Request args.
     * @param string               $url  URL.
     * @return false|array|\WP_Error
     */
    public static function guard( $pre, $args, $url ) {
        if ( false !== $pre || ! is_array( $args ) ) {
            return $pre;
        }

        $token = self::bearerToken( $args, (string) $url );
        if ( '' === $token ) {
            return $pre;
        }

        if ( '' !== self::$verifying && hash_equals( self::$verifying, $token ) ) {
            return $pre;
        }

        $own = TokenStorage::get( get_current_user_id() );
        if ( '' === $own || ! hash_equals( $own, $token ) ) {
            return new \WP_Error( 'anthropic_forbidden', __( 'This Claude subscription token belongs to another user.', 'ai-provider-for-anthropic' ) );
        }

        return $pre;
    }

    /**
     * Checks a token with Anthropic by listing one model (it costs no tokens).
     *
     * @param string $token Token.
     * @return string 'valid', 'rejected' (401) or 'unknown' (anything else, such as no network).
     */
    public static function verify( string $token ): string {
        $url     = 'https://' . self::HOST . '/v1/models?limit=1';
        $request = ( new AnthropicApiKeyRequestAuthentication( $token ) )->authenticateRequest( new Request( HttpMethodEnum::GET(), $url ) );
        $headers = array();
        foreach ( $request->getHeaders() as $name => $values ) {
            $headers[ $name ] = implode( ',', (array) $values );
        }

        self::$verifying = $token;
        try {
            $response = wp_remote_get(
                $url,
                array(
                    'headers' => $headers,
                    'timeout' => 15,
                )
            );
        } finally {
            self::$verifying = '';
        }

        if ( is_wp_error( $response ) ) {
            return 'unknown';
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( 200 === $code ) {
            return 'valid';
        }

        return 401 === $code ? 'rejected' : 'unknown';
    }
}
