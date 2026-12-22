<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 📊 SEOMu ANALYTICS MODULE (FINAL STABLE)
 * ----------------------------------------------------------------------
 * 1. GA4 Injector (Frontend).
 * 2. Native Tracker (Moved to 'template_redirect' to fix Header Errors).
 * 3. AJAX Data Providers (Chart & Top Posts).
 * ----------------------------------------------------------------------
 */

// A. GA4 INJECTOR (Tetap di Header)
add_action('wp_head', 'seomu_inject_ga4', 1);

function seomu_inject_ga4() {
    $ga_id = get_option('seomu_ga4_id');
    if (empty($ga_id)) return;
    if (current_user_can('manage_options')) return; 

    ?>
    <script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo esc_attr($ga_id); ?>"></script>
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      gtag('js', new Date());
      gtag('config', '<?php echo esc_attr($ga_id); ?>');
    </script>
    <?php
}

// =============================================================================
// B. NATIVE TRACKER ENGINE (FIXED: RELATIVE PATH / PROTOCOL SAFE)
// =============================================================================

// 1. INJEKSI SCRIPT PELACAK
add_action('wp_footer', 'seomu_inject_hit_js', 99);
function seomu_inject_hit_js() {
    // Jangan lacak halaman error/preview
    if (is_404() || is_preview()) return;
    
    $post_id = is_singular(['post', 'page']) ? get_the_ID() : 0;
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Beri jeda 1 detik agar tidak mengganggu loading awal halaman
        setTimeout(function() {
            // Hindari bot dari sisi browser
            if (navigator.userAgent.match(/bot|crawl|spider/i)) return;
            
            var payload = 'action=seomu_hit_counter&post_id=<?php echo $post_id; ?>&_t=' + new Date().getTime();
            
            // Menggunakan admin_url agar aman di root maupun subdirectory install
            var ajaxUrl = '<?php echo esc_url(admin_url('admin-ajax.php')); ?>';

            if(typeof jQuery !== 'undefined') {
                // Jalur Utama: Gunakan jQuery POST bawaan WordPress
                jQuery.post(ajaxUrl, payload);
            } else if (window.fetch) {
                // Jalur Cadangan: Gunakan Fetch API murni
                fetch(ajaxUrl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: payload
                });
            }
        }, 1000);
    });
    </script>
    <?php
}

// 2. TANGKAP PING & TULIS DATABASE
add_action('wp_ajax_nopriv_seomu_hit_counter', 'seomu_process_hit_counter');
add_action('wp_ajax_seomu_hit_counter', 'seomu_process_hit_counter');

function seomu_process_hit_counter() {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (preg_match('/bot|crawl|slurp|spider|mediapartners|python|curl|wget/i', $ua)) wp_die();

    global $wpdb;
    $today = current_time('Y-m-d'); 
    $pid = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    
    $is_unique = 0;
    if (!isset($_COOKIE['seomu_visit_log'])) {
        setcookie('seomu_visit_log', '1', time() + 86400, COOKIEPATH, COOKIE_DOMAIN);
        $is_unique = 1;
    }

    // --- TASK 1: STATS GLOBAL ---
    // Menggunakan INSERT DELAYED jika server mendukung, atau standard INSERT
    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$wpdb->prefix}seomu_stats (`date`, `pageviews`, `visitors`) 
         VALUES (%s, 1, %d) 
         ON DUPLICATE KEY UPDATE `pageviews` = `pageviews` + 1, `visitors` = `visitors` + %d",
        $today, $is_unique, $is_unique
    ));

    // --- TASK 2: STATS PER POST ---
    if ($pid > 0) {
        // PERBAIKAN: Memastikan format date benar dan query tereksekusi
        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}seomu_post_stats (`post_id`, `date`, `views`, `visitors`) 
             VALUES (%d, %s, 1, %d) 
             ON DUPLICATE KEY UPDATE `views` = `views` + 1, `visitors` = `visitors` + %d",
            $pid, $today, $is_unique, $is_unique
        ));
        
        // Debugging: Jika result false, log error ke error_log server
        if ($result === false) {
            error_log('SEOMu Analytics DB Error: ' . $wpdb->last_error);
        }
    }
    wp_die();
}

