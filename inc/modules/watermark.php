<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 💧 SEOMu WATERMARK MODULE (5 POSITION SUPPORT)
 * -----------------------------------------------------------------------------
 * Mendukung posisi: 
 * - Top Left, Top Right
 * - Bottom Left, Bottom Right
 * - Center
 * -----------------------------------------------------------------------------
 */

// 1. HOOK UPLOAD (Auto Watermark)
add_filter('wp_handle_upload', 'seomu_handle_upload_watermark');

function seomu_handle_upload_watermark($upload) {
    // Cek Switch & Mime Type
    if (!get_option('seomu_enable_watermark') || strpos($upload['type'], 'image') === false) return $upload;
    
    // Jangan watermark file kecil (icon/thumb)
    $path = $upload['file'];
    list($width, $height) = getimagesize($path);
    if ($width < 300 || $height < 300) return $upload;

    // Eksekusi Watermark
    seomu_apply_watermark($path);
    
    return $upload;
}

// 2. DEBUGGER (Tes Manual)
add_action('wp_ajax_seomu_debug_watermark', function() {
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');
    
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    $path = get_attached_file($post_id);
    
    if (!$path || !file_exists($path)) wp_send_json_error('File gambar tidak ditemukan.');
    
    // Proses Watermark
    $res = seomu_apply_watermark($path);
    
    if ($res) wp_send_json_success(['msg' => 'Watermark ditempel!', 'url' => wp_get_attachment_url($post_id)]);
    else wp_send_json_error('Gagal memproses gambar (GD Library error).');
});

// 3. FUNGSI INTI WATERMARK (CORE LOGIC)
function seomu_apply_watermark($target_file) {
    $logo_url = get_option('seomu_watermark_logo_url');
    if (empty($logo_url)) return false;

    // 1. Load Gambar Utama
    $info = getimagesize($target_file);
    $mime = $info['mime'];
    switch ($mime) {
        case 'image/jpeg': $image = imagecreatefromjpeg($target_file); break;
        case 'image/png':  $image = imagecreatefrompng($target_file); break;
        case 'image/webp': $image = imagecreatefromwebp($target_file); break;
        default: return false;
    }

    // 2. Load Logo Watermark
    $logo_path = str_replace(site_url('/'), ABSPATH, $logo_url); // Convert URL to Path
    if (!file_exists($logo_path)) {
        // Fallback aman: gunakan WP HTTP API (anti-SSRF & timeout jelas)
        $response = wp_safe_remote_get($logo_url, ['timeout' => 10]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }
        $logo_data = wp_remote_retrieve_body($response);
        if (!$logo_data) return false;
        $logo = @imagecreatefromstring($logo_data);
    } else {
        $logo_info = getimagesize($logo_path);
        if ($logo_info['mime'] == 'image/png') $logo = imagecreatefrompng($logo_path);
        else if ($logo_info['mime'] == 'image/webp') $logo = imagecreatefromwebp($logo_path);
        else $logo = imagecreatefromjpeg($logo_path);
    }

    if (!$image || !$logo) return false;

    // 3. Hitung Ukuran & Posisi
    $img_w = imagesx($image);
    $img_h = imagesy($image);
    $logo_w = imagesx($logo);
    $logo_h = imagesy($logo);

    // Auto Resize Logo (Maksimal 20% dari lebar gambar asli)
    $target_logo_w = $img_w * 0.20; 
    $ratio = $target_logo_w / $logo_w;
    $new_logo_w = round($logo_w * $ratio);
    $new_logo_h = round($logo_h * $ratio);

    // Margin (Jarak dari pinggir)
    $margin = 20; 

    // Tentukan Koordinat (X, Y) berdasarkan Pilihan User
    $pos = get_option('seomu_watermark_position', 'bottom_right');
    
    switch ($pos) {
        case 'top_left':
            $dest_x = $margin;
            $dest_y = $margin;
            break;
        case 'top_right':
            $dest_x = $img_w - $new_logo_w - $margin;
            $dest_y = $margin;
            break;
        case 'bottom_left':
            $dest_x = $margin;
            $dest_y = $img_h - $new_logo_h - $margin;
            break;
        case 'center':
            $dest_x = ($img_w / 2) - ($new_logo_w / 2);
            $dest_y = ($img_h / 2) - ($new_logo_h / 2);
            break;
        case 'bottom_right':
        default:
            $dest_x = $img_w - $new_logo_w - $margin;
            $dest_y = $img_h - $new_logo_h - $margin;
            break;
    }

    // 4. Tempel Watermark (Dengan Opacity/Transparansi Alpha-Safe)
    $opacity = max(0, min(100, intval(get_option('seomu_watermark_opacity', 80))));

    // Resample logo ke ukuran baru dengan menjaga alpha channel PNG/WebP
    $resized_logo = imagecreatetruecolor($new_logo_w, $new_logo_h);
    imagealphablending($resized_logo, false);
    imagesavealpha($resized_logo, true);
    $transparent = imagecolorallocatealpha($resized_logo, 0, 0, 0, 127);
    imagefilledrectangle($resized_logo, 0, 0, $new_logo_w, $new_logo_h, $transparent);
    imagecopyresampled($resized_logo, $logo, 0, 0, 0, 0, $new_logo_w, $new_logo_h, $logo_w, $logo_h);

    // Skalakan alpha setiap piksel sesuai nilai opacity (0 = transparan, 100 = solid)
    if ($opacity < 100) {
        $factor = $opacity / 100;
        for ($y = 0; $y < $new_logo_h; $y++) {
            for ($x = 0; $x < $new_logo_w; $x++) {
                $rgba = imagecolorat($resized_logo, $x, $y);
                $alpha = ($rgba & 0x7F000000) >> 24;
                if ($alpha >= 127) continue;
                $new_alpha = (int) round(127 - ((127 - $alpha) * $factor));
                $new_alpha = max(0, min(127, $new_alpha));
                $color = imagecolorallocatealpha(
                    $resized_logo,
                    ($rgba >> 16) & 0xFF,
                    ($rgba >> 8) & 0xFF,
                    $rgba & 0xFF,
                    $new_alpha
                );
                imagesetpixel($resized_logo, $x, $y, $color);
            }
        }
    }

    imagealphablending($image, true);
    imagecopy($image, $resized_logo, $dest_x, $dest_y, 0, 0, $new_logo_w, $new_logo_h);

    // 5. Simpan Hasil
    switch ($mime) {
        case 'image/jpeg': imagejpeg($image, $target_file, 90); break;
        case 'image/png':  imagepng($image, $target_file, 9); break;
        case 'image/webp': imagewebp($image, $target_file, 90); break;
    }

    // Bersihkan Memori
    imagedestroy($image);
    imagedestroy($logo);
    imagedestroy($resized_logo);

    return true;
}
