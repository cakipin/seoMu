<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 📊 SEOMu HYBRID ANALYTICS (GA4 Live Data API v1 + Native Local Fallback)
 * -----------------------------------------------------------------------------
 * 1. Jika GA4 Property ID (angka) & Service Account JSON (terenkripsi AES-256-GCM)
 *    tersedia, data ditarik langsung dari analyticsdata.googleapis.com.
 * 2. JWT RS256 ditandatangani murni via PHP openssl_sign (tanpa Composer/SDK).
 * 3. Token OAuth2 di-cache ~55 menit & laporan GA4 di-cache 15 menit (Transient).
 * 4. Jika belum dikonfigurasi atau API error, otomatis fallback ke tabel lokal.
 * -----------------------------------------------------------------------------
 */

if ( ! function_exists( 'seomu_b64url' ) ) {
    function seomu_b64url( $data ) {
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
    }
}

if ( ! function_exists( 'seomu_parse_ga4_sa' ) ) {
    function seomu_parse_ga4_sa( $raw_json ) {
        $raw_json = trim( (string) $raw_json );
        if ( $raw_json === '' ) return new WP_Error( 'sa_empty', 'Service Account JSON kosong.' );

        $data = json_decode( $raw_json, true );
        if ( ! is_array( $data ) || empty( $data['client_email'] ) || empty( $data['private_key'] ) ) {
            return new WP_Error( 'sa_invalid', 'Format JSON tidak valid (wajib memiliki client_email & private_key).' );
        }
        return [
            'client_email' => (string) $data['client_email'],
            'private_key'  => str_replace( '\\n', "\n", (string) $data['private_key'] ),
            'token_uri'    => ! empty( $data['token_uri'] ) ? (string) $data['token_uri'] : 'https://oauth2.googleapis.com/token',
        ];
    }
}

if ( ! function_exists( 'seomu_ga4_build_jwt' ) ) {
    function seomu_ga4_build_jwt( $sa ) {
        if ( ! function_exists( 'openssl_sign' ) ) {
            return new WP_Error( 'no_openssl', 'Ekstensi PHP OpenSSL tidak aktif.' );
        }
        $now     = time();
        $header  = seomu_b64url( json_encode( [ 'alg' => 'RS256', 'typ' => 'JWT' ] ) );
        $payload = seomu_b64url( json_encode( [
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
            'aud'   => $sa['token_uri'],
            'iat'   => $now,
            'exp'   => $now + 3600,
        ] ) );
        $unsigned = $header . '.' . $payload;
        $sig      = '';
        $ok       = @openssl_sign( $unsigned, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256 );
        if ( ! $ok ) {
            return new WP_Error( 'jwt_sign_fail', 'Gagal menandatangani JWT (cek private_key Service Account).' );
        }
        return $unsigned . '.' . seomu_b64url( $sig );
    }
}

if ( ! function_exists( 'seomu_ga4_get_access_token' ) ) {
    function seomu_ga4_get_access_token( $sa, $force_refresh = false ) {
        $cache_key = 'seomu_ga4_tok_' . md5( $sa['client_email'] );
        if ( ! $force_refresh ) {
            $cached = get_transient( $cache_key );
            if ( is_string( $cached ) && $cached !== '' ) return $cached;
        }

        $jwt = seomu_ga4_build_jwt( $sa );
        if ( is_wp_error( $jwt ) ) return $jwt;

        $res = wp_remote_post( $sa['token_uri'], [
            'timeout' => 15,
            'headers' => [ 'Content-Type' => 'application/x-www-form-urlencoded' ],
            'body'    => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ],
        ] );
        if ( is_wp_error( $res ) ) return $res;

        $code = wp_remote_retrieve_response_code( $res );
        $body = json_decode( wp_remote_retrieve_body( $res ), true );
        if ( $code !== 200 || empty( $body['access_token'] ) ) {
            $msg = isset( $body['error_description'] ) ? (string) $body['error_description'] : "OAuth HTTP $code";
            return new WP_Error( 'oauth_fail', $msg );
        }

        $token = (string) $body['access_token'];
        set_transient( $cache_key, $token, 55 * MINUTE_IN_SECONDS );
        return $token;
    }
}

