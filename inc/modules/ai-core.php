<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 🧠 SEOMu AI CORE - V0.08 (100% DYNAMIC DOMAIN & SECURED)
 * -----------------------------------------------------------------------------
 * 1. UI Meta Box DIKEMBALIKAN (Agar tombol Rewrite & Keywords muncul lagi).
 * 2. Fitur "Generate Complete SEO" menggunakan mode HYBRID (Mix Manual/Auto).
 * 3. Tetap mempertahankan target "Yoast Green Light".
 * 4. FIX: CSRF Nonce Protection & Sentralisasi Prompt "Locked Structure".
 * 5. DYNAMIC: Otomatis membaca domain website aktif (Bukan Hardcode).
 * -----------------------------------------------------------------------------
 */

// =============================================================================
// 1. AI REQUEST HANDLER
// =============================================================================

function seomu_ai_request($prompt) {
    $provider = get_option('seomu_ai_provider', 'gemini');
    if ($provider === 'groq') return seomu_groq_req($prompt);
    return seomu_gemini_req($prompt);
}

function seomu_groq_req($prompt) {
    $key = (string) seomu_get_secret('seomu_groq_api_key');
    $key = trim(preg_replace('/\s+/', '', $key));
    $key = preg_replace('/^Bearer\s+/i', '', $key);
    if (empty($key)) return new WP_Error('no_key', 'API Key Groq Kosong.');
    $model = trim((string) get_option('seomu_ai_model', 'llama-3.1-8b-instant'));
    if ($model === '') $model = 'llama-3.1-8b-instant';

    return wp_remote_post("https://api.groq.com/openai/v1/chat/completions", [
        'body' => json_encode([
            'messages' => [['role' => 'system', 'content' => 'You are a professional SEO Expert. Output JSON only.'], ['role' => 'user', 'content' => $prompt]], 
            'model' => $model
        ]),
        'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key],
        'timeout' => 45
    ]);
}

function seomu_gemini_req($prompt) {
    $raw_keys = seomu_get_secret('seomu_gemini_api_key');
    if (empty($raw_keys)) return new WP_Error('no_key', 'API Key Gemini Kosong.');
    $keys = array_filter(array_map(function($k) { return trim(str_replace(["\r", "\n", " "], '', $k)); }, explode("\n", $raw_keys)));
    if (empty($keys)) return new WP_Error('no_key', 'Format API Key Salah.');

    $key = $keys[array_rand($keys)];
    $model = trim(get_option('seomu_ai_model') ?: 'gemini-2.0-flash-exp');

    return wp_remote_post("https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent?key=" . $key, [
        'body' => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
        'headers' => ['Content-Type' => 'application/json'],
        'timeout' => 45
    ]);
}

function seomu_parse_ai_response($res) {
    if (is_wp_error($res)) return ['success'=>false, 'msg'=>'WP Error: ' . $res->get_error_message()];
    $code = wp_remote_retrieve_response_code($res);
    $body = json_decode(wp_remote_retrieve_body($res), true);
    
    if ($code !== 200) {
        $msg = $body['error']['message'] ?? "API Error ($code)";
        return ['success'=>false, 'msg'=>$msg];
    }
    
    $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? $body['choices'][0]['message']['content'] ?? '';
    if (empty($text)) return ['success'=>false, 'msg'=>'AI Response Empty'];
    
    $clean = preg_replace('/^```[a-z]*\s*/i', '', $text);
    $clean = preg_replace('/\s*```$/', '', $clean);
    
    return ['success'=>true, 'data'=>trim($clean)];
}

// =============================================================================
// 2. AJAX HANDLERS
// =============================================================================

