<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 🔐 SEOMu SECRETS HELPER (AES-256-GCM Encryption-at-Rest)
 * -----------------------------------------------------------------------------
 * 1. Format DB: enc:v1:<base64(iv[12] + tag[16] + ciphertext)>
 * 2. Kunci diturunkan dari AUTH_KEY & SECURE_AUTH_KEY di wp-config.php.
 * 3. Idempotent: mencegah double-encrypt bila callback dipanggil ulang.
 * 4. Backward-compatible: plaintext lama tetap terbaca normal.
 * 5. Fail-closed: ciphertext rusak/salah salt mengembalikan string kosong.
 * -----------------------------------------------------------------------------
 */

if ( ! defined( 'SEOMU_SECRET_PREFIX' ) ) {
    define( 'SEOMU_SECRET_PREFIX', 'enc:v1:' );
}

if ( ! function_exists( 'seomu_get_encryption_key' ) ) {
    function seomu_get_encryption_key() {
        $auth   = defined( 'AUTH_KEY' ) ? AUTH_KEY : '';
        $secure = defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '';

        if ( $auth === '' && $secure === '' && function_exists( 'wp_salt' ) ) {
            $auth   = wp_salt( 'auth' );
            $secure = wp_salt( 'secure_auth' );
        }

        if ( $auth === '' && $secure === '' ) {
            return '';
        }

        return hash( 'sha256', $auth . '|' . $secure . '|seomu-secrets', true );
    }
}

if ( ! function_exists( 'seomu_encrypt_secret' ) ) {
    function seomu_encrypt_secret( $plain ) {
        $plain = (string) $plain;
        if ( $plain === '' ) return '';

        // Idempotent: jangan enkripsi ulang nilai yang sudah terenkripsi
        if ( strpos( $plain, SEOMU_SECRET_PREFIX ) === 0 ) {
            return $plain;
        }

        if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'random_bytes' ) ) {
            return $plain;
        }

        $key = seomu_get_encryption_key();
        if ( $key === '' ) {
            return $plain;
        }

        try {
            $iv = random_bytes( 12 );
        } catch ( Throwable $e ) {
            return $plain;
        }

        $tag = '';
        $ciphertext = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
        if ( $ciphertext === false || strlen( $tag ) !== 16 ) {
            return $plain;
        }

        return SEOMU_SECRET_PREFIX . base64_encode( $iv . $tag . $ciphertext );
    }
}

if ( ! function_exists( 'seomu_decrypt_secret' ) ) {
    function seomu_decrypt_secret( $stored ) {
        $stored = (string) $stored;
        if ( $stored === '' ) return '';

        // Backward-compatibility: data lama sebelum enkripsi tetap terbaca
        if ( strpos( $stored, SEOMU_SECRET_PREFIX ) !== 0 ) {
            return $stored;
        }

        if ( ! function_exists( 'openssl_decrypt' ) ) {
            return '';
        }

        $key = seomu_get_encryption_key();
        if ( $key === '' ) {
            return '';
        }

        $raw = base64_decode( substr( $stored, strlen( SEOMU_SECRET_PREFIX ) ), true );
        if ( $raw === false || strlen( $raw ) < 28 ) {
            return '';
        }

        $iv         = substr( $raw, 0, 12 );
        $tag        = substr( $raw, 12, 16 );
        $ciphertext = substr( $raw, 28 );

        $plain = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
        return ( $plain === false ) ? '' : $plain;
    }
}

if ( ! function_exists( 'seomu_get_secret' ) ) {
    function seomu_get_secret( $option_name ) {
        return seomu_decrypt_secret( get_option( $option_name, '' ) );
    }
}

if ( ! function_exists( 'seomu_has_secret' ) ) {
    function seomu_has_secret( $option_name ) {
        $val = (string) get_option( $option_name, '' );
        return $val !== '';
    }
}

if ( ! function_exists( 'seomu_sanitize_secret_option' ) ) {
    function seomu_sanitize_secret_option( $value, $option_name ) {
        $raw = is_string( $value ) ? trim( $value ) : '';

        // Input kosong di form = pertahankan secret lama di DB
        if ( $raw === '' ) {
            $existing = (string) get_option( $option_name, '' );
            return $existing !== '' ? seomu_encrypt_secret( $existing ) : '';
        }

        return seomu_encrypt_secret( $raw );
    }
}
