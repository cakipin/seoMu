<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * ☁️ SEOMu CLOUDFLARE API
 * Auto purge cache saat update post.
 */

// 1. REQUEST API
function seomu_cf_request($endpoint, $method = 'GET', $body = null, $creds = null, $blocking = true) {
    $zone  = isset($creds['zone'])  ? trim((string) $creds['zone'])  : trim((string) get_option('seomu_cf_zone_id'));
    $token = isset($creds['token']) ? trim((string) $creds['token']) : trim((string) seomu_get_secret('seomu_cf_api_token'));

    if (empty($zone) || empty($token)) return new WP_Error('config_missing', 'Zone ID / Token kosong');

    $url = 'https://api.cloudflare.com/client/v4/zones/' . rawurlencode($zone);
    if ($endpoint !== '') {
        $url .= '/' . ltrim($endpoint, '/');
    }

    $args = [
        'method'   => $method,
        'headers'  => [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json'
        ],
        'timeout'  => $blocking ? 15 : 10,
        'blocking' => (bool) $blocking
    ];

    if ($body !== null) {
        $args['body'] = json_encode($body);
    }

    return wp_remote_request($url, $args);
}

function seomu_cf_purge_req($body = ['purge_everything' => true]) {
    // Non-blocking agar tidak memperlambat loading save post
    return seomu_cf_request('purge_cache', 'POST', $body, null, false);
}

// 2. AUTO PURGE HOOK
add_action('save_post', function($post_id) {
    if (!get_option('seomu_enable_cf_auto')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id)) return;

    // Hanya purge jika post publish
    if (get_post_status($post_id) === 'publish') {
        seomu_cf_purge_req(); // Purge Everything (Paling aman)
    }
}, 20);

// 3. TEST KONEKSI AJAX (Mendukung Full Read 200 & Purge Only 403)
add_action('wp_ajax_seomu_test_cf_connection', function() {
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');

    $zone  = isset($_POST['zone'])  ? sanitize_text_field(wp_unslash($_POST['zone']))  : '';
    $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
    if ($zone === '')  $zone  = trim((string) get_option('seomu_cf_zone_id', ''));
    if ($token === '') $token = trim((string) seomu_get_secret('seomu_cf_api_token'));

    if (empty($zone) || empty($token)) wp_send_json_error('Data Kosong!');

    $res = seomu_cf_request('', 'GET', null, ['zone' => $zone, 'token' => $token], true);
    if (is_wp_error($res)) {
        wp_send_json_error('Error HTTP: ' . esc_html($res->get_error_message()));
    }

    $code = wp_remote_retrieve_response_code($res);
    $body = json_decode(wp_remote_retrieve_body($res), true);

    if ($code === 200) {
        $name = isset($body['result']['name']) ? esc_html($body['result']['name']) : 'Domain Valid';
        wp_send_json_success("<span style='color:green; font-weight:bold;'>✅ Terhubung! Domain: {$name}</span>");
    } elseif ($code === 403) {
        wp_send_json_success("<span style='color:green; font-weight:bold;'>✅ Terhubung (Mode Purge Only).</span> <span style='color:#666; font-size:12px;'>Token valid untuk clear cache.</span>");
    } else {
        $err = isset($body['errors'][0]['message']) ? (string) $body['errors'][0]['message'] : "Error $code";
        if (strpos($err, 'Invalid access token') !== false) $err = 'Token Salah/Expired.';
        if ($code === 404) $err = 'Zone ID Salah.';
        wp_send_json_error("<span style='color:red; font-weight:bold;'>❌ Gagal (" . intval($code) . "): " . esc_html($err) . "</span>");
    }
});

// 4. MANUAL PURGE AJAX
add_action('wp_ajax_seomu_cf_manual_purge', function() {
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');

    $res = seomu_cf_purge_req();
    if (is_wp_error($res)) {
        wp_send_json_error(esc_html($res->get_error_message()));
    }

    // Karena non-blocking, kita asumsikan terkirim
    wp_send_json_success('Perintah Purge dikirim ke Cloudflare!');
});