// A. Test Koneksi (100% Dinamis, Tanpa Hardcode!)
add_action('wp_ajax_seomu_test_ai_connection', function() {
    if (ob_get_length()) ob_clean(); 
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');

    $provider = isset($_POST['provider']) ? sanitize_text_field($_POST['provider']) : 'gemini';
    $api_key  = isset($_POST['api_key']) ? trim(wp_unslash((string) $_POST['api_key'])) : '';
    if ($api_key === '') {
        $api_key = ($provider === 'groq') ? seomu_get_secret('seomu_groq_api_key') : seomu_get_secret('seomu_gemini_api_key');
    }
    $model_name = isset($_POST['model']) && !empty($_POST['model']) ? sanitize_text_field($_POST['model']) : get_option('seomu_ai_model', 'llama-3.1-8b-instant');

    if (empty($api_key)) wp_send_json_error('API Key kosong di form maupun database!');

    if ($provider === 'groq') {
        $api_key = trim(preg_replace('/\s+/', '', $api_key));
        $api_key = preg_replace('/^Bearer\s+/i', '', $api_key);

        $res = wp_remote_post("https://api.groq.com/openai/v1/chat/completions", [
            'body'    => json_encode([
                'messages' => [['role' => 'user', 'content' => 'Test connection. Reply OK']], 
                'model'    => $model_name, 
                'max_tokens' => 10
            ]),
            'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key],
            'timeout' => 15
        ]);
    } else {
        $keys = explode("\n", str_replace("\r", "", $api_key));
        $key = trim($keys[0]);
        $res = wp_remote_post("https://generativelanguage.googleapis.com/v1beta/models/{$model_name}:generateContent?key=" . $key, [
            'body'    => json_encode(['contents' => [['parts' => [['text' => 'Test connection. Reply OK']]]]]),
            'headers' => ['Content-Type' => 'application/json'],
            'timeout' => 15
        ]);
    }

    if (is_wp_error($res)) {
        wp_send_json_error("Koneksi Timeout/Gagal: " . $res->get_error_message());
    }

    $code = wp_remote_retrieve_response_code($res);
    $raw_body = wp_remote_retrieve_body($res);
    $body = json_decode($raw_body, true);

    if ($code === 200) {
        wp_send_json_success("Berhasil terhubung ke " . strtoupper($provider) . " (Model: $model_name)!");
    } else {
        $err = $body['error']['message'] ?? "Ditolak (HTTP Error $code)";
        if ($provider === 'groq' && $code === 401) {
            $err .= ' | Cek API key Groq (format harus dimulai gsk_, tanpa prefix Bearer, tanpa spasi/newline).';
        }
        if ($provider === 'groq' && $code === 404) {
            $err .= ' | Model tidak ditemukan. Coba: llama-3.1-8b-instant / llama-3.3-70b-versatile.';
        }
        if (!is_array($body) && !empty($raw_body)) {
            $err .= ' | Raw: ' . wp_strip_all_tags(substr($raw_body, 0, 180));
        }
        wp_send_json_error($err);
    }
});

// B. GENERATE SEO (HYBRID MIX MODE - DOMAIN DINAMIS)
add_action('wp_ajax_seomu_gen_complete_seo', function() {
    check_ajax_referer('seomu_mb_save', 'nonce'); 
    if (!current_user_can('edit_posts')) wp_send_json_error('Forbidden');

    $title = sanitize_text_field($_POST['title']);
    $content = mb_substr(strip_tags($_POST['content']), 0, 3000);
    $manual_kw = isset($_POST['keyword']) ? sanitize_text_field($_POST['keyword']) : '';

    if (empty($content)) wp_send_json_error('Konten kosong/terlalu pendek.');

    // Mengambil domain web aktif secara otomatis
    $site_domain = wp_parse_url(home_url(), PHP_URL_HOST) ?: 'Website';

    // --- LOGIKA PROMPT HYBRID ---
    $kw_instruction = "";
    if (!empty($manual_kw)) {
        $kw_instruction = "1. Keyword: Gunakan Fokus Keyword ini: '$manual_kw'. (Optimalkan elemen lain berdasarkan keyword ini).";
    } else {
        $kw_instruction = "1. Keyword: Analisis konten dan tentukan 1 Fokus Keyword Terbaik (Wajib 3 Kata).";
    }

    $prompt = "
    Role: SEO Expert untuk $site_domain.
    Tugas: Buat data optimasi Yoast SEO (Green Light Target).
    
    Input Artikel:
    Judul: $title
    Isi: $content

    ATURAN & OUTPUT (STRICT):
    $kw_instruction
    
    2. SEO Title: 
       - Panjang TOTAL Maksimal 55 Karakter (termasuk spasi & suffix).
       - WAJIB diakhiri suffix: ' | $site_domain'. 
       - (Potong/Ringkas judul asli agar muat).

    3. Meta Description: 
       - Panjang WAJIB 145 - 155 Karakter.
       - Kalimat aktif & memikat.

    4. Tags: Buat 3-5 tags relevan (1-2 kata), dipisah koma.

    Output HANYA JSON Murni:
    {
      \"keyword\": \"...\",
      \"seo_title\": \"...\",
      \"meta_desc\": \"...\",
      \"tags\": \"...\"
    }
    ";

    $res = seomu_ai_request($prompt);
    $parsed = seomu_parse_ai_response($res);

    if ($parsed['success']) {
        $clean = preg_replace('/^`{3}(json)?/', '', $parsed['data']);
        $clean = preg_replace('/`{3}$/', '', $clean);
        $data = json_decode($clean, true);

        if ($data && isset($data['keyword'])) {
            
            // Validasi PHP menggunakan Suffix Dinamis
            $suffix = ' | ' . $site_domain;
            $suffix_len = strlen($suffix);

            if (strpos($data['seo_title'], $suffix) === false) {
                $max_len = 55 - $suffix_len;
                $data['seo_title'] = mb_substr($data['seo_title'], 0, $max_len) . $suffix;
            } else {
                if(strlen($data['seo_title']) > (55 + ($suffix_len - 19))) { 
                    $base = str_replace($suffix, '', $data['seo_title']);
                    $max_len = 55 - $suffix_len;
                    $data['seo_title'] = mb_substr($base, 0, $max_len) . $suffix;
                }
            }
            if (strlen($data['meta_desc']) > 156) {
                $data['meta_desc'] = mb_substr($data['meta_desc'], 0, 152) . '...';
            }

            // Simpan DB
            $pid = intval($_POST['post_id']);
            update_post_meta($pid, '_seomu_focus_kw', sanitize_text_field($data['keyword']));
            update_post_meta($pid, '_seomu_seo_title', sanitize_text_field($data['seo_title']));
            update_post_meta($pid, '_yoast_wpseo_focuskw', sanitize_text_field($data['keyword']));
            update_post_meta($pid, '_yoast_wpseo_title', sanitize_text_field($data['seo_title']));
            update_post_meta($pid, '_yoast_wpseo_metadesc', sanitize_text_field($data['meta_desc']));
            update_post_meta($pid, 'seomu_meta_desc', sanitize_text_field($data['meta_desc']));

            if (!empty($data['tags'])) {
                wp_set_post_tags($pid, $data['tags'], false);
            }
            
            wp_send_json_success($data);
        } else {
            wp_send_json_error("Gagal parsing JSON AI.");
        }
    } else {
        wp_send_json_error($parsed['msg']);
    }
});