if ( ! function_exists( 'seomu_ga4_run_report' ) ) {
    function seomu_ga4_run_report( $property_id, $token, $payload ) {
        $url = 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode( $property_id ) . ':runReport';
        $res = wp_remote_post( $url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body' => json_encode( $payload ),
        ] );
        if ( is_wp_error( $res ) ) return $res;

        $code = wp_remote_retrieve_response_code( $res );
        $body = json_decode( wp_remote_retrieve_body( $res ), true );
        if ( $code !== 200 ) {
            $msg = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : "GA4 API HTTP $code";
            return new WP_Error( 'ga4_api_error', $msg );
        }
        return is_array( $body ) ? $body : [];
    }
}

if ( ! function_exists( 'seomu_ga4_fetch_dashboard_data' ) ) {
    function seomu_ga4_fetch_dashboard_data( $property_id, $sa_json, $days = 7, $force_refresh = false ) {
        $is_all = ( $days === 'all' );
        $days   = $is_all ? 'all' : ( in_array( intval( $days ), [ 7, 30, 90 ], true ) ? intval( $days ) : 7 );
        $cache_key = 'seomu_ga4_rep_' . md5( $property_id . '|' . $days );
        if ( ! $force_refresh ) {
            $cached = get_transient( $cache_key );
            if ( is_array( $cached ) ) return $cached;
        }

        $sa = seomu_parse_ga4_sa( $sa_json );
        if ( is_wp_error( $sa ) ) return $sa;

        $token = seomu_ga4_get_access_token( $sa, $force_refresh );
        if ( is_wp_error( $token ) ) return $token;

        $date_range = [ [ 'startDate' => $is_all ? '2020-01-01' : ( $days . 'daysAgo' ), 'endDate' => 'today' ] ];

        // 1. Trend + KPI
        $trend_res = seomu_ga4_run_report( $property_id, $token, [
            'dateRanges' => $date_range,
            'dimensions' => [ [ 'name' => 'date' ] ],
            'metrics'    => [
                [ 'name' => 'screenPageViews' ],
                [ 'name' => 'activeUsers' ],
                [ 'name' => 'sessions' ],
                [ 'name' => 'averageSessionDuration' ],
                [ 'name' => 'bounceRate' ],
            ],
            'orderBys' => [ [ 'dimension' => [ 'dimensionName' => 'date' ] ] ],
        ] );
        if ( is_wp_error( $trend_res ) ) return $trend_res;

        $labels = []; $views = []; $users = [];
        $tot_pv = 0; $tot_uv = 0; $tot_sess = 0; $dur_sum = 0; $bounce_sum = 0; $row_cnt = 0;
        foreach ( ( $trend_res['rows'] ?? [] ) as $row ) {
            $d = (string) ( $row['dimensionValues'][0]['value'] ?? '' );
            $labels[] = strlen( $d ) === 8 ? date( 'd M', strtotime( $d ) ) : $d;
            $pv = intval( $row['metricValues'][0]['value'] ?? 0 );
            $uv = intval( $row['metricValues'][1]['value'] ?? 0 );
            $ss = intval( $row['metricValues'][2]['value'] ?? 0 );
            $views[] = $pv; $users[] = $uv;
            $tot_pv += $pv; $tot_uv += $uv; $tot_sess += $ss;
            $dur_sum += floatval( $row['metricValues'][3]['value'] ?? 0 );
            $bounce_sum += floatval( $row['metricValues'][4]['value'] ?? 0 );
            $row_cnt++;
        }

        // 2. Top Pages
        $pages_res = seomu_ga4_run_report( $property_id, $token, [
            'dateRanges' => $date_range,
            'dimensions' => [ [ 'name' => 'pageTitle' ], [ 'name' => 'pagePath' ] ],
            'metrics'    => [ [ 'name' => 'screenPageViews' ], [ 'name' => 'activeUsers' ] ],
            'orderBys'   => [ [ 'metric' => [ 'metricName' => 'screenPageViews' ], 'desc' => true ] ],
            'limit'      => 10,
        ] );
        $top_pages = [];
        if ( ! is_wp_error( $pages_res ) ) {
            foreach ( ( $pages_res['rows'] ?? [] ) as $row ) {
                $top_pages[] = [
                    'title' => (string) ( $row['dimensionValues'][0]['value'] ?? '(Tanpa Judul)' ),
                    'path'  => (string) ( $row['dimensionValues'][1]['value'] ?? '/' ),
                    'views' => intval( $row['metricValues'][0]['value'] ?? 0 ),
                    'users' => intval( $row['metricValues'][1]['value'] ?? 0 ),
                ];
            }
        }

        // 3. Traffic Sources
        $src_res = seomu_ga4_run_report( $property_id, $token, [
            'dateRanges' => $date_range,
            'dimensions' => [ [ 'name' => 'sessionDefaultChannelGroup' ] ],
            'metrics'    => [ [ 'name' => 'sessions' ] ],
            'orderBys'   => [ [ 'metric' => [ 'metricName' => 'sessions' ], 'desc' => true ] ],
            'limit'      => 6,
        ] );
        $sources = [];
        if ( ! is_wp_error( $src_res ) ) {
            foreach ( ( $src_res['rows'] ?? [] ) as $row ) {
                $sources[] = [
                    'label' => (string) ( $row['dimensionValues'][0]['value'] ?? 'Other' ),
                    'value' => intval( $row['metricValues'][0]['value'] ?? 0 ),
                ];
            }
        }

        // 4. Devices
        $dev_res = seomu_ga4_run_report( $property_id, $token, [
            'dateRanges' => $date_range,
            'dimensions' => [ [ 'name' => 'deviceCategory' ] ],
            'metrics'    => [ [ 'name' => 'sessions' ] ],
            'orderBys'   => [ [ 'metric' => [ 'metricName' => 'sessions' ], 'desc' => true ] ],
            'limit'      => 5,
        ] );
        $devices = [];
        if ( ! is_wp_error( $dev_res ) ) {
            foreach ( ( $dev_res['rows'] ?? [] ) as $row ) {
                $devices[] = [
                    'label' => ucfirst( (string) ( $row['dimensionValues'][0]['value'] ?? 'other' ) ),
                    'value' => intval( $row['metricValues'][0]['value'] ?? 0 ),
                ];
            }
        }

        $data = [
            'source'    => 'ga4',
            'range'     => $days,
            'notice'    => '',
            'kpis'      => [
                'pageviews' => $tot_pv,
                'users'     => $tot_uv,
                'sessions'  => $tot_sess,
                'avg_dur'   => $row_cnt > 0 ? round( $dur_sum / $row_cnt ) : 0,
                'bounce'    => $row_cnt > 0 ? round( ( $bounce_sum / $row_cnt ) * 100, 1 ) : 0,
            ],
            'chart'     => [ 'labels' => $labels, 'views' => $views, 'users' => $users ],
            'top_pages' => $top_pages,
            'sources'   => $sources,
            'devices'   => $devices,
        ];

        set_transient( $cache_key, $data, 15 * MINUTE_IN_SECONDS );
        return $data;
    }
}

