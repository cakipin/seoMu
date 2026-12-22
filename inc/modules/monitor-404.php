<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 🕵️ SEOMu 404 MONITOR
 * Fitur:
 * 1. Catat URL error 404, IP, Referer, dan Waktu.
 * 2. Simpan log di database (Max 100 entri agar ringan).
 * 3. Tombol Clear Log.
 */

// 1. PENCATAT (LOGGER)
add_action('template_redirect', function() {
    if (!is_404()) return; // Hanya jalan di halaman 404
    if (!get_option('seomu_enable_404')) return; // Cek switch on/off

    global $wp;
    $current_url = home_url(add_query_arg([], $wp->request));
    $referer = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : 'Direct';
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Unknown';
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';

    // Abaikan bot umum/aset (opsional, biar log bersih)
    if (preg_match('/\.(jpg|jpeg|png|gif|css|js|ico)$/i', $current_url)) return;

    $log_entry = [
        'time' => current_time('mysql'),
        'url'  => $current_url,
        'ref'  => $referer,
        'ip'   => $ip,
        'ua'   => $ua
    ];

    // Ambil log lama
    $logs = get_option('seomu_404_logs', []);
    if (!is_array($logs)) $logs = [];

    // Tambah log baru di awal (Unshift)
    array_unshift($logs, $log_entry);

    // Batasi cuma 100 log terakhir (Biar DB tidak bengkak)
    if (count($logs) > 100) {
        $logs = array_slice($logs, 0, 100);
    }

    // Simpan (Autoload=no agar tidak berat saat load website)
    update_option('seomu_404_logs', $logs, 'no');
});

// 2. AJAX CLEAR LOG
add_action('wp_ajax_seomu_clear_404_logs', function() {
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');
    update_option('seomu_404_logs', []);
    wp_send_json_success('Log 404 Bersih!');
});
