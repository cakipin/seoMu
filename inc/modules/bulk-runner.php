<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 🛠️ SEOMu BULK RUNNER (SMART PARENT LOGIC)
 * -----------------------------------------------------------------------------
 * 1. Bulk Image: Mengutamakan JUDUL ARTIKEL (Parent Title) daripada nama file.
 * Solusi untuk mengatasi nama file lama yang jelek (IMG-WA...) tanpa rename fisik.
 * 2. Bulk Meta Desc: Tetap pakai AI.
 * 3. FIX: Domain situs pada deskripsi bulk gambar sekarang dinamis (Bukan hardcode).
 * -----------------------------------------------------------------------------
 */

// A. BULK IMAGE SEO (LOGIC CERDAS)
add_action('wp_ajax_seomu_ajax_bulk_image', function() {
    if (!current_user_can('edit_posts')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');

    // 1. Cari Gambar yang belum diproses plugin ini
    $args = [
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_status'    => 'inherit',
        'posts_per_page' => 1,
        'orderby'        => 'ID',
        'order'          => 'DESC',
        'meta_query'     => [
            [
                'key'     => 'seomu_ai_processed',
                'compare' => 'NOT EXISTS' 
            ]
        ]
    ];

    $query = new WP_Query($args);

    if (!$query->have_posts()) {
        wp_send_json_success(['status' => 'done', 'title' => 'Semua gambar sudah dioptimasi!']);
    }

    $img = $query->posts[0];
    $id = $img->ID;
    
    // Ambil Data File & Parent
    $filename = $img->post_title;
    $parent_title = $img->post_parent ? get_the_title($img->post_parent) : '';

    // LOGIKA PENTING:
    // Jika ada Judul Artikel (Parent), GUNAKAN ITU sebagai keyword utama.
    // Abaikan nama file (karena mungkin IMG-WA...).
    if ($parent_title) {
        $base_keyword = $parent_title;
    } else {
        // Jika tidak ada parent (gambar lepas), terpaksa pakai nama file dibersihkan
        $base_keyword = ucwords(str_replace(['-', '_'], ' ', $filename));
    }

    // Ambil Setting Prefix/Suffix
    $prefix = get_option('seomu_img_prefix', '');
    $suffix = get_option('seomu_img_suffix', '');

    // AMBIL NAMA DOMAIN DINAMIS
    $site_domain = wp_parse_url(home_url(), PHP_URL_HOST) ?: get_bloginfo('name');

    // --- RACIKAN KALIMAT BARU ---
    
    // Alt Text: Gunakan Judul Artikel saja (Lebih kuat SEO-nya)
    $alt = wp_trim_words($base_keyword, 10, ''); 

    // Caption: Prefix + Judul Artikel + Suffix
    $caption = trim("$prefix $base_keyword $suffix");

    // Description
    $desc = "Dokumentasi gambar: $base_keyword.";
    if ($parent_title) {
        $desc .= " Foto ini berkaitan dengan artikel \"$parent_title\" di website $site_domain.";
    }
    $desc .= " $caption.";

    // --- SIMPAN ---
    wp_update_post([
        'ID'           => $id,
        'post_excerpt' => sanitize_text_field($caption),
        'post_content' => sanitize_textarea_field($desc)
    ]);
    update_post_meta($id, '_wp_attachment_image_alt', sanitize_text_field($alt));
    
    // Tandai selesai
    update_post_meta($id, 'seomu_ai_processed', 'yes');

    wp_send_json_success([
        'status' => 'continue', 
        'title'  => "✅ Fixed [ID:$id] via Parent: " . mb_substr($base_keyword, 0, 30) . "..."
    ]);
});

// B. BULK META DESC (AI POWERED)
add_action('wp_ajax_seomu_ajax_bulk_meta', function() {
    if (!current_user_can('edit_posts')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');

    $args = [
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'meta_query'     => [
            'relation' => 'AND',
            [
                'key'     => '_yoast_wpseo_metadesc',
                'compare' => 'NOT EXISTS'
            ]
        ]
    ];
    
    $query = new WP_Query($args);

    if (!$query->have_posts()) {
        wp_send_json_success(['status' => 'done', 'title' => 'Semua artikel aman!']);
    }

    $post = $query->posts[0];
    $id = $post->ID;
    $content = mb_substr(strip_tags($post->post_content), 0, 1000);

    // Prompt Singkat
    $prompt = "Buat Meta Description SEO (145-155 karakter) untuk artikel: '{$post->post_title}'. Isi: $content. Output teks saja.";
    
    if(function_exists('seomu_ai_request')) {
        $res = seomu_ai_request($prompt);
        $parsed = seomu_parse_ai_response($res);

        if ($parsed['success']) {
            $desc = trim($parsed['data']);
            update_post_meta($id, '_yoast_wpseo_metadesc', $desc);
            update_post_meta($id, 'seomu_meta_desc', $desc);

            wp_send_json_success([
                'status' => 'continue', 
                'title'  => "📝 AI Fixed Post [ID:$id]: " . mb_substr($desc, 0, 30) . "..."
            ]);
        } else {
            wp_send_json_error("AI Error: " . $parsed['msg']);
        }
    } else {
        wp_send_json_error("Modul AI tidak ditemukan.");
    }
});

// C. BULK ARCHIVE: Pindahkan data tahun lalu ke tabel baru
add_action('wp_ajax_seomu_ajax_archive_stats', function() {
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');

    global $wpdb;
    $year = isset($_POST['year']) ? intval($_POST['year']) : date('Y') - 1;
    $main_table = $wpdb->prefix . "seomu_post_stats";
    $archive_table = $wpdb->prefix . "seomu_post_stats_" . $year;

    // 1. Buat tabel arsip
    $wpdb->query("CREATE TABLE IF NOT EXISTS $archive_table LIKE $main_table");

    // 2. Pindahkan data tahun yang dipilih
    $count = $wpdb->query($wpdb->prepare(
        "INSERT INTO $archive_table SELECT * FROM $main_table WHERE YEAR(date) = %d", 
        $year
    ));

    if ($count > 0) {
        // 3. Hapus data dari tabel utama
        $wpdb->query($wpdb->prepare("DELETE FROM $main_table WHERE YEAR(date) = %d", $year));
        wp_send_json_success(['status' => 'done', 'title' => "✅ Sukses arsip $count baris data tahun $year!"]);
    } else {
        wp_send_json_success(['status' => 'done', 'title' => "ℹ️ Tidak ada data tahun $year untuk diarsip."]);
    }
});

// Backward compatibility: tombol lama di UI memanggil action ini.
add_action('wp_ajax_seomu_archive_old_db', function() {
    do_action('wp_ajax_seomu_ajax_archive_stats');
});