if ( ! function_exists( 'seomu_native_fetch_dashboard_data' ) ) {
    function seomu_native_fetch_dashboard_data( $days = 7, $notice = '' ) {
        global $wpdb;
        $is_all = ( $days === 'all' );
        $days   = $is_all ? 'all' : ( in_array( intval( $days ), [ 7, 30, 90 ], true ) ? intval( $days ) : 7 );

        $table_stats = $wpdb->prefix . 'seomu_stats';
        $table_posts = $wpdb->prefix . 'seomu_post_stats';
        $table_wp    = $wpdb->prefix . 'posts';

        if ( $is_all ) {
            $rows = $wpdb->get_results( "SELECT date, pageviews, visitors FROM $table_stats ORDER BY date ASC" );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT date, pageviews, visitors FROM $table_stats WHERE date >= DATE_SUB(CURDATE(), INTERVAL %d DAY) ORDER BY date ASC",
                $days
            ) );
        }

        $labels = []; $views = []; $users = [];
        $tot_pv = 0; $tot_uv = 0;
        if ( ! empty( $rows ) ) {
            foreach ( $rows as $r ) {
                $labels[] = date( 'd M', strtotime( $r->date ) );
                $pv = intval( $r->pageviews );
                $uv = intval( $r->visitors );
                $views[] = $pv; $users[] = $uv;
                $tot_pv += $pv; $tot_uv += $uv;
            }
        } else {
            $labels[] = date( 'd M' ); $views[] = 0; $users[] = 0;
        }

        if ( $is_all ) {
            $top_rows = $wpdb->get_results(
                "SELECT p.post_title, p.ID, SUM(s.views) AS views, SUM(s.visitors) AS users
                 FROM $table_posts s
                 JOIN $table_wp p ON s.post_id = p.ID
                 WHERE p.post_status = 'publish'
                 GROUP BY s.post_id
                 ORDER BY views DESC
                 LIMIT 50"
            );
        } else {
            $top_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.post_title, p.ID, SUM(s.views) AS views, SUM(s.visitors) AS users
                 FROM $table_posts s
                 JOIN $table_wp p ON s.post_id = p.ID
                 WHERE p.post_status = 'publish' AND s.date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
                 GROUP BY s.post_id
                 ORDER BY views DESC
                 LIMIT 10",
                $days
            ) );
        }

        $top_pages = [];
        foreach ( ( $top_rows ?: [] ) as $tr ) {
            $top_pages[] = [
                'title' => (string) $tr->post_title,
                'path'  => (string) wp_parse_url( get_permalink( intval( $tr->ID ) ), PHP_URL_PATH ),
                'views' => intval( $tr->views ),
                'users' => intval( $tr->users ),
            ];
        }

        return [
            'source'    => 'native',
            'range'     => $days,
            'notice'    => (string) $notice,
            'kpis'      => [
                'pageviews' => $tot_pv,
                'users'     => $tot_uv,
                'sessions'  => null,
                'avg_dur'   => null,
                'bounce'    => null,
            ],
            'chart'     => [ 'labels' => $labels, 'views' => $views, 'users' => $users ],
            'top_pages' => $top_pages,
            'sources'   => [],
            'devices'   => [],
        ];
    }
}