// C. Editor Tools Lama (Rewrite & Keywords)
add_action('wp_ajax_seomu_ajax_optimize_content', function(){ seomu_ai_tool_handler('rewrite'); });
add_action('wp_ajax_seomu_ajax_get_keywords', function(){ seomu_ai_tool_handler('keywords'); });

function seomu_ai_tool_handler($mode) {
    check_ajax_referer('seomu_mb_save', 'nonce'); 
    if (!current_user_can('edit_posts')) wp_send_json_error('Forbidden');
    
    $id = intval($_POST['post_id']);
    $txt = mb_substr(strip_tags(get_post_field('post_content', $id)), 0, 12000); 
    
    if ($mode == 'rewrite') {
        $prompt = "Peran: Editor SEO Senior. Tugas: Tulis ulang (Rewrite) artikel berikut dengan STRUKTUR YANG DIKUNCI (Fixed Structure).\n\n" .
                  "[BAGIAN 1: INTRO] Tulis Paragraf 1 dan Paragraf 2 sebagai pembuka yang menarik. DILARANG menaruh judul (H1/H2/H3) sebelum atau di antara paragraf 1 dan 2.\n" .
                  "[BAGIAN 2: JUDUL UTAMA] TEPAT SETELAH Paragraf ke-2, kamu WAJIB membuat satu Sub-Judul menggunakan tag <h2>.\n" .
                  "[BAGIAN 3: ISI & PENJELASAN] Lanjutkan pembahasan. Pecah paragraf panjang. Gunakan <h3> untuk sub-topik berikutnya.\n" .
                  "Output HANYA HTML Body saja.\n\nArtikel Asli:\n" . $txt;
    } else {
        $prompt = "Analisis artikel. Output JSON: { \"focus\": \"Keyword Utama\", \"lsi\": [\"Keyword 1\", \"Keyword 2\"] }. \n" . $txt;
    }

    $res = seomu_ai_request($prompt);
    $parsed = seomu_parse_ai_response($res);

    if ($parsed['success']) {
        if ($mode == 'keywords') {
            $json = json_decode($parsed['data'], true);
            if($json) wp_send_json_success($json); else wp_send_json_error('Format JSON AI Rusak.');
        } else {
            $clean = str_replace(['```html', '```'], '', $parsed['data']);
            wp_send_json_success($clean);
        }
    } else {
        wp_send_json_error($parsed['msg']);
    }
}

// =============================================================================

// Metabox UI telah dipindahkan ke inc/modules/seo-metabox.php
