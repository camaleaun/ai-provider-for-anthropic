<?php
/**
 * REST endpoint the Connectors card uses to save or remove the current user's token.
 *
 * @package WordPress\AnthropicAiProvider
 */

namespace WordPress\AnthropicAiProvider\Subscription;

defined( 'ABSPATH' ) || exit;

/**
 * POST saves (after checking it with Anthropic), DELETE removes.
 */
class RestController {

    const ROUTE_NAMESPACE = 'anthropic-provider/v1';

    /**
     * Hooks the routes.
     */
    public static function register(): void {
        add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
    }

    /**
     * Registers /anthropic-provider/v1/token.
     */
    public static function routes(): void {
        register_rest_route(
            self::ROUTE_NAMESPACE,
            '/token',
            array(
                array(
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => array( __CLASS__, 'save' ),
                    'permission_callback' => array( __CLASS__, 'can' ),
                    'args'                => array(
                        'token' => array(
                            'type'     => 'string',
                            'required' => true,
                        ),
                    ),
                ),
                array(
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => array( __CLASS__, 'remove' ),
                    'permission_callback' => array( __CLASS__, 'can' ),
                ),
            )
        );
    }

    /**
     * Same people as the Connectors screen itself, each acting only on their own token.
     *
     * @return bool
     */
    public static function can(): bool {
        return is_user_logged_in() && current_user_can( 'manage_options' );
    }

    /**
     * Saves the current user's token.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public static function save( $request ) {
        $token = TokenStorage::clean( (string) $request->get_param( 'token' ) );

        if ( ! TokenStorage::isToken( $token ) ) {
            return new \WP_Error( 'anthropic_bad_token', __( 'Enter a token from claude setup-token (it starts with sk-ant-oat).', 'ai-provider-for-anthropic' ), array( 'status' => 400 ) );
        }

        if ( ! Crypto::isAvailable() ) {
            return new \WP_Error( 'anthropic_no_secret', __( 'wp-config.php has no strong secret, so the token cannot be stored.', 'ai-provider-for-anthropic' ), array( 'status' => 500 ) );
        }

        $check = UserToken::verify( $token );
        if ( 'rejected' === $check ) {
            return new \WP_Error( 'anthropic_rejected', __( 'Anthropic rejected this token. Run claude setup-token again.', 'ai-provider-for-anthropic' ), array( 'status' => 400 ) );
        }

        if ( ! TokenStorage::save( get_current_user_id(), $token ) ) {
            return new \WP_Error( 'anthropic_not_saved', __( 'Could not save the token.', 'ai-provider-for-anthropic' ), array( 'status' => 500 ) );
        }

        return rest_ensure_response(
            array(
                'saved'    => true,
                'masked'   => TokenStorage::mask( $token ),
                'verified' => 'valid' === $check,
            )
        );
    }

    /**
     * Removes the current user's token.
     *
     * @return \WP_REST_Response
     */
    public static function remove() {
        TokenStorage::delete( get_current_user_id() );

        return rest_ensure_response( array( 'saved' => false ) );
    }
}