// AJAX 1: Test Koneksi GA4
add_action( 'wp_ajax_seomu_ga4_test_connection', function() {
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Forbidden' );
    check_ajax_referer( 'seomu_nonce', 'nonce' );

    $prop_id = isset( $_POST['property_id'] ) ? preg_replace( '/\D/', '', wp_unslash( (string) $_POST['property_id'] ) ) : '';
    if ( $prop_id === '' ) $prop_id = preg_replace( '/\D/', '', (string) get_option( 'seomu_ga4_property_id', '' ) );

    $sa_json = isset( $_POST['sa_json'] ) ? trim( wp_unslash( (string) $_POST['sa_json'] ) ) : '';
    if ( $sa_json === '' ) $sa_json = seomu_get_secret( 'seomu_ga4_service_account_json' );

    if ( $prop_id === '' ) wp_send_json_error( 'GA4 Property ID (angka) masih kosong.' );
    if ( $sa_json === '' ) wp_send_json_error( 'Service Account JSON masih kosong.' );

    $sa = seomu_parse_ga4_sa( $sa_json );
    if ( is_wp_error( $sa ) ) wp_send_json_error( $sa->get_error_message() );

    $token = seomu_ga4_get_access_token( $sa, true );
    if ( is_wp_error( $token ) ) wp_send_json_error( 'Gagal OAuth: ' . $token->get_error_message() );

    $probe = seomu_ga4_run_report( $prop_id, $token, [
        'dateRanges' => [ [ 'startDate' => '7daysAgo', 'endDate' => 'today' ] ],
        'metrics'    => [ [ 'name' => 'activeUsers' ] ],
    ] );
    if ( is_wp_error( $probe ) ) wp_send_json_error( 'Gagal GA4 API: ' . $probe->get_error_message() );

    $users = intval( $probe['rows'][0]['metricValues'][0]['value'] ?? 0 );
    wp_send_json_success( 'Terhubung ke GA4 Property ' . $prop_id . ' (Active Users 7h: ' . $users . ')' );
} );