// C. AJAX: GET CHART DATA (GRAFIK & KARTU TOTAL)
add_action('wp_ajax_seomu_get_chart_data', function() {
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');

    global $wpdb;
    $table = $wpdb->prefix . 'seomu_stats';
    $table_posts = $wpdb->prefix . 'seomu_post_stats';
    $table_wp_posts = $wpdb->prefix . 'posts';

    // Ambil Filter
    $range = isset($_POST['range']) ? sanitize_text_field(wp_unslash($_POST['range'])) : '7';
    $custom_start = isset($_POST['start']) ? sanitize_text_field(wp_unslash($_POST['start'])) : '';
    $custom_end   = isset($_POST['end']) ? sanitize_text_field(wp_unslash($_POST['end'])) : '';

    $where = "";
    $where_posts = ""; 
    $date_re = '/^\d{4}-\d{2}-\d{2}$/';
    
    if ($range === 'custom' && preg_match($date_re, $custom_start) && preg_match($date_re, $custom_end)) {
        $where = $wpdb->prepare("WHERE date BETWEEN %s AND %s", $custom_start, $custom_end);
        $where_posts = $wpdb->prepare("AND s.date BETWEEN %s AND %s", $custom_start, $custom_end);
    } else {
        $days = intval($range); if ($days <= 0) $days = 7; $days = min(365, $days);
        $where = $wpdb->prepare("WHERE date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
        $where_posts = $wpdb->prepare("AND s.date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
    }

    // 1. DATA CHART (Timeline)
    $chart_results = $wpdb->get_results("SELECT * FROM $table $where ORDER BY date ASC");
    
    $labels = []; $views = []; $visitors = [];
    $total_views = 0; $total_visitors = 0;

    if (!empty($chart_results)) {
        foreach ($chart_results as $row) {
            $labels[] = date('d M', strtotime($row->date));
            $views[] = (int) $row->pageviews;
            $visitors[] = (int) $row->visitors;
            $total_views += (int) $row->pageviews;
            $total_visitors += (int) $row->visitors;
        }
    } else {
        $labels[] = date('d M'); $views[] = 0; $visitors[] = 0;
    }

    // 2. DATA TOP 5 POSTS (Widget Kecil)
    // FIX: Select 'post_title' DAN 'post_title as title' agar kompatibel dengan JS lama/baru
    $query_top = "
        SELECT 
            p.post_title, 
            p.post_title as title, 
            p.ID, 
            p.guid as url, 
            SUM(s.views) as views, 
            SUM(s.visitors) as visitors
        FROM $table_posts s
        JOIN $table_wp_posts p ON s.post_id = p.ID
        WHERE p.post_status = 'publish' 
        $where_posts
        GROUP BY s.post_id
        ORDER BY views DESC
        LIMIT 5
    ";
    $top_posts = $wpdb->get_results($query_top);

    // Kirim Response JSON
    wp_send_json_success([
        'chart' => ['labels' => $labels, 'views' => $views, 'visitors' => $visitors],
        'stats' => [
            'total' => ['pv' => $total_views, 'uv' => $total_visitors]
        ],
        'posts' => $top_posts
    ]);
});

// D. AJAX: GET FULL TOP POSTS (FOR MODAL "LIHAT SEMUA")
add_action('wp_ajax_seomu_get_top_posts_full', function() {
    if (!current_user_can('manage_options')) wp_send_json_error('Forbidden');
    check_ajax_referer('seomu_nonce', 'nonce');

    global $wpdb;
    $table_stats = $wpdb->prefix . 'seomu_post_stats';
    $table_posts = $wpdb->prefix . 'posts';

    $range = isset($_POST['range']) ? sanitize_text_field(wp_unslash($_POST['range'])) : '7';
    $custom_start = isset($_POST['start']) ? sanitize_text_field(wp_unslash($_POST['start'])) : '';
    $custom_end   = isset($_POST['end']) ? sanitize_text_field(wp_unslash($_POST['end'])) : '';

    $where = "";
    $date_re = '/^\d{4}-\d{2}-\d{2}$/';
    if ($range === 'custom' && preg_match($date_re, $custom_start) && preg_match($date_re, $custom_end)) {
        $where = $wpdb->prepare("AND date BETWEEN %s AND %s", $custom_start, $custom_end);
    } else {
        $days = intval($range); if ($days <= 0) $days = 7; $days = min(365, $days);
        $where = $wpdb->prepare("AND date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
    }

    // Query Top 50 (Sama, pakai post_title)
    $query = "
        SELECT 
            p.post_title, 
            p.ID as post_id, 
            SUM(s.views) as total_views, 
            SUM(s.visitors) as total_visitors
        FROM $table_stats s
        JOIN $table_posts p ON s.post_id = p.ID
        WHERE p.post_status = 'publish' 
        $where
        GROUP BY s.post_id
        ORDER BY total_views DESC
        LIMIT 50
    ";

    $results = $wpdb->get_results($query);
    wp_send_json_success($results);
});