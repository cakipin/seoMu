<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 🔗 SEOMu AUTO INTERNAL LINKS (V3.3 - FINAL PRODUCTION + ASYNC)
 * -----------------------------------------------------------------------------
 * Fitur:
 * 1. Smart Link Extraction (Yoast Focus Keyword > Clean Title > Tags).
 * 2. Silo Mode Support (Optional).
 * 3. Clean Output (No Debugger Box).
 * 4. FIX: Background Cron Job untuk mencegah Timeout/Loading Lambat.
 * -----------------------------------------------------------------------------
 */

add_filter('the_content', 'seomu_auto_link_content', 99);

function seomu_auto_link_content($content) {
    if (is_admin() || wp_is_json_request()) return $content;
    if (!is_singular(['post', 'page'])) return $content;

    // A. MANUAL LINKS (Prioritas Utama)
    if (get_option('seomu_enable_interlinks')) {
        $data = get_option('seomu_internal_links_data'); 
        if (!empty($data)) {
            $lines = explode("\n", $data);
            foreach ($lines as $line) {
                $parts = explode(',', trim($line));
                if (count($parts) < 2) continue;
                $kw = trim($parts[0]); $url = trim($parts[1]);
                if (empty($kw) || empty($url)) continue;
                $content = seomu_replace_link_safe($content, $kw, $url, rand(1, 2));
            }
        }
    }

    // B. SMART LINKS (AUTO TITLES)
    if (get_option('seomu_enable_autolink_titles')) {
        
        $silo_mode = get_option('seomu_enable_silo_interlinks', 0);
        $current_cats = wp_get_post_categories(get_the_ID());

        // 1. Ambil Cache V3
        $smart_links = get_transient('seomu_smart_links_v3');
        
        // 2. Generate Database Keyword (Jika Cache Kosong -> Pindah ke Cron)
        if (false === $smart_links) {
            // Jangan halangi loading web. Jadwalkan background task.
            if (!wp_next_scheduled('seomu_rebuild_smart_links_cron')) {
                wp_schedule_single_event(time(), 'seomu_rebuild_smart_links_cron');
            }
            // Karena cache sedang dibangun di background, kembalikan konten asli agar web tetap cepat
            return $content; 
        }

        // 3. Eksekusi Matching
        if (!empty($smart_links)) {
            // Sort keyword panjang dulu
            uksort($smart_links, function($a, $b) { return strlen($b) - strlen($a); });

            $limit_counter = 0;
            $max_smart_links = rand(3, 5); // Natural Random
            $current_url = get_permalink();

            foreach ($smart_links as $keyword => $data) {
                if (!is_array($data)) continue; 
                $target_url = $data['url'];
                $target_cats = $data['cats'];

                if ($target_url == $current_url) continue;
                if ($limit_counter >= $max_smart_links) break;

                // Cek Mode Silo
                if ($silo_mode) {
                    $intersect = array_intersect($current_cats, $target_cats);
                    if (empty($intersect)) continue; // Skip jika beda kategori
                }

                // Cek & Replace
                if (stripos($content, $keyword) !== false) {
                    $original_content = $content;
                    $content = seomu_replace_link_safe($content, $keyword, $target_url, 1);
                    
                    if ($content !== $original_content) {
                        $limit_counter++;
                    }
                }
            }
        }
    }

    return $content;
}

// HELPER: REGEX REPLACE AMAN (Tetap dipertahankan stabilitasnya)
function seomu_replace_link_safe($content, $keyword, $url, $limit = 1) {
    $safe_url = esc_url($url);
    if (empty($safe_url)) return $content;

    $kw_quoted = preg_quote($keyword, '/');
    // Regex mencari kata utuh (\b), Case Insensitive (iu), Bukan di dalam tag HTML
    $pattern = '/\b(' . $kw_quoted . ')\b(?!(?:[^<]+>|[^>]+<\/a>))/iu';

    if (preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
        $all = $matches[0];
        $indices = array_keys($all);
        
        // Random posisi link
        if(count($indices) > $limit) {
            shuffle($indices);
            $indices = array_slice($indices, 0, $limit);
        }
        // Sort posisi dari belakang (wajib untuk substr_replace)
        usort($indices, function($a, $b) use ($all) { return $all[$b][1] - $all[$a][1]; });

        foreach ($indices as $ix) {
            $w = $all[$ix][0];
            $p = $all[$ix][1];
            // Style link standar (mengikuti tema)
            $r = '<a href="' . $safe_url . '" title="' . esc_attr($w) . '" target="_self">' . $w . '</a>';
            $content = substr_replace($content, $r, $p, strlen($w));
        }
    }
    return $content;
}

// AJAX RESET CACHE
add_action('wp_ajax_seomu_reset_link_cache', function() {
    if(!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');
    delete_transient('seomu_smart_links_v3'); 
    wp_send_json_success('Cache Bersih! Database keyword akan dibangun ulang di belakang layar saat ada kunjungan.');
});

// =============================================================================
// HELPER CRON: REBUILD CACHE DI BACKGROUND (Mencegah Timeout Server)
// =============================================================================
add_action('seomu_rebuild_smart_links_cron', 'seomu_rebuild_smart_links_task');
function seomu_rebuild_smart_links_task() {
    $posts = get_posts([
        'numberposts' => 2000, // Scan 2000 artikel terbaru
        'post_type'   => 'post',
        'post_status' => 'publish',
        'orderby'     => 'date',
        'order'       => 'DESC',
        'fields'      => 'ids'
    ]);

    $smart_links = [];
    
    foreach ($posts as $pid) {
        $u = get_permalink($pid);
        $cats = wp_get_post_categories($pid);
        $keywords_to_add = [];

        // --- 1. YOAST FOCUS KEYWORD (High Priority) ---
        $yoast_kw = get_post_meta($pid, '_yoast_wpseo_focuskw', true);
        if (!empty($yoast_kw)) {
            $keywords_to_add[] = $yoast_kw;
        }

        // --- 2. CLEAN TITLE (Medium Priority) ---
        $raw_title = get_the_title($pid);
        $split_colon = explode(':', $raw_title);
        $split_dash  = explode(' - ', $raw_title);
        
        $clean_title = $raw_title;
        if (isset($split_colon[0]) && strlen($split_colon[0]) > 10) $clean_title = $split_colon[0];
        elseif (isset($split_dash[0]) && strlen($split_dash[0]) > 10) $clean_title = $split_dash[0];

        if (str_word_count($clean_title) >= 2) {
            $keywords_to_add[] = trim($clean_title);
        }

        // --- 3. TAGS (Low Priority) ---
        $tags = get_the_tags($pid);
        if ($tags) {
            foreach ($tags as $tag) {
                if (str_word_count($tag->name) >= 2) {
                    $keywords_to_add[] = $tag->name;
                }
            }
        }

        // Simpan ke Array
        foreach ($keywords_to_add as $kw) {
            $kw_clean = trim(preg_replace('/\s+/', ' ', $kw));
            // Prioritaskan artikel yang lebih baru (karena loop DESC)
            if (!isset($smart_links[$kw_clean])) {
                $smart_links[$kw_clean] = ['url' => $u, 'cats' => $cats];
            }
        }
    }
    
    set_transient('seomu_smart_links_v3', $smart_links, 12 * HOUR_IN_SECONDS);
}