// AJAX 2: Get Hybrid Analytics Data (GA4 -> fallback Native)
add_action( 'wp_ajax_seomu_get_hybrid_analytics', function() {
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Forbidden' );
    check_ajax_referer( 'seomu_nonce', 'nonce' );

    $range_str = isset( $_POST['range'] ) ? trim( wp_unslash( (string) $_POST['range'] ) ) : '7';
    if ( $range_str === 'all' ) {
        $days = 'all';
    } else {
        $range_raw = intval( $range_str );
        $days      = in_array( $range_raw, [ 7, 30, 90 ], true ) ? $range_raw : 7;
    }
    $refresh   = ! empty( $_POST['refresh'] );
    $src_raw   = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['source'] ) ) : 'auto';
    $src_mode  = in_array( $src_raw, [ 'auto', 'native', 'ga4' ], true ) ? $src_raw : 'auto';

    if ( $src_mode === 'native' ) {
        wp_send_json_success( seomu_native_fetch_dashboard_data( $days, '' ) );
    }

    $prop_id = preg_replace( '/\D/', '', (string) get_option( 'seomu_ga4_property_id', '' ) );
    $sa_json = seomu_get_secret( 'seomu_ga4_service_account_json' );

    if ( $prop_id !== '' && $sa_json !== '' ) {
        $ga4 = seomu_ga4_fetch_dashboard_data( $prop_id, $sa_json, $days, $refresh );
        if ( ! is_wp_error( $ga4 ) ) {
            wp_send_json_success( $ga4 );
        }
        wp_send_json_success( seomu_native_fetch_dashboard_data(
            $days,
            'GA4 gagal (' . $ga4->get_error_message() . ') — menampilkan fallback statistik lokal.'
        ) );
    }

    wp_send_json_success( seomu_native_fetch_dashboard_data(
        $days,
        'Mode lokal aktif. Klik tombol Setting GA4 di kanan atas untuk menghubungkan statistik GA4 live.'
    ) );
} );

// =============================================================================
// WP DASHBOARD WELCOME PANEL REPLACEMENT (Only when Analytics switch is ON)
// =============================================================================
add_action( 'wp_dashboard_setup', function() {
    if ( ! get_option( 'seomu_enable_analytics' ) || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    remove_action( 'welcome_panel', 'wp_welcome_panel' );
    add_action( 'welcome_panel', 'seomu_render_wp_welcome_analytics' );
} );

// Pastikan Welcome Panel tetap terlihat bagi admin saat Analytics aktif
add_filter( 'get_user_metadata', function( $value, $object_id, $meta_key ) {
    if ( $meta_key === 'show_welcome_panel' && is_admin() && get_option( 'seomu_enable_analytics' ) && current_user_can( 'manage_options' ) ) {
        return 1;
    }
    return $value;
}, 10, 3 );

if ( ! function_exists( 'seomu_render_wp_welcome_analytics' ) ) {
    function seomu_render_wp_welcome_analytics() {
        $ajax_url = admin_url( 'admin-ajax.php' );
        $nonce    = wp_create_nonce( 'seomu_nonce' );
        $full_url = admin_url( 'admin.php?page=seomu-analytics' );
        ?>
        <div class="seomu-wp-dash" style="background:#fff; padding:18px 22px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
            <style>
                #welcome-panel.welcome-panel { background: #fff !important; border: 1px solid #dcdcde !important; border-radius: 6px !important; padding: 0 !important; }
                #welcome-panel .welcome-panel-close { display: none !important; }
                .seomu-wpd-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
                .seomu-wpd-title { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
                .seomu-wpd-title h2 { margin: 0; font-size: 16px; font-weight: 700; color: #1d2327; }
                .seomu-wpd-badge { padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
                .seomu-wpd-badge.is-ga4 { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
                .seomu-wpd-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px; }
                .seomu-wpd-kpi { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 9px 12px; }
                .seomu-wpd-kpi small { display: block; font-size: 10.5px; text-transform: uppercase; color: #646970; font-weight: 600; }
                .seomu-wpd-kpi strong { display: block; font-size: 18px; color: #1d2327; margin-top: 2px; }
                .seomu-wpd-chart { width: 100%; height: 150px; border: 1px solid #f0f0f1; border-radius: 6px; background: #fcfcfd; padding: 6px; box-sizing: border-box; }
                .seomu-wpd-switch { display: inline-flex; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; background: #f8fafc; }
                .seomu-wpd-switch button { border: none; background: transparent; padding: 2px 9px; font-size: 11px; font-weight: 600; color: #475569; cursor: pointer; line-height: 1.4; }
                .seomu-wpd-switch button.is-active { background: #2271b1; color: #fff; }
                @media (max-width: 960px) { .seomu-wpd-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
            </style>
            <div class="seomu-wpd-head">
                <div class="seomu-wpd-title">
                    <h2>📊 Statistik Website</h2>
                    <span id="seomu-wpd-source" class="seomu-wpd-badge">Memuat...</span>
                </div>
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <select id="seomu-wpd-range" style="border-radius:6px; height:30px; font-size:12px;">
                        <option value="7">7 Hari</option>
                        <option value="30">30 Hari</option>
                        <option value="90">90 Hari</option>
                        <option value="all">All</option>
                    </select>
                    <a href="<?php echo esc_url( $full_url ); ?>" class="button button-primary" style="border-radius:6px; height:30px; line-height:28px;">Lihat Detail →</a>
                </div>
            </div>
            <div class="seomu-wpd-kpis">
                <div class="seomu-wpd-kpi"><small>Pageviews</small><strong id="wpd-pv">-</strong></div>
                <div class="seomu-wpd-kpi"><small>Users / Visitors</small><strong id="wpd-uv">-</strong></div>
                <div class="seomu-wpd-kpi"><small>Sessions</small><strong id="wpd-sess">-</strong></div>
                <div class="seomu-wpd-kpi"><small>Avg. Duration</small><strong id="wpd-dur">-</strong></div>
                <div class="seomu-wpd-kpi"><small>Bounce Rate</small><strong id="wpd-bounce">-</strong></div>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:6px;"><div class="seomu-wpd-switch" role="group" aria-label="Sumber Data"><button type="button" data-wpd-src="auto" class="is-active">GA4</button><button type="button" data-wpd-src="native">Lokal</button></div><div class="seomu-wpd-switch" role="group" aria-label="Mode Grafik"><button type="button" data-wpd-mode="bar" class="is-active">Bar</button><button type="button" data-wpd-mode="line">Line</button></div></div>
            <div id="seomu-wpd-chart" class="seomu-wpd-chart"><div style="text-align:center; padding-top:58px; color:#646970; font-size:12px;">Memuat grafik statistik...</div></div>
        </div>
        <script>
        jQuery(document).ready(function($){
            var ajaxUrl = '<?php echo esc_url( $ajax_url ); ?>';
            var nonce   = '<?php echo esc_js( $nonce ); ?>';
            function fmtNum(v){ return (v===null||typeof v==='undefined') ? '—' : Number(v).toLocaleString('id-ID'); }
            function fmtDur(s){ if(s===null||typeof s==='undefined') return '—'; s=Math.round(Number(s)); return Math.floor(s/60)+'m '+(s%60)+'s'; }
            var wpdMode = 'bar', wpdSource = 'auto', wpdData = null;
            function renderChart(labels, views, users){
                var box = document.getElementById('seomu-wpd-chart'); if (!box) return;
                if (!labels || !labels.length) { box.innerHTML = '<div style="text-align:center;padding-top:58px;color:#646970;font-size:12px;">Belum ada data grafik.</div>'; return; }
                var w = Math.max(420, box.clientWidth - 16), h = 134, padL = 34, padR = 12, padT = 16, padB = 22;
                var plotW = w - padL - padR, plotH = h - padT - padB;
                var maxV = Math.max(1, Math.max.apply(null, views.concat(users)));
                var n = labels.length, slotW = plotW / n;
                var barW = Math.min(28, Math.max(4, slotW * 0.28));
                function cx(i){ return padL + slotW*i + slotW/2; }
                function cy(val){ return padT + plotH*(1 - val/maxV); }
                var ns = 'http://www.w3.org/2000/svg';
                var svg = document.createElementNS(ns,'svg'); svg.setAttribute('viewBox','0 0 '+w+' '+h); svg.setAttribute('style','width:100%;height:100%;display:block;');
                [0,0.5,1].forEach(function(f){ var y=padT+plotH*(1-f); var ln=document.createElementNS(ns,'line'); ln.setAttribute('x1',padL); ln.setAttribute('x2',w-padR); ln.setAttribute('y1',y); ln.setAttribute('y2',y); ln.setAttribute('stroke','#e5e7eb'); svg.appendChild(ln); var tx=document.createElementNS(ns,'text'); tx.setAttribute('x',padL-6); tx.setAttribute('y',y+3); tx.setAttribute('text-anchor','end'); tx.setAttribute('font-size','9.5'); tx.setAttribute('fill','#646970'); tx.textContent=Math.round(maxV*f); svg.appendChild(tx); });
                function addBar(x, val, color){ var bh=Math.max(val>0?4:0, plotH*(val/maxV)); var by=padT+plotH-bh; var r=document.createElementNS(ns,'rect'); r.setAttribute('x',x); r.setAttribute('y',by); r.setAttribute('width',barW); r.setAttribute('height',bh); r.setAttribute('rx','3'); r.setAttribute('fill',color); r.setAttribute('fill-opacity','0.88'); svg.appendChild(r); if(n<=14 && val>0){ var vt=document.createElementNS(ns,'text'); vt.setAttribute('x',x+barW/2); vt.setAttribute('y',Math.max(10,by-3)); vt.setAttribute('text-anchor','middle'); vt.setAttribute('font-size','9.5'); vt.setAttribute('font-weight','700'); vt.setAttribute('fill',color); vt.textContent=val; svg.appendChild(vt); } }
                if (wpdMode === 'bar') {
                    for(var i=0;i<n;i++){ var c=cx(i); addBar(c-barW-2, views[i]||0, '#2271b1'); addBar(c+2, users[i]||0, '#059669'); }
                } else {
                    function addLine(arr, color, dashed){
                        if(n>1){ var pts=arr.map(function(val,i){ return cx(i).toFixed(1)+','+cy(val||0).toFixed(1); }).join(' '); var pl=document.createElementNS(ns,'polyline'); pl.setAttribute('fill','none'); pl.setAttribute('stroke',color); pl.setAttribute('stroke-width','2'); if(dashed) pl.setAttribute('stroke-dasharray','4 3'); pl.setAttribute('points',pts); svg.appendChild(pl); }
                        arr.forEach(function(val,i){ var px=cx(i), py=cy(val||0); var dot=document.createElementNS(ns,'circle'); dot.setAttribute('cx',px); dot.setAttribute('cy',py); dot.setAttribute('r','3.5'); dot.setAttribute('fill',color); dot.setAttribute('stroke','#fff'); dot.setAttribute('stroke-width','1.2'); svg.appendChild(dot); if(n<=14 && (val||0)>0){ var vt=document.createElementNS(ns,'text'); vt.setAttribute('x',px); vt.setAttribute('y',Math.max(10,py-6)); vt.setAttribute('text-anchor','middle'); vt.setAttribute('font-size','9.5'); vt.setAttribute('font-weight','700'); vt.setAttribute('fill',color); vt.textContent=val; svg.appendChild(vt); } });
                    }
                    addLine(views, '#2271b1', false);
                    addLine(users, '#059669', true);
                }
                var every = Math.max(1, Math.ceil(n / 7));
                labels.forEach(function(lb,i){ if(i%every!==0 && i!==n-1) return; var tx=document.createElementNS(ns,'text'); tx.setAttribute('x',cx(i)); tx.setAttribute('y',h-5); tx.setAttribute('text-anchor','middle'); tx.setAttribute('font-size','9.5'); tx.setAttribute('fill','#646970'); tx.textContent=lb; svg.appendChild(tx); });
                box.innerHTML=''; box.appendChild(svg);
            }
            function loadWpd(){
                $('#seomu-wpd-source').text('Memuat...').removeClass('is-ga4');
                $.post(ajaxUrl, {action:'seomu_get_hybrid_analytics', nonce:nonce, range:$('#seomu-wpd-range').val(), source:wpdSource, refresh:0}, function(r){
                    if (!r.success || !r.data) return;
                    var d = r.data;
                    $('#seomu-wpd-source').text(d.source==='ga4'?'GA4 Live':'Native Lokal').toggleClass('is-ga4', d.source==='ga4');
                    $('#wpd-pv').text(fmtNum(d.kpis.pageviews));
                    $('#wpd-uv').text(fmtNum(d.kpis.users));
                    $('#wpd-sess').text(fmtNum(d.kpis.sessions));
                    $('#wpd-dur').text(fmtDur(d.kpis.avg_dur));
                    $('#wpd-bounce').text(d.kpis.bounce===null?'—':d.kpis.bounce+'%');
                    wpdData = d.chart;
                    renderChart(d.chart.labels, d.chart.views, d.chart.users);
                });
            }
            $(document).on('click', '.seomu-wpd-switch button[data-wpd-mode]', function(){ wpdMode=$(this).attr('data-wpd-mode'); $('.seomu-wpd-switch button[data-wpd-mode]').removeClass('is-active'); $(this).addClass('is-active'); if(wpdData) renderChart(wpdData.labels, wpdData.views, wpdData.users); });
            $(document).on('click', '.seomu-wpd-switch button[data-wpd-src]', function(){ wpdSource=$(this).attr('data-wpd-src'); $('.seomu-wpd-switch button[data-wpd-src]').removeClass('is-active'); $(this).addClass('is-active'); loadWpd(); });
            $('#seomu-wpd-range').change(loadWpd);
            loadWpd();
        });
        </script>
        <?php
    }
}
