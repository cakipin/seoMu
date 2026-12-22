<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * ⚡ SEOMu AUTO WEBP CONVERTER
 * -----------------------------------------------------------------------------
 * 1. Konversi otomatis JPG/PNG -> WebP saat upload (prio 20, setelah Watermark).
 * 2. Menjaga transparansi alpha PNG/palette PNG.
 * 3. Menghapus file JPG/PNG asli hanya jika file .webp sukses & non-empty.
 * 4. Mengatur sub-sizes/thumbnail WordPress ikut output WebP via filter inti.
 * -----------------------------------------------------------------------------
 */

if ( ! function_exists( 'seomu_get_webp_quality' ) ) {
    function seomu_get_webp_quality() {
        $q = intval( get_option( 'seomu_webp_quality', 82 ) );
        if ( $q <= 0 ) $q = 82;
        return max( 10, min( 100, $q ) );
    }
}

/**
 * Konversi file gambar JPG/PNG lokal ke WebP.
 * Mengembalikan path file .webp baru jika sukses, atau false jika gagal.
 */
if ( ! function_exists( 'seomu_convert_file_to_webp' ) ) {
    function seomu_convert_file_to_webp( $source_path, $mime, $quality = 82 ) {
        if ( ! function_exists( 'imagewebp' ) || ! file_exists( $source_path ) ) {
            return false;
        }

        if ( $mime === 'image/jpeg' ) {
            if ( ! function_exists( 'imagecreatefromjpeg' ) ) return false;
            $image = @imagecreatefromjpeg( $source_path );
        } elseif ( $mime === 'image/png' ) {
            if ( ! function_exists( 'imagecreatefrompng' ) ) return false;
            $image = @imagecreatefrompng( $source_path );
            if ( $image ) {
                if ( function_exists( 'imagepalettetotruecolor' ) ) {
                    @imagepalettetotruecolor( $image );
                }
                imagealphablending( $image, true );
                imagesavealpha( $image, true );
            }
        } else {
            return false;
        }

        if ( ! $image ) return false;

        $dir       = dirname( $source_path );
        $base_name = pathinfo( $source_path, PATHINFO_FILENAME );
        $webp_name = function_exists( 'wp_unique_filename' )
            ? wp_unique_filename( $dir, $base_name . '.webp' )
            : ( $base_name . '.webp' );
        $webp_path = rtrim( $dir, '/\\' ) . DIRECTORY_SEPARATOR . $webp_name;

        $quality = max( 10, min( 100, intval( $quality ) ) );
        $saved   = @imagewebp( $image, $webp_path, $quality );

        if ( ! $saved || ! file_exists( $webp_path ) || filesize( $webp_path ) <= 0 ) {
            if ( file_exists( $webp_path ) ) @unlink( $webp_path );
            return false;
        }

        return $webp_path;
    }
}

// 1. HOOK UPLOAD (Priority 20 — berjalan SETELAH Image Rename & Watermark)
add_filter( 'wp_handle_upload', 'seomu_handle_upload_webp', 20 );

function seomu_handle_upload_webp( $upload ) {
    if ( ! empty( $upload['error'] ) ) return $upload;
    if ( ! get_option( 'seomu_enable_webp' ) ) return $upload;
    if ( ! function_exists( 'imagewebp' ) ) return $upload;

    $mime = isset( $upload['type'] ) ? strtolower( (string) $upload['type'] ) : '';
    if ( $mime !== 'image/jpeg' && $mime !== 'image/png' ) return $upload;

    $source_path = isset( $upload['file'] ) ? (string) $upload['file'] : '';
    if ( empty( $source_path ) || ! file_exists( $source_path ) ) return $upload;

    $quality   = seomu_get_webp_quality();
    $webp_path = seomu_convert_file_to_webp( $source_path, $mime, $quality );

    if ( ! $webp_path ) {
        return $upload; // Fail-safe: simpan file asli jika konversi gagal
    }

    // Perbarui metadata upload WordPress
    $old_name = wp_basename( $source_path );
    $new_name = wp_basename( $webp_path );
    $url_dir  = dirname( (string) $upload['url'] );

    $upload['file'] = $webp_path;
    $upload['url']  = rtrim( $url_dir, '/' ) . '/' . $new_name;
    $upload['type'] = 'image/webp';

    // Hapus file JPG/PNG asli hanya setelah .webp terkonfirmasi valid
    if ( $webp_path !== $source_path && $old_name !== $new_name && file_exists( $source_path ) ) {
        @unlink( $source_path );
    }

    return $upload;
}

// 2. SUB-SIZES / THUMBNAIL OUTPUT FORMAT
add_filter( 'image_editor_output_format', 'seomu_webp_output_format' );

function seomu_webp_output_format( $formats ) {
    if ( ! get_option( 'seomu_enable_webp' ) || ! function_exists( 'imagewebp' ) ) {
        return $formats;
    }
    $formats['image/jpeg'] = 'image/webp';
    $formats['image/png']  = 'image/webp';
    return $formats;
}
