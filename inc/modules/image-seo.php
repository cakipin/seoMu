<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 🖼️ SEOMu IMAGE SEO (RENAME + AUTO META)
 * -----------------------------------------------------------------------------
 * Fitur V0.20:
 * 1. AUTO RENAME: Ubah nama file 'IMG-WA...' jadi 'judul-artikel.jpg'.
 * 2. AUTO META: Isi Alt, Caption, Desc (Logic PHP Hemat Token).
 * 3. UPDATE SYNC: Isi meta gambar saat update artikel (jika kosong).
 * 4. FIX: Domain situs sekarang dinamis (Bukan hardcode).
 * -----------------------------------------------------------------------------
 */

// =============================================================================
// 1. FITUR RENAME FILE (Jalan Sebelum File Masuk Folder Upload)
// =============================================================================
add_filter('wp_handle_upload_prefilter', 'seomu_auto_rename_file');

function seomu_auto_rename_file($file) {
    // Cek Switch
    if (!get_option('seomu_enable_ai_image')) return $file;

    // Ambil ID Postingan Induk (Tempat gambar diupload)
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    
    // Jika tidak ada ID Post (Upload langsung di Media Library), skip rename
    // Karena kita butuh Judul Artikel sebagai referensi nama baru.
    if (!$post_id) return $file;

    // Ambil Judul Artikel
    $post_title = get_the_title($post_id);
    if (!$post_title) return $file;

    // Bersihkan Judul jadi Slug (huruf kecil, tanpa spasi/karakter aneh)
    // Contoh: "Pengajian Ahad Pagi" -> "pengajian-ahad-pagi"
    $new_filename = sanitize_title($post_title);

    // Ambil Ekstensi File Asli (jpg/png)
    $info = pathinfo($file['name']);
    $ext  = empty($info['extension']) ? '' : '.' . $info['extension'];

    // Pasang Nama Baru
    // WordPress otomatis akan nambah angka (-1, -2) jika nama sudah ada.
    $file['name'] = $new_filename . $ext;

    return $file;
}

// =============================================================================
// 2. FITUR AUTO META (Alt, Caption, Desc) - SAAT UPLOAD
// =============================================================================
add_action('add_attachment', 'seomu_auto_image_meta_upload');

function seomu_auto_image_meta_upload($post_id) {
    if (!get_option('seomu_enable_ai_image')) return;
    if (!wp_attachment_is_image($post_id)) return;

    // Generate Data Logic
    $meta = seomu_get_image_logic_meta($post_id);
    if (!$meta) return;

    // Simpan ke Database
    wp_update_post([
        'ID'           => $post_id,
        'post_excerpt' => sanitize_text_field($meta['caption']),
        'post_content' => sanitize_textarea_field($meta['desc'])
    ]);
    update_post_meta($post_id, '_wp_attachment_image_alt', sanitize_text_field($meta['alt']));
}

// =============================================================================
// 3. FITUR AUTO META - SAAT UPDATE ARTIKEL (Cek yg kosong)
// =============================================================================
add_action('save_post', 'seomu_auto_fix_images_on_update', 20, 3);

function seomu_auto_fix_images_on_update($post_id, $post, $update) {
    if (!get_option('seomu_enable_ai_image')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id)) return;
    if ($post->post_type !== 'post' && $post->post_type !== 'page') return;

    // Scan konten cari gambar
    if (preg_match_all('/wp-image-(\d+)/', $post->post_content, $matches)) {
        $image_ids = array_unique($matches[1]);

        if (!empty($image_ids)) {
            foreach ($image_ids as $img_id) {
                $img_post = get_post($img_id);
                if (!$img_post) continue;

                // Cek Kekosongan
                $curr_cap = $img_post->post_excerpt;
                $curr_desc = $img_post->post_content;
                $curr_alt = get_post_meta($img_id, '_wp_attachment_image_alt', true);

                $need_update = false;
                $update_data = ['ID' => $img_id];
                $new_meta = seomu_get_image_logic_meta($img_id, $post_id);

                if (empty(trim($curr_cap))) { $update_data['post_excerpt'] = $new_meta['caption']; $need_update = true; }
                if (empty(trim($curr_desc))) { $update_data['post_content'] = $new_meta['desc']; $need_update = true; }

                if ($need_update) {
                    remove_action('save_post', 'seomu_auto_fix_images_on_update', 20);
                    wp_update_post($update_data);
                    add_action('save_post', 'seomu_auto_fix_images_on_update', 20, 3);
                }
                if (empty(trim($curr_alt))) {
                    update_post_meta($img_id, '_wp_attachment_image_alt', $new_meta['alt']);
                }
            }
        }
    }
}

// =============================================================================
// 4. HELPER: OTAK LOGIKA STRING (DYNAMIC DOMAIN FIX)
// =============================================================================
function seomu_get_image_logic_meta($post_id, $parent_id = 0) {
    $image = get_post($post_id);
    if (!$image) return false;

    // Data Dasar
    // Nama file sekarang sudah bersih (karena kena rename di atas)
    $clean_name = ucwords(str_replace(['-', '_'], ' ', $image->post_title));
    
    $parent_title = '';
    if ($parent_id) {
        $parent_title = get_the_title($parent_id);
    } elseif ($image->post_parent) {
        $parent_title = get_the_title($image->post_parent);
    }

    $prefix = get_option('seomu_img_prefix', '');
    $suffix = get_option('seomu_img_suffix', '');

    // AMBIL NAMA DOMAIN DINAMIS
    $site_domain = wp_parse_url(home_url(), PHP_URL_HOST) ?: get_bloginfo('name');

    // RACIKAN:
    $alt = $parent_title ? "$clean_name - $parent_title" : $clean_name;
    $alt = wp_trim_words($alt, 12, ''); // Max 12 kata

    $caption = trim("$prefix $clean_name $suffix");

    $desc = "Gambar $clean_name.";
    if ($parent_title) $desc .= " Foto ini bagian dari artikel \"$parent_title\" di website $site_domain.";
    $desc .= " $caption.";

    return ['alt' => $alt, 'caption' => $caption, 'desc' => $desc];
}