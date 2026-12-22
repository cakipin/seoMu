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
