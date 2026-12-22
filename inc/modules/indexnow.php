<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 🚀 SEOMu INDEXNOW MODULE (V2 - Clean & Modular)
 * Fitur:
 * 1. Auto-Generate API Key.
 * 2. Virtual Key File.
 * 3. Auto Ping saat Publish/Update.
 * 4. Manual Ping (Ajax).
 */

// 1. GENERATE KEY OTOMATIS (JIKA BELUM ADA)
add_action('admin_init', function() {
    if (!get_option('seomu_indexnow_key')) {
        $key = md5(uniqid(rand(), true));
        update_option('seomu_indexnow_key', $key);
    }
});

// 2. VIRTUAL KEY FILE (domain.com/API-KEY.txt)
// Agar Bing/Yandex bisa memverifikasi kepemilikan situs tanpa upload file fisik.
add_action('parse_request', function($wp) {
    $key = get_option('seomu_indexnow_key');
    if ($key && isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], $key . '.txt') !== false) {
        header('Content-Type: text/plain');
        echo $key;
        exit;
    }
});

// 3. FUNGSI UTAMA PING (Helper Function)
if (!function_exists('seomu_run_indexnow')) {
    function seomu_run_indexnow($url) {
        $key = get_option('seomu_indexnow_key');
        $host = parse_url(home_url(), PHP_URL_HOST);
        $key_loc = home_url('/' . $key . '.txt');

        // Endpoint IndexNow (via Bing)
        $api = "https://api.indexnow.org/indexnow";
        
        $body = json_encode([
            "host" => $host,
            "key" => $key,
            "keyLocation" => $key_loc,
            "urlList" => [$url]
        ]);

        $response = wp_remote_post($api, [
            'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
            'body' => $body,
            'timeout' => 10
        ]);

        if (is_wp_error($response)) {
            return ['success' => false, 'msg' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        // 200 = OK, 202 = Accepted
        if ($code == 200 || $code == 202) {
            return ['success' => true, 'msg' => "Sukses! (Code: $code)"];
        } else {
            return ['success' => false, 'msg' => "Gagal. (Code: $code)"];
        }
    }
}

// 4. AUTO PING (HOOK SAAT SAVE POST)
add_action('save_post', function($post_id) {
    // Cek settingan on/off
    if (!get_option('seomu_enable_indexnow')) return;
    
    // Jangan jalan saat autosave atau revisi
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id)) return;
    
    // Hanya untuk post berstatus publish
    if (get_post_status($post_id) !== 'publish') return;

    // Jalankan Ping
    seomu_run_indexnow(get_permalink($post_id));
}, 20);

// 5. MANUAL PING (AJAX HANDLER UNTUK TOMBOL)
add_action('wp_ajax_seomu_manual_indexnow', function() {
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');
    
    // Ping Homepage sebagai tes koneksi
    $url = home_url('/');
    $res = seomu_run_indexnow($url);

    if ($res['success']) wp_send_json_success($res['msg']);
    else wp_send_json_error($res['msg']);
});
