<?php
/**
 * Encryption of the stored token with libsodium, keyed from wp-config.php.
 *
 * @package WordPress\AnthropicAiProvider
 */

namespace WordPress\AnthropicAiProvider\Subscription;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts and decrypts strings. Format: "anthropic1:" . base64( nonce . ciphertext ).
 */
class Crypto {

    const PREFIX = 'anthropic1:';

    /**
     * Derives a 32-byte key from ANTHROPIC_TOKEN_ENCRYPTION_KEY, or from the site's
     * LOGGED_IN_KEY and LOGGED_IN_SALT. Returns '' when no strong secret exists.
     *
     * @return string
     */
    private static function key(): string {
        $secret = '';
        if ( defined( 'ANTHROPIC_TOKEN_ENCRYPTION_KEY' ) && is_string( ANTHROPIC_TOKEN_ENCRYPTION_KEY ) ) {
            $secret = ANTHROPIC_TOKEN_ENCRYPTION_KEY;
        } elseif ( defined( 'LOGGED_IN_KEY' ) && defined( 'LOGGED_IN_SALT' ) ) {
            $secret = LOGGED_IN_KEY . LOGGED_IN_SALT;
        }

        // The default wp-config placeholder is not a secret.
        if ( strlen( $secret ) < 32 || false !== strpos( $secret, 'put your unique phrase here' ) ) {
            return '';
        }

        return hash_hkdf( 'sha256', $secret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'anthropic-oauth-token' );
    }

    /**
     * Whether a strong key is available.
     *
     * @return bool
     */
    public static function isAvailable(): bool {
        return function_exists( 'sodium_crypto_secretbox' ) && '' !== self::key();
    }

    /**
     * Whether a stored value looks encrypted by this class.
     *
     * @param mixed $value Stored value.
     * @return bool
     */
    public static function isEncrypted( $value ): bool {
        return is_string( $value ) && 0 === strpos( $value, self::PREFIX );
    }

    /**
     * Encrypts a string. Returns null when no strong key is available.
     *
     * @param string $plain Plain text.
     * @return string|null
     */
    public static function encrypt( string $plain ): ?string {
        if ( ! self::isAvailable() ) {
            return null;
        }

        $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        $box   = sodium_crypto_secretbox( $plain, $nonce, self::key() );

        return self::PREFIX . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
    }

    /**
     * Decrypts a value made by encrypt(). Returns null when it cannot be read,
     * for example after the wp-config.php secrets changed.
     *
     * @param string $stored Stored value.
     * @return string|null
     */
    public static function decrypt( string $stored ): ?string {
        if ( ! self::isEncrypted( $stored ) || ! self::isAvailable() ) {
            return null;
        }

        $raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
        if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
            return null;
        }

        $nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        $box   = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        $plain = sodium_crypto_secretbox_open( $box, $nonce, self::key() );

        return false === $plain ? null : $plain;
    }
}
