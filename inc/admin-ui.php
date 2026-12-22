<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'seomu_get_404_logs_safe' ) ) {
    function seomu_get_404_logs_safe() {
        $logs = get_option( 'seomu_404_logs', [] );

        if ( ! is_array( $logs ) ) {
            return [];
        }

        $safe_logs = [];
        foreach ( $logs as $log ) {
            if ( ! is_array( $log ) ) {
                continue;
            }

            $safe_logs[] = [
                'time' => isset( $log['time'] ) ? (string) $log['time'] : '',
                'url'  => isset( $log['url'] ) ? (string) $log['url'] : '',
                'ref'  => isset( $log['ref'] ) ? (string) $log['ref'] : '',
                'ip'   => isset( $log['ip'] ) ? (string) $log['ip'] : '',
            ];
        }

        return $safe_logs;
    }
}

// 1. MENU ADMIN
add_action('admin_menu', function() {
    add_menu_page('SEOMu Pro', 'SEOMu Pro', 'manage_options', 'seomu-pro', 'seomu_render_dashboard', 'dashicons-superhero', 99);
    if ( get_option( 'seomu_enable_analytics' ) ) {
        add_menu_page('Analytics', 'Analytics', 'manage_options', 'seomu-analytics', 'seomu_render_dashboard', 'dashicons-chart-bar', 3);
    }
});

// 2. RENDER DASHBOARD PLUGIN
function seomu_render_dashboard() {
    $ajax_url_safe = admin_url('admin-ajax.php');
    $feat_keys = [
        'seomu_enable_ai_meta', 'seomu_enable_ai_image', 'seomu_enable_tags', 'seomu_enable_rewrite',
        'seomu_enable_watermark', 'seomu_enable_webp', 'seomu_enable_cf_auto', 'seomu_enable_interlinks',
        'seomu_enable_autolink_titles', 'seomu_enable_silo_interlinks', 'seomu_enable_indexnow',
        'seomu_enable_404', 'seomu_enable_redirect', 'seomu_enable_bulk_tools', 'seomu_enable_analytics',
        'seomu_enable_seo_head', 'seomu_enable_og_tags', 'seomu_enable_schema', 'seomu_enable_news_sitemap', 'seomu_enable_core_sitemap'
    ];
    $active_count = 0;
    foreach ( $feat_keys as $k ) {
        if ( get_option( $k ) ) $active_count++;
    }
    $ai_provider  = get_option( 'seomu_ai_provider', 'gemini' );
    $ai_key_set   = seomu_has_secret( 'seomu_gemini_api_key' ) || seomu_has_secret( 'seomu_groq_api_key' );
    $cf_set       = ! empty( get_option( 'seomu_cf_zone_id' ) ) && seomu_has_secret( 'seomu_cf_api_token' );
    $indexnow_key = (string) get_option( 'seomu_indexnow_key', '' );
    $logs_404     = seomu_get_404_logs_safe();
    $log_count    = count( $logs_404 );
    ?>
    <?php $is_standalone_analytics = ( isset( $_GET['page'] ) && $_GET['page'] === 'seomu-analytics' ); ?>
    <div class="wrap seomu-wrap<?php echo $is_standalone_analytics ? ' is-standalone-analytics' : ''; ?>">

        <style>
            /* --- GLOBAL STYLES (COMPACT & CACHE-PROOF) --- */
            .seomu-wrap { max-width: 1180px; margin: 16px auto; background: #fff; border: 1px solid #ccd0d4; padding: 0; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.04); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
            .seomu-header { padding: 14px 22px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; background: #fcfcfc; gap: 12px; flex-wrap: wrap; }
            .seomu-header h1 { margin: 0; color: #2271b1; font-size: 20px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
            .version-tag { background: #e5f5fa; color: #0085ba; padding: 2px 8px; border-radius: 12px; font-size: 11px; border: 1px solid #b5e3f2; font-weight: 600; }
            .credit-tag { font-size: 10.5px; font-weight: normal; color: #64748b; margin: 2px 0 0 2px; line-height: 1.4; }
            .credit-tag a { color: #2271b1; text-decoration: none; font-weight: 600; }
            .credit-tag a:hover { text-decoration: underline; }
            .credit-readme-link { display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; color: #475569; text-decoration: none; margin: 2px 0 0 2px; font-weight: 600; }
            .credit-readme-link:hover { color: #2271b1; text-decoration: underline; }

            /* TABS */
            .seomu-tabs { display: flex; background: #f6f7f7; border-bottom: 1px solid #c3c4c7; padding: 0; flex-wrap: wrap; }
            .seomu-tab-btn { padding: 11px 16px; border: none; background: transparent; cursor: pointer; font-size: 13px; font-weight: 600; color: #50575e; border-right: 1px solid #e5e7eb; outline: none; transition: 0.15s; display: inline-flex; align-items: center; gap: 6px; line-height: 1.2; }
            .seomu-tab-btn .dashicons { font-size: 16px; width: 16px; height: 16px; line-height: 16px; }
            .seomu-tab-btn:hover { background: #fff; color: #2271b1; }
            .seomu-tab-btn.active { background: #fff; color: #2271b1; border-bottom: 2px solid #2271b1; margin-bottom: -1px; }

            /* LAYOUT */
            .seomu-content-wrap { padding: 20px 22px; min-height: 400px; background: #fff; }
            .seomu-tab-pane { display: none; animation: seomuFade 0.2s ease; }
            .seomu-tab-pane.active { display: block; }
            @keyframes seomuFade { from { opacity: 0; transform: translateY(3px); } to { opacity: 1; transform: translateY(0); } }

            /* --- COMPACT DASHBOARD STATUS (3x2) --- */
            .dash-status-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
            .dash-status-card { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 12px 14px; display: flex; align-items: center; gap: 11px; min-width: 0; }
            .dash-status-card .dsc-icon { font-size: 22px; line-height: 1; flex-shrink: 0; }
            .dash-status-card .dsc-info { min-width: 0; }
            .dash-status-card .dsc-info h4 { margin: 0 0 2px; font-size: 11px; text-transform: uppercase; color: #646970; font-weight: 600; letter-spacing: 0.3px; }
            .dash-status-card .dsc-info .dsc-val { font-size: 13.5px; font-weight: 700; color: #1d2327; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .dash-status-card .dsc-info .dsc-val.on { color: #059669; }
            .dash-status-card .dsc-info .dsc-val.off { color: #64748b; }
            .dash-quicklinks { display: flex; flex-wrap: wrap; gap: 8px; }
            .dash-quicklinks a.button { display: inline-flex; align-items: center; gap: 5px; text-decoration: none; height: 32px; line-height: 1; }
            .dash-quicklinks a.button .dashicons { font-size: 15px; width: 15px; height: 15px; line-height: 15px; margin: 0; }

            /* COMPACT CARDS & FORMS */
            .seomu-card { border: 1px solid #dcdcde; background: #fff; padding: 16px 18px; border-radius: 6px; margin-bottom: 14px; }
            .seomu-card:last-child { margin-bottom: 0; }
            .seomu-card h3 { margin: 0 0 12px; padding-bottom: 10px; border-bottom: 1px solid #f0f0f1; font-size: 14px; color: #1d2327; }
            .form-table th { width: 190px; font-weight: 600; padding: 10px 10px 10px 0; font-size: 13px; }
            .form-table td { padding: 8px 0; }
            .seomu-input, .seomu-select { width: 100%; padding: 6px 10px; border: 1px solid #8c8f94; border-radius: 4px; font-size: 13px; }
            .code-box { font-family: monospace; background: #f9fafb; font-size: 12px; color: #2c3338; }
            .desc-text { font-size: 11.5px; color: #646970; margin: 4px 0 0; font-style: italic; }
            .seomu-inline-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
            .seomu-inline-row .seomu-input { flex: 1; min-width: 180px; }

            /* COMPACT TOGGLES (3-COLUMN) */
            .toggle-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
            .toggle-item { border: 1px solid #e5e7eb; padding: 10px 12px; border-radius: 6px; display: flex; flex-direction: column; justify-content: center; background: #fafafa; min-height: 46px; }
            .toggle-row { display: flex; justify-content: space-between; width: 100%; align-items: center; gap: 8px; }
            .toggle-row span { font-size: 12.5px; font-weight: 600; color: #1d2327; line-height: 1.3; }
            .toggle-sub { width: 100%; margin-top: 8px; border-top: 1px dashed #e2e8f0; padding-top: 6px; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
            .switch { position: relative; display: inline-block; width: 38px; height: 20px; flex-shrink: 0; }
            .switch input { opacity: 0; width: 0; height: 0; }
            .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #cbd5e1; transition: .2s; border-radius: 34px; }
            .slider:before { position: absolute; content: ""; height: 14px; width: 14px; left: 3px; bottom: 3px; background-color: white; transition: .2s; border-radius: 50%; }
            input:checked + .slider { background-color: #2271b1; }
            input:checked + .slider:before { transform: translateX(18px); }

            .console-log { background: #1e1e1e; color: #0f0; font-family: monospace; padding: 12px; height: 220px; overflow-y: auto; margin-top: 12px; border-radius: 5px; font-size: 12px; }
            .seomu-wrap .button { border-radius: 6px !important; }
            .btn-large { padding: 4px 12px !important; font-size: 12.5px !important; min-height: 32px !important; line-height: 1.4 !important; border-radius: 6px !important; }
            .looker-container { position: relative; width: 100%; height: 0; padding-bottom: 60%; border: 1px solid #ddd; background: #f0f0f1; border-radius: 4px; overflow: hidden; margin-top: 12px; }
            .looker-container iframe { position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: none; }

            /* In-System Modal & Toast (Zero native alert/confirm) */
            .seomu-modal-backdrop { position: fixed; inset: 0; z-index: 100100; background: rgba(15, 23, 42, 0.5); display: none; align-items: center; justify-content: center; padding: 16px; }
            .seomu-modal-backdrop.is-open { display: flex; }
            .seomu-modal { width: 100%; max-width: 390px; background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 18px 20px; box-shadow: 0 10px 25px rgba(0,0,0,0.18); }
            .seomu-modal h4 { margin: 0 0 6px; font-size: 15px; color: #1d2327; }
            .seomu-modal p { margin: 0 0 16px; font-size: 13px; color: #50575e; line-height: 1.45; }
            .seomu-modal-actions { display: flex; justify-content: flex-end; gap: 8px; }
            .seomu-toast-stack { position: fixed; right: 20px; bottom: 24px; z-index: 100200; display: flex; flex-direction: column; gap: 6px; max-width: 320px; pointer-events: none; }
            .seomu-toast { pointer-events: auto; padding: 10px 14px; border-radius: 6px; border: 1px solid #dcdcde; background: #fff; color: #1d2327; font-size: 12.5px; font-weight: 600; box-shadow: 0 4px 12px rgba(0,0,0,0.12); overflow-wrap: anywhere; word-break: break-word; }
            .seomu-toast.is-success { background: #ecfdf5; border-color: #a7f3d0; color: #047857; }
            .seomu-toast.is-error { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
            .seomu-toast.is-warning { background: #fffbeb; border-color: #fde68a; color: #b45309; }
            .seomu-pill { display: inline-block; padding: 3px 10px; border: 1px solid #dcdcde; border-radius: 999px; font-size: 11.5px; font-weight: 600; color: #1d2327; background: #f9fafb; }
            .seomu-pill-tag { display: inline-block; padding: 2px 10px; border: 1px solid #c3c4c7; border-radius: 999px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: #50575e; margin-bottom: 8px; }
            .seomu-dev-profile { display: flex; align-items: center; gap: 18px; flex-wrap: wrap; }
            .seomu-dev-avatar { width: 88px; height: 88px; border-radius: 50%; object-fit: cover; border: 2px solid #dcdcde; flex-shrink: 0; background: #1f2937; }
            .seomu-dev-body { flex: 1; min-width: 240px; }
            .seomu-dev-badges { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
            .seomu-portfolio-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 10px; }
            .seomu-portfolio-card { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 12px 14px; }
            .seomu-portfolio-card h4 { margin: 0 0 4px; font-size: 13px; color: #1d2327; }
            .seomu-portfolio-card p { margin: 0; font-size: 12px; color: #50575e; line-height: 1.45; }
            .seomu-guide-list { margin: 0; padding-left: 18px; font-size: 13px; line-height: 1.65; color: #2c3338; }
            .seomu-guide-list li { margin-bottom: 6px; }
            .seomu-an-bar { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
            .seomu-an-badge { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
            .seomu-an-badge.is-ga4 { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
            .seomu-an-notice { padding: 8px 12px; border-radius: 6px; background: #f8fafc; border: 1px solid #e2e8f0; color: #475569; font-size: 12px; margin-bottom: 12px; }
            .seomu-kpi-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
            .seomu-kpi { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 10px 12px; }
            .seomu-kpi-label { font-size: 10.5px; text-transform: uppercase; color: #646970; font-weight: 600; letter-spacing: 0.3px; }
            .seomu-kpi-val { font-size: 18px; font-weight: 700; color: #1d2327; margin-top: 2px; }
            .seomu-an-split { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 12px; }
            .seomu-chart-box { width: 100%; height: 220px; border: 1px solid #f0f0f1; border-radius: 6px; background: #fcfcfd; padding: 8px; box-sizing: border-box; }
            .seomu-chart-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; }
            .seomu-chart-switch { display: inline-flex; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; background: #f8fafc; }
            .seomu-chart-switch button { border: none; background: transparent; padding: 3px 10px; font-size: 11px; font-weight: 600; color: #475569; cursor: pointer; line-height: 1.4; }
            .seomu-chart-switch button.is-active { background: #2271b1; color: #fff; }
            .seomu-mini-list { list-style: none; margin: 0; padding: 0; }
            .seomu-mini-list li { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 6px 0; border-bottom: 1px solid #f0f0f1; font-size: 12.5px; }
            .seomu-mini-list li:last-child { border-bottom: none; }
            .seomu-ga-modal { max-width: 580px; width: 100%; max-height: 90vh; overflow-y: auto; overflow-x: hidden; }
            .seomu-ga-modal .form-table { table-layout: fixed; width: 100%; }
            .seomu-ga-modal .form-table th { width: 155px; }
            .seomu-ga-modal .form-table td, .seomu-ga-modal .desc-text, #ga4-test-res { overflow-wrap: anywhere; word-break: break-word; min-width: 0; }
            .seomu-ga-modal-head { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f0f0f1; padding-bottom: 10px; margin-bottom: 12px; }
            .seomu-ga-modal-head h4 { margin: 0; }
            .seomu-wrap.is-standalone-analytics .seomu-header,
            .seomu-wrap.is-standalone-analytics .seomu-tabs { display: none; }
            .seomu-wrap.is-standalone-analytics .seomu-content-wrap { padding: 14px; min-height: auto; }

            @media (max-width: 960px) {
                .dash-status-grid, .toggle-grid, .seomu-portfolio-grid, .seomu-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                .seomu-an-split { grid-template-columns: 1fr; }
            }
            @media (max-width: 640px) {
                .dash-status-grid, .toggle-grid, .seomu-portfolio-grid { grid-template-columns: 1fr; }
                .seomu-content-wrap { padding: 14px; }
            }
        </style>

        <form method="post" action="options.php">
            <?php settings_fields('seomu_options'); ?>

            <div class="seomu-header">
                <div>
                    <h1>🚀 SEOMu Pro <span class="version-tag">v<?php echo esc_html( defined('SEOMU_VERSION') ? SEOMU_VERSION : '0.1.0' ); ?></span></h1>
                    <div class="credit-tag">Developed by <a href="javascript:void(0)" onclick="seomuOpenTab(null, 'view-readme')">Cak iPin LabMu</a></div>
                    <div><a href="javascript:void(0)" class="credit-readme-link" onclick="seomuOpenTab(null, 'view-readme')">📖 Readme &amp; Panduan</a></div>
                </div>
                <p class="submit" style="margin:0; padding:0;">
                    <input type="submit" name="submit" id="submit" class="button button-primary btn-large" value="💾 Simpan Semua Perubahan">
                </p>
            </div>

            <div class="seomu-tabs">
                <button type="button" class="seomu-tab-btn active" onclick="seomuOpenTab(event, 'view-dashboard')"><span class="dashicons dashicons-chart-area"></span> Dashboard</button>
                <button type="button" class="seomu-tab-btn" data-seomu-tab-btn="view-analytics" onclick="seomuOpenTab(event, 'view-analytics'); seomuLoadAnalytics(false);"><span class="dashicons dashicons-chart-bar"></span> Analytics</button>
                <button type="button" class="seomu-tab-btn" onclick="seomuOpenTab(event, 'view-features')"><span class="dashicons dashicons-controls-play"></span> Fitur</button>
                <button type="button" class="seomu-tab-btn" data-seomu-tab-btn="view-ai" onclick="seomuOpenTab(event, 'view-ai')"><span class="dashicons dashicons-superhero"></span> AI Config</button>
                <button type="button" class="seomu-tab-btn" data-seomu-tab-btn="view-cf" onclick="seomuOpenTab(event, 'view-cf')"><span class="dashicons dashicons-cloud"></span> Cloudflare</button>
                <button type="button" class="seomu-tab-btn" data-seomu-tab-btn="view-img" onclick="seomuOpenTab(event, 'view-img')"><span class="dashicons dashicons-format-image"></span> Image SEO</button>
                <button type="button" class="seomu-tab-btn" data-seomu-tab-btn="view-data" onclick="seomuOpenTab(event, 'view-data')"><span class="dashicons dashicons-database"></span> Data Link</button>
                <button type="button" class="seomu-tab-btn" data-seomu-tab-btn="view-bulk" onclick="seomuOpenTab(event, 'view-bulk')"><span class="dashicons dashicons-hammer"></span> Bulk Tools</button>
            </div>

            <div class="seomu-content-wrap">

                <!-- TAB 1: DASHBOARD -->
                <div id="view-dashboard" class="seomu-tab-pane active">
                    <div style="margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #f0f0f1;">
                        <h3 style="margin:0 0 2px; font-size:15px; color:#1d2327;">🚀 Status Plugin</h3>
                        <p style="margin:0; font-size:12px; color:#646970;">Ringkasan konfigurasi aktif SEOMu Pro.</p>
                    </div>

                    <div class="dash-status-grid">
                        <div class="dash-status-card">
                            <div class="dsc-icon">🎛️</div>
                            <div class="dsc-info">
                                <h4>Fitur Aktif</h4>
                                <div class="dsc-val"><?php echo intval( $active_count ); ?> / <?php echo count( $feat_keys ); ?></div>
                            </div>
                        </div>
                        <div class="dash-status-card">
                            <div class="dsc-icon">🤖</div>
                            <div class="dsc-info">
                                <h4>AI Provider</h4>
                                <div class="dsc-val <?php echo $ai_key_set ? 'on' : 'off'; ?>"><?php echo esc_html( strtoupper( $ai_provider ) ); ?> <?php echo $ai_key_set ? '✓' : '(No Key)'; ?></div>
                            </div>
                        </div>
                        <div class="dash-status-card">
                            <div class="dsc-icon">☁️</div>
                            <div class="dsc-info">
                                <h4>Cloudflare</h4>
                                <div class="dsc-val <?php echo $cf_set ? 'on' : 'off'; ?>"><?php echo $cf_set ? 'Terhubung ✓' : 'Belum diset'; ?></div>
                            </div>
                        </div>
                        <div class="dash-status-card">
                            <div class="dsc-icon">⚡</div>
                            <div class="dsc-info">
                                <h4>IndexNow</h4>
                                <div class="dsc-val <?php echo $indexnow_key !== '' ? 'on' : 'off'; ?>"><?php echo $indexnow_key !== '' ? 'Key Tersimpan ✓' : 'Belum diset'; ?></div>
                            </div>
                        </div>
                        <div class="dash-status-card">
                            <div class="dsc-icon">🔗</div>
                            <div class="dsc-info">
                                <h4>Auto Internal Links</h4>
                                <div class="dsc-val <?php echo get_option('seomu_enable_interlinks') ? 'on' : 'off'; ?>"><?php echo get_option('seomu_enable_interlinks') ? 'Aktif ✓' : 'Nonaktif'; ?></div>
                            </div>
                        </div>
                        <div class="dash-status-card">
                            <div class="dsc-icon">🕵️</div>
                            <div class="dsc-info">
                                <h4>404 Monitor</h4>
                                <div class="dsc-val <?php echo get_option('seomu_enable_404') ? 'on' : 'off'; ?>"><?php echo get_option('seomu_enable_404') ? 'Aktif (' . intval( $log_count ) . ' log)' : 'Nonaktif'; ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="seomu-card">
                        <h3>⚡ Akses Cepat</h3>
                        <div class="dash-quicklinks">
                            <a href="javascript:void(0)" onclick="seomuOpenTab(event,'view-features')" class="button button-secondary"><span class="dashicons dashicons-controls-play"></span> Kelola Fitur</a>
                            <a href="javascript:void(0)" data-seomu-quick="view-ai" onclick="seomuOpenTab(event,'view-ai')" class="button button-secondary"><span class="dashicons dashicons-superhero"></span> AI Config</a>
                            <a href="javascript:void(0)" data-seomu-quick="view-cf" onclick="seomuOpenTab(event,'view-cf')" class="button button-secondary"><span class="dashicons dashicons-cloud"></span> Cloudflare</a>
                            <a href="javascript:void(0)" data-seomu-quick="view-img" onclick="seomuOpenTab(event,'view-img')" class="button button-secondary"><span class="dashicons dashicons-format-image"></span> Image SEO</a>
                            <a href="javascript:void(0)" data-seomu-quick="view-data" onclick="seomuOpenTab(event,'view-data')" class="button button-secondary"><span class="dashicons dashicons-database"></span> Data Link</a>
                            <a href="javascript:void(0)" data-seomu-quick="view-analytics" onclick="seomuOpenTab(event,'view-analytics'); seomuLoadAnalytics(false);" class="button button-secondary"><span class="dashicons dashicons-chart-bar"></span> Analytics</a>
                            <a href="javascript:void(0)" data-seomu-quick="view-bulk" onclick="seomuOpenTab(event,'view-bulk')" class="button button-primary"><span class="dashicons dashicons-hammer"></span> Bulk Tools</a>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: FITUR -->
                <div id="view-features" class="seomu-tab-pane">
                    <div class="seomu-card">
                        <h3>🎛️ Master Switches</h3>
                        <div class="toggle-grid">
                            <?php
                            $feats = [
                                'seomu_enable_ai_meta'         => 'Auto Meta Desc (AI)',
                                'seomu_enable_ai_image'        => 'Auto Image Alt (Upload)',
                                'seomu_enable_tags'            => 'Auto Post Tags',
                                'seomu_enable_rewrite'         => 'Editor: Rewrite Tools',
                                'seomu_enable_watermark'       => 'Image Watermark',
                                'seomu_enable_webp'            => 'Auto Convert JPG/PNG ke WebP',
                                'seomu_enable_cf_auto'         => 'Cloudflare Auto Purge',
                                'seomu_enable_interlinks'      => 'Auto Internal Links (Manual)',
                                'seomu_enable_autolink_titles' => 'Smart Link to Titles (Auto)',
                                'seomu_enable_silo_interlinks' => 'Silo Mode (Category Strict)',
                                'seomu_enable_indexnow'        => 'IndexNow Pinging',
                                'seomu_enable_404'             => '404 Error Monitor',
                                'seomu_enable_redirect'        => 'Auto 301 Redirect (Ganti Slug)',
                                'seomu_enable_bulk_tools'      => 'Bulk Tools',
                                'seomu_enable_analytics'       => 'Analytics Dashboard (GA4/Lokal)',
                                'seomu_enable_seo_head'        => 'Standalone Head SEO (Title/Meta/Canonical)',
                                'seomu_enable_og_tags'         => 'OpenGraph & Twitter Card (Share Medsos)',
                                'seomu_enable_schema'          => 'Schema.org JSON-LD (Rich Results)',
                                'seomu_enable_news_sitemap'    => 'Google News Sitemap (/sitemap-news.xml)',
                                'seomu_enable_core_sitemap'    => 'Core XML Sitemap (/wp-sitemap.xml)',
                            ];
                            foreach ( $feats as $key => $label ) : ?>
                                <div class="toggle-item">
                                    <div class="toggle-row">
                                        <span><?php echo esc_html( $label ); ?></span>
                                        <label class="switch">
                                            <input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( 1, get_option( $key ) ); ?>>
                                            <span class="slider"></span>
                                        </label>
                                    </div>
                                    <?php if ( $key === 'seomu_enable_autolink_titles' ) : ?>
                                        <div class="toggle-sub">
                                            <button type="button" id="btn-reset-links" class="button button-small button-secondary">🧹 Reset Cache Link</button>
                                            <span id="reset-link-msg" style="font-size:11px;"></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: AI CONFIG -->
                <div id="view-ai" class="seomu-tab-pane">
                    <div class="seomu-card">
                        <h3>🤖 Konfigurasi Mesin AI</h3>
                        <table class="form-table">
                            <tr>
                                <th>Provider AI</th>
                                <td>
                                    <select name="seomu_ai_provider" id="ai_provider" class="seomu-input" style="max-width:260px;">
                                        <option value="gemini" <?php selected( $ai_provider, 'gemini' ); ?>>Google Gemini (Recommended)</option>
                                        <option value="groq" <?php selected( $ai_provider, 'groq' ); ?>>Groq (Llama 3)</option>
                                    </select>
                                </td>
                            </tr>
                            <tr id="row-gemini">
                                <th>Gemini API Keys</th>
                                <td>
                                    <?php $gem_set = seomu_has_secret('seomu_gemini_api_key'); ?>
                                    <textarea name="seomu_gemini_api_key" rows="3" class="seomu-input code-box" placeholder="<?php echo $gem_set ? '•••••••• Tersimpan &amp; Terenkripsi (kosongkan jika tidak diubah)' : 'Tempel 1 API key per baris'; ?>"></textarea>
                                    <p class="desc-text"><?php echo $gem_set ? '<strong style="color:#059669;">✓ Tersimpan &amp; Terenkripsi (AES-256-GCM).</strong> ' : ''; ?>Satu key per baris (rotasi otomatis).</p>
                                </td>
                            </tr>
                            <tr id="row-groq" style="display:none;">
                                <th>Groq API Key</th>
                                <td>
                                    <?php $groq_set = seomu_has_secret('seomu_groq_api_key'); ?>
                                    <input type="password" name="seomu_groq_api_key" value="" class="seomu-input" placeholder="<?php echo $groq_set ? '•••••••• Tersimpan &amp; Terenkripsi (kosongkan jika tidak diubah)' : 'gsk_...'; ?>" autocomplete="new-password">
                                    <?php if ( $groq_set ) : ?><p class="desc-text" style="color:#059669;"><strong>✓ Tersimpan &amp; Terenkripsi (AES-256-GCM).</strong> Kosongkan jika tidak diubah.</p><?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th>Model Name</th>
                                <td>
                                    <div class="seomu-inline-row">
                                        <input type="text" name="seomu_ai_model" id="ai_model_input" value="<?php echo esc_attr( get_option('seomu_ai_model', 'gemini-2.0-flash-exp') ); ?>" class="seomu-input" style="max-width:300px;">
                                        <button type="button" id="btn-scan" class="button button-secondary">📡 Test Koneksi</button>
                                    </div>
                                    <div id="scan-res" style="margin-top:6px; font-weight:bold; font-size:12px;"></div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- TAB 4: CLOUDFLARE -->
                <div id="view-cf" class="seomu-tab-pane">
                    <div class="seomu-card">
                        <h3>☁️ Cloudflare Settings</h3>
                        <table class="form-table">
                            <tr>
                                <th>Zone ID</th>
                                <td><input type="text" name="seomu_cf_zone_id" id="cf_zone" value="<?php echo esc_attr( get_option('seomu_cf_zone_id') ); ?>" class="seomu-input code-box"></td>
                            </tr>
                            <tr>
                                <th>API Token</th>
                                <td>
                                    <?php $cf_tok_set = seomu_has_secret('seomu_cf_api_token'); ?>
                                    <input type="password" name="seomu_cf_api_token" id="cf_token" value="" class="seomu-input" placeholder="<?php echo $cf_tok_set ? '•••••••• Tersimpan &amp; Terenkripsi (kosongkan jika tidak diubah)' : 'Masukkan Cloudflare API Token'; ?>" autocomplete="new-password">
                                    <?php if ( $cf_tok_set ) : ?><p class="desc-text" style="color:#059669;"><strong>✓ Tersimpan &amp; Terenkripsi (AES-256-GCM).</strong> Kosongkan jika tidak diubah.</p><?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th>Aksi</th>
                                <td>
                                    <div class="seomu-inline-row">
                                        <button type="button" id="btn-cf-test" class="button button-secondary">📡 Test Koneksi</button>
                                        <button type="button" id="btn-cf-purge" class="button button-primary">🧹 Purge Cache</button>
                                    </div>
                                    <div id="cf-msg" style="margin-top:8px; font-size:12.5px;"></div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <!-- TAB 5: IMAGE SEO -->
                <div id="view-img" class="seomu-tab-pane">
                    <div class="seomu-card" data-seomu-card-for="seomu_enable_webp">
                        <h3>⚡ WebP Converter</h3>
                        <table class="form-table">
                            <tr>
                                <th>Kualitas WebP (%)</th>
                                <td>
                                    <input type="number" name="seomu_webp_quality" min="10" max="100" value="<?php echo esc_attr( get_option('seomu_webp_quality', 82) ); ?>" class="seomu-input" style="max-width:120px;">
                                    <p class="desc-text">Rekomendasi: 75–85% (default 82%). Aktifkan toggle <strong>Auto Convert JPG/PNG ke WebP</strong> di tab Fitur. File asli dihapus otomatis setelah sukses.</p>
                                </td>
                            </tr>
                        </table>
                    </div>
                    <div class="seomu-card" data-seomu-card-for="seomu_enable_ai_image">
                        <h3>📝 Caption &amp; Description</h3>
                        <table class="form-table">
                            <tr><th>Caption Prefix</th><td><input type="text" name="seomu_img_prefix" value="<?php echo esc_attr( get_option('seomu_img_prefix') ); ?>" class="seomu-input"></td></tr>
                            <tr><th>Caption Suffix</th><td><input type="text" name="seomu_img_suffix" value="<?php echo esc_attr( get_option('seomu_img_suffix') ); ?>" class="seomu-input"></td></tr>
                            <tr><th>Default OG Image</th><td><input type="url" name="seomu_default_og_image" value="<?php echo esc_attr( get_option('seomu_default_og_image') ); ?>" class="seomu-input" placeholder="https://domainanda.com/og-default.jpg"><p class="desc-text">Dipakai saat share medsos bila artikel tidak memiliki gambar. Disarankan JPG/PNG 1200×630 agar aman di WhatsApp.</p></td></tr>
                        </table>
                    </div>
                    <div class="seomu-card" data-seomu-card-for="seomu_enable_watermark">
                        <h3>💧 Watermark</h3>
                        <table class="form-table">
                            <tr><th>URL Logo</th><td><input type="text" name="seomu_watermark_logo_url" value="<?php echo esc_attr( get_option('seomu_watermark_logo_url') ); ?>" class="seomu-input"></td></tr>
                            <tr>
                                <th>Posisi (5 Titik)</th>
                                <td>
                                    <select name="seomu_watermark_position" class="seomu-input" style="max-width:260px;">
                                        <option value="top_left" <?php selected( get_option('seomu_watermark_position'), 'top_left' ); ?>>↖️ Pojok Kiri Atas</option>
                                        <option value="top_right" <?php selected( get_option('seomu_watermark_position'), 'top_right' ); ?>>↗️ Pojok Kanan Atas</option>
                                        <option value="center" <?php selected( get_option('seomu_watermark_position'), 'center' ); ?>>⏺️ Tengah</option>
                                        <option value="bottom_left" <?php selected( get_option('seomu_watermark_position'), 'bottom_left' ); ?>>↙️ Pojok Kiri Bawah</option>
                                        <option value="bottom_right" <?php selected( get_option('seomu_watermark_position'), 'bottom_right' ); ?>>↘️ Pojok Kanan Bawah</option>
                                    </select>
                                </td>
                            </tr>
                            <tr><th>Opacity (%)</th><td><input type="number" name="seomu_watermark_opacity" min="0" max="100" value="<?php echo esc_attr( get_option('seomu_watermark_opacity', 80) ); ?>" class="seomu-input" style="max-width:120px;"></td></tr>
                        </table>
                        <div style="margin-top:10px; padding-top:10px; border-top:1px solid #f0f0f1;" class="seomu-inline-row">
                            <strong style="font-size:12.5px;">Tes Watermark:</strong>
                            <input type="number" id="seomu_test_id" class="seomu-input" style="max-width:110px;" placeholder="ID Img">
                            <button type="button" id="btn_test_wm" class="button button-secondary">Coba Tempel</button>
                            <span id="wm_debug_log" style="font-size:12px;"></span>
                        </div>
                    </div>
                </div>

                <!-- TAB 6: DATA LINK -->
                <div id="view-data" class="seomu-tab-pane">
                    <?php
                    if ( class_exists( 'SEOMu_Analytics_Admin_Connector' ) ) {
                        SEOMu_Analytics_Admin_Connector::render_fields();
                    }
                    ?>
                    <?php if ( function_exists( 'seomu_render_gnews_card' ) ) seomu_render_gnews_card(); ?>
                    <div class="seomu-card" data-seomu-card-for="seomu_enable_indexnow">
                        <h3>⚡ IndexNow</h3>
                        <table class="form-table">
                            <tr>
                                <th>API Key</th>
                                <td>
                                    <div class="seomu-inline-row">
                                        <input type="text" name="seomu_indexnow_key" value="<?php echo esc_attr( $indexnow_key ); ?>" class="seomu-input code-box" readonly>
                                        <button type="button" id="btn-indexnow-ping" class="button button-secondary">⚡ Ping Manual</button>
                                    </div>
                                    <?php if ( $indexnow_key !== '' ) : $verify_url = home_url( '/' . rawurlencode( $indexnow_key ) . '.txt' ); ?>
                                        <p class="desc-text">Verifikasi: <a href="<?php echo esc_url( $verify_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $verify_url ); ?></a></p>
                                    <?php endif; ?>
                                    <span id="indexnow-res" style="display:inline-block; margin-top:4px; font-weight:bold; font-size:12px;"></span>
                                </td>
                            </tr>
                        </table>
                    </div>
                    <div class="seomu-card" data-seomu-card-for="seomu_enable_404">
                        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #f0f0f1; padding-bottom:8px; margin-bottom:10px;">
                            <h3 style="margin:0; border:none; padding:0;">🕵️ 404 Monitor</h3>
                            <button type="button" id="btn-clear-404" class="button button-secondary button-small">🗑️ Hapus Log</button>
                        </div>
                        <div style="max-height:320px; overflow-y:auto; border:1px solid #e5e5e5;">
                            <table class="wp-list-table widefat fixed striped" style="border:none;">
                                <thead><tr><th>Waktu</th><th>URL Error</th><th>Referer</th><th>IP</th></tr></thead>
                                <tbody>
                                    <?php if ( empty( $logs_404 ) ) : ?>
                                        <tr><td colspan="4" style="text-align:center; padding:16px; color:#646970;">Belum ada data 404.</td></tr>
                                    <?php else : foreach ( $logs_404 as $log ) : ?>
                                        <tr><td><?php echo esc_html( $log['time'] ); ?></td><td style="color:#d63638;"><?php echo esc_html( $log['url'] ); ?></td><td><?php echo esc_html( $log['ref'] ); ?></td><td><?php echo esc_html( $log['ip'] ); ?></td></tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="seomu-card" data-seomu-card-for="seomu_enable_interlinks">
                        <h3>🔗 Internal Links Data</h3>
                        <textarea name="seomu_internal_links_data" rows="5" class="seomu-input code-box"><?php echo esc_textarea( get_option('seomu_internal_links_data') ); ?></textarea>
                    </div>
                </div>

                <!-- TAB ANALYTICS (HYBRID GA4 + NATIVE LOKAL) -->
                <div id="view-analytics" class="seomu-tab-pane">
                    <div class="seomu-card">
                        <div class="seomu-an-bar">
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                <h3 style="margin:0; border:none; padding:0;">📊 Statistik Website</h3>
                                <span id="seomu-an-source" class="seomu-an-badge">Memuat...</span>
                            </div>
                            <div class="seomu-inline-row">
                                <select id="seomu-an-range" class="seomu-select" style="width:auto;">
                                    <option value="7">7 Hari Terakhir</option>
                                    <option value="30">30 Hari Terakhir</option>
                                    <option value="90">90 Hari Terakhir</option>
                                    <option value="all">All (Semua Waktu)</option>
                                </select>
                                <button type="button" id="btn-an-refresh" class="button button-secondary">🔄 Refresh</button>
                                <button type="button" id="btn-an-export" class="button button-secondary">⬇ Download CSV</button>
                                <button type="button" id="btn-ga4-settings" class="button button-secondary">⚙️ Setting GA4</button>
                            </div>
                        </div>
                        <div id="seomu-an-notice" class="seomu-an-notice" style="display:none;"></div>
                        <?php if ( get_option('seomu_looker_url') ) : ?>
                            <div class="looker-container" style="margin:0 0 12px;"><iframe src="<?php echo esc_url( get_option('seomu_looker_url') ); ?>" allowfullscreen></iframe></div>
                        <?php endif; ?>
                        <div class="seomu-kpi-grid">
                            <div class="seomu-kpi"><div class="seomu-kpi-label">Pageviews</div><div id="kpi-pv" class="seomu-kpi-val">-</div></div>
                            <div class="seomu-kpi"><div class="seomu-kpi-label">Users / Visitors</div><div id="kpi-uv" class="seomu-kpi-val">-</div></div>
                            <div class="seomu-kpi"><div class="seomu-kpi-label">Sessions</div><div id="kpi-sess" class="seomu-kpi-val">-</div></div>
                            <div class="seomu-kpi"><div class="seomu-kpi-label">Avg. Duration</div><div id="kpi-dur" class="seomu-kpi-val">-</div></div>
                            <div class="seomu-kpi"><div class="seomu-kpi-label">Bounce Rate</div><div id="kpi-bounce" class="seomu-kpi-val">-</div></div>
                        </div>
                        <div class="seomu-chart-toolbar">
                            <div class="seomu-chart-switch seomu-src-switch" role="group" aria-label="Sumber Data">
                                <button type="button" data-an-src="auto" class="is-active">GA4</button>
                                <button type="button" data-an-src="native">Lokal</button>
                            </div>
                            <div class="seomu-chart-switch seomu-mode-switch" role="group" aria-label="Mode Grafik">
                                <button type="button" data-chart-mode="bar" class="is-active">Bar</button>
                                <button type="button" data-chart-mode="line">Line</button>
                            </div>
                        </div>
                        <div id="seomu-an-chart" class="seomu-chart-box"><div style="text-align:center; padding-top:85px; color:#646970; font-size:12px;">Klik Refresh atau buka tab ini untuk memuat grafik...</div></div>
                        <div class="seomu-an-split">
                            <div class="seomu-card" style="margin-bottom:0;">
                                <h3>🔥 Top Halaman</h3>
                                <div style="max-height:260px; overflow-y:auto;"><table class="wp-list-table widefat fixed striped" style="border:none;"><thead><tr><th>Judul / Path</th><th style="width:68px;">Views</th><th style="width:64px;">Users</th></tr></thead><tbody id="seomu-an-pages"><tr><td colspan="3" style="text-align:center; color:#646970;">Belum ada data.</td></tr></tbody></table></div>
                            </div>
                            <div style="display:flex; flex-direction:column; gap:12px;">
                                <div class="seomu-card" style="margin-bottom:0;">
                                    <h3>🌐 Traffic Sources (GA4)</h3>
                                    <ul id="seomu-an-sources" class="seomu-mini-list"><li style="color:#646970;">Tersedia saat GA4 Live aktif.</li></ul>
                                </div>
                                <div class="seomu-card" style="margin-bottom:0;">
                                    <h3>📱 Perangkat (GA4)</h3>
                                    <ul id="seomu-an-devices" class="seomu-mini-list"><li style="color:#646970;">Tersedia saat GA4 Live aktif.</li></ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 7: BULK TOOLS -->
                <div id="view-bulk" class="seomu-tab-pane">
                    <div class="seomu-card">
                        <h3>🛠️ Bulk Tools</h3>
                        <div class="seomu-inline-row">
                            <button type="button" id="btn-bulk-text" class="button button-primary btn-large">⚡ Auto Meta Desc</button>
                            <button type="button" id="btn-bulk-img" class="button button-primary btn-large">🖼 Auto Image Alt</button>
                            <button type="button" id="btn-bulk-archive" class="button button-secondary btn-large">📦 Arsip DB Lama</button>
                        </div>
                        <div id="bulk-log" class="console-log">Ready...</div>
                    </div>
                </div>

                <!-- TAB 8: README (LISENSI, TUTORIAL & PROFIL DEV) -->
                <div id="view-readme" class="seomu-tab-pane">
                    <div class="seomu-card">
                        <span class="seomu-pill-tag">Tutorial Penggunaan</span>
                        <h3>📖 Panduan Singkat SEOMu Pro</h3>
                        <ol class="seomu-guide-list">
                            <li><strong>Tab Fitur (Master Switches):</strong> Aktifkan fitur yang diperlukan lalu klik <strong>Simpan Semua Perubahan</strong>. Fitur yang dimatikan (<code>OFF</code>) otomatis menyembunyikan tab &amp; card terkait tanpa menghapus pengaturan tersimpan.</li>
                            <li><strong>AI Config:</strong> Pilih provider (<strong>Gemini</strong> dengan rotasi multi-key atau <strong>Groq</strong>). Semua API key otomatis terenkripsi <strong>AES-256-GCM</strong> dan tidak ditampilkan ulang di HTML. Kosongkan input bila tidak ingin mengganti key tersimpan.</li>
                            <li><strong>Cloudflare:</strong> Masukkan <strong>Zone ID</strong> &amp; <strong>API Token</strong> (mendukung mode <em>Full Read</em> 200 maupun <em>Purge Only</em> 403). Klik <strong>Test Koneksi</strong> untuk memverifikasi.</li>
                            <li><strong>Image SEO (WebP &amp; Watermark):</strong> Aktifkan <strong>Auto Convert JPG/PNG ke WebP</strong> (rekomendasi kualitas <code>75–85%</code>). Watermark diproses lebih dulu sebelum gambar dikonversi ke WebP dan file asli dihapus otomatis setelah sukses.</li>
                            <li><strong>Data Link:</strong> Atur GA4 ID, Looker Studio Embed, <strong>IndexNow</strong> (termasuk link file verifikasi virtual <code>/{key}.txt</code>), <strong>404 Monitor</strong>, serta aturan internal link manual (<code>keyword, https://domain.com/target/</code>).</li>
                            <li><strong>Bulk Tools:</strong> Aktifkan switch <strong>Bulk Tools</strong> untuk memproses massal <em>Auto Meta Desc</em>, <em>Auto Image Alt</em>, dan <em>Arsip DB Lama</em> secara aman (1 item per request).</li>
                        </ol>
                    </div>

                    <div class="seomu-card">
                        <span class="seomu-pill-tag">Lisensi</span>
                        <h3>⚖️ GNU General Public License v2.0 (GPLv2)</h3>
                        <p style="margin:0; font-size:13px; color:#2c3338; line-height:1.55;">SEOMu Pro dirilis di bawah lisensi <strong>GPLv2</strong>. Anda bebas menggunakan, mempelajari, memodifikasi, dan mendistribusikan ulang plugin ini sesuai ketentuan lisensi GPLv2. Plugin disediakan sebagaimana adanya (<em>as is</em>) tanpa jaminan tertentu.</p>
                    </div>

                    <div class="seomu-card">
                        <div class="seomu-dev-profile">
                            <img class="seomu-dev-avatar" src="<?php echo esc_url( ( defined('SEOMU_URL') ? SEOMU_URL : plugin_dir_url( dirname( __FILE__ ) ) ) . 'assets/dev-cakipin.webp' ); ?>" alt="Cak Ipin" width="88" height="88" loading="lazy">
                            <div class="seomu-dev-body">
                                <span class="seomu-pill-tag">Pengembang</span>
                                <h3 style="border:none; margin:0 0 6px; padding:0;">Dikembangkan oleh Cak Ipin</h3>
                                <p style="margin:0; font-size:13px; color:#2c3338; line-height:1.55;"><strong>SEOMu Pro</strong> dikembangkan oleh <strong>Cak Ipin</strong>, seorang <em>vibe developer</em> yang saat ini menjadi bagian dari <strong>LabMu (Muhammadiyah Software Labs)</strong> dan <strong>MPI PP Muhammadiyah</strong>.</p>
                                <div class="seomu-dev-badges">
                                    <span class="seomu-pill">Cak Ipin — Vibe Developer</span>
                                    <a class="seomu-pill" href="mailto:cakipin1979@gmail.com" style="text-decoration:none;">cakipin1979@gmail.com</a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="seomu-card">
                        <span class="seomu-pill-tag">Portofolio</span>
                        <h3>Aplikasi &amp; Karya yang Sudah Dikembangkan</h3>
                        <p style="margin:0; font-size:12.5px; color:#646970;">Beberapa produk dan perangkat lunak yang dikembangkan oleh Cak Ipin bersama ekosistem:</p>
                        <div class="seomu-portfolio-grid">
                            <div class="seomu-portfolio-card"><h4>cPanelRust</h4><p>Panel kontrol server &amp; hosting modern yang ringan, cepat, dan aman berbasis Rust.</p></div>
                            <div class="seomu-portfolio-card"><h4>API KHGT</h4><p>Layanan API Kalender Hijriah Global Tunggal untuk integrasi aplikasi dan layanan umat.</p></div>
                            <div class="seomu-portfolio-card"><h4>QuranMu</h4><p>Aplikasi Al-Qur'an digital untuk memudahkan baca, cari, dan kajian Al-Qur'an.</p></div>
                            <div class="seomu-portfolio-card"><h4>Plugin SEO &amp; Theme WordPress</h4><p>Beragam plugin optimasi SEO dan tema WordPress editorial siap pakai untuk media &amp; lembaga.</p></div>
                            <div class="seomu-portfolio-card"><h4>cmsMu &amp; cmsMu-go</h4><p>Ekosistem CMS modern edge-first beserta runtime mandiri di atas Cloudflare Workers &amp; D1.</p></div>
                            <div class="seomu-portfolio-card"><h4>Dan Lain-Lain</h4><p>Berbagai perkakas web, otomasi, dan inovasi perangkat lunak lainnya di LabMu &amp; MPI PP Muhammadiyah.</p></div>
                        </div>
                    </div>
                </div>

            </div>
            <!-- In-System Popup Modal: Setting GA4 (tetap di dalam <form> agar tersimpan!) -->
            <div id="seomu-ga-modal-backdrop" class="seomu-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="seomu-ga-modal-title">
                <div class="seomu-modal seomu-ga-modal">
                    <div class="seomu-ga-modal-head">
                        <h4 id="seomu-ga-modal-title">⚙️ Setting Google Analytics (GA4) &amp; Looker</h4>
                        <button type="button" id="btn-ga-modal-close" class="button button-small">✕</button>
                    </div>
                    <table class="form-table" style="margin-top:0;">
                        <tr><th>GA4 Measurement ID</th><td><input type="text" name="seomu_ga4_id" value="<?php echo esc_attr( get_option('seomu_ga4_id') ); ?>" class="seomu-input" placeholder="G-XXXXXXXXXX"><p class="desc-text">Untuk mengirim tracking pengunjung ke GA4.</p></td></tr>
                        <tr><th>GA4 Property ID</th><td><input type="text" id="seomu_ga4_property_id" name="seomu_ga4_property_id" value="<?php echo esc_attr( get_option('seomu_ga4_property_id') ); ?>" class="seomu-input code-box" placeholder="Contoh: 123456789"><p class="desc-text">ID angka dari Admin GA4 → Property Settings.</p></td></tr>
                        <tr><th>Service Account JSON</th><td><?php $sa_set = seomu_has_secret('seomu_ga4_service_account_json'); ?><textarea id="seomu_ga4_sa_json" name="seomu_ga4_service_account_json" rows="4" class="seomu-input code-box" placeholder="<?php echo $sa_set ? '•••••••• Tersimpan &amp; Terenkripsi (kosongkan jika tidak diubah)' : 'Tempel isi file JSON Service Account Google Cloud'; ?>"></textarea><div class="seomu-inline-row" style="margin-top:6px;"><button type="button" id="btn-ga4-test" class="button button-secondary">📡 Test Koneksi GA4</button><span id="ga4-test-res" style="font-size:12px; font-weight:600;"></span></div><p class="desc-text"><?php echo $sa_set ? '<strong style="color:#059669;">✓ Tersimpan &amp; Terenkripsi (AES-256-GCM).</strong> ' : ''; ?>Tambahkan email Service Account sebagai <em>Viewer</em> di properti GA4.</p></td></tr>
                        <tr><th>Looker Embed</th><td><textarea name="seomu_looker_url" rows="2" class="seomu-input code-box" placeholder="https://lookerstudio.google.com/embed/reporting/..."><?php echo esc_textarea( get_option('seomu_looker_url') ); ?></textarea><p class="desc-text">Link embed otomatis tampil di tab Analytics.</p></td></tr>
                    </table>
                    <div class="seomu-modal-actions" style="margin-top:12px;">
                        <button type="button" id="btn-ga-modal-cancel" class="button">Tutup</button>
                        <button type="submit" name="submit" class="button button-primary">💾 Simpan Setting</button>
                    </div>
                </div>
            </div>
        </form>

        <div id="seomu-modal-backdrop" class="seomu-modal-backdrop" role="dialog" aria-modal="true">
            <div class="seomu-modal">
                <h4 id="seomu-modal-title">Konfirmasi</h4>
                <p id="seomu-modal-message"></p>
                <div class="seomu-modal-actions">
                    <button type="button" id="seomu-modal-cancel" class="button">Batal</button>
                    <button type="button" id="seomu-modal-confirm" class="button button-primary">Ya, Lanjutkan</button>
                </div>
            </div>
        </div>
        <div id="seomu-toast-stack" class="seomu-toast-stack" aria-live="polite"></div>
    </div>

    <script>
    var seomuAjaxUrl = '<?php echo esc_url( $ajax_url_safe ); ?>';
    var seomuNonce   = '<?php echo esc_js( wp_create_nonce('seomu_nonce') ); ?>';
    function seomuOpenTab(evt, tabId) {
        var tabcontent = document.getElementsByClassName("seomu-tab-pane");
        for (var i = 0; i < tabcontent.length; i++) tabcontent[i].style.display = "none";
        var tablinks = document.getElementsByClassName("seomu-tab-btn");
        for (var j = 0; j < tablinks.length; j++) tablinks[j].className = tablinks[j].className.replace(" active", "");
        document.getElementById(tabId).style.display = "block";
        if (evt && evt.currentTarget && evt.currentTarget.classList.contains('seomu-tab-btn')) {
            evt.currentTarget.className += " active";
        } else {
            for (var k = 0; k < tablinks.length; k++) {
                if ((tablinks[k].getAttribute('onclick') || '').indexOf("'" + tabId + "'") !== -1) {
                    tablinks[k].className += " active";
                    break;
                }
            }
        }
    }
    function seomuToast(msg, type) {
        var stack = document.getElementById('seomu-toast-stack');
        if (!stack) return;
        var el = document.createElement('div');
        el.className = 'seomu-toast' + (type ? ' is-' + type : '');
        el.textContent = String(msg || '');
        stack.appendChild(el);
        setTimeout(function(){ if (el.parentNode) el.parentNode.removeChild(el); }, 3500);
    }
    function seomuConfirmModal(title, msg, onOk) {
        var b = document.getElementById('seomu-modal-backdrop');
        var t = document.getElementById('seomu-modal-title');
        var m = document.getElementById('seomu-modal-message');
        var ok = document.getElementById('seomu-modal-confirm');
        var cn = document.getElementById('seomu-modal-cancel');
        t.textContent = title; m.textContent = msg; b.classList.add('is-open');
        function close() { b.classList.remove('is-open'); ok.onclick = null; cn.onclick = null; }
        cn.onclick = close;
        ok.onclick = function(){ close(); if (onOk) onOk(); };
    }
    jQuery(document).ready(function($) {
        function seomuIsOn(name) { return $('input[type="checkbox"][name="' + name + '"]').is(':checked'); }
        function seomuSyncVisibility() {
            var tabRules = {
                'view-ai':   seomuIsOn('seomu_enable_ai_meta') || seomuIsOn('seomu_enable_tags') || seomuIsOn('seomu_enable_rewrite'),
                'view-cf':   seomuIsOn('seomu_enable_cf_auto'),
                'view-img':  seomuIsOn('seomu_enable_ai_image') || seomuIsOn('seomu_enable_watermark') || seomuIsOn('seomu_enable_webp'),
                'view-data': seomuIsOn('seomu_enable_indexnow') || seomuIsOn('seomu_enable_404') || seomuIsOn('seomu_enable_interlinks') || seomuIsOn('seomu_enable_autolink_titles') || seomuIsOn('seomu_enable_silo_interlinks'),
                'view-analytics': seomuIsOn('seomu_enable_analytics'),
                'view-bulk': seomuIsOn('seomu_enable_bulk_tools')
            };
            $.each(tabRules, function(tabId, show) {
                $('[data-seomu-tab-btn="' + tabId + '"]').toggle(show);
                $('[data-seomu-quick="' + tabId + '"]').toggle(show);
                if (!show && $('#' + tabId).is(':visible')) {
                    seomuOpenTab(null, 'view-dashboard');
                }
            });
            $('[data-seomu-card-for]').each(function() {
                var key = $(this).attr('data-seomu-card-for');
                $(this).toggle(seomuIsOn(key));
            });
        }
        seomuSyncVisibility();
        $(document).on('change', '.toggle-item input[type="checkbox"]', seomuSyncVisibility);
        $('#ai_provider').change(function(){ var v=$(this).val(); if(v==='gemini'){$('#row-gemini').show();$('#row-groq').hide();}else{$('#row-gemini').hide();$('#row-groq').show();} }).trigger('change');
        $('#btn-scan').click(function(e){ e.preventDefault(); $('#scan-res').text('⏳...'); $.post(seomuAjaxUrl, {action:'seomu_test_ai_connection', nonce:seomuNonce, provider:$('#ai_provider').val(), model:$('#ai_model_input').val(), api_key:$('#ai_provider').val()=='gemini'?$('[name="seomu_gemini_api_key"]').val():$('[name="seomu_groq_api_key"]').val()}, function(r){ $('#scan-res').text((r.success?'✅ ':'❌ ')+r.data); seomuToast(r.data, r.success?'success':'error'); }); });
        $('#btn-indexnow-ping').click(function(e){ e.preventDefault(); $('#indexnow-res').text('⏳...'); $.post(seomuAjaxUrl, {action:'seomu_manual_indexnow', nonce:seomuNonce}, function(r){ $('#indexnow-res').text((r.success?'✅ ':'❌ ')+r.data); seomuToast(r.data, r.success?'success':'error'); }); });
        $('#btn-clear-404').click(function(e){ e.preventDefault(); seomuConfirmModal('Hapus Log 404?', 'Seluruh log 404 akan dihapus.', function(){ $.post(seomuAjaxUrl, {action:'seomu_clear_404_logs', nonce:seomuNonce}, function(){ seomuToast('Log 404 bersih!', 'success'); setTimeout(function(){ location.reload(); }, 500); }); }); });
        $('#btn-cf-test').click(function(e){ e.preventDefault(); $('#cf-msg').text('⏳...'); $.post(seomuAjaxUrl, {action:'seomu_test_cf_connection', nonce:seomuNonce, zone:$('#cf_zone').val(), token:$('#cf_token').val()}, function(r){ $('#cf-msg').html(r.data); seomuToast(r.success?'Koneksi Cloudflare OK':'Koneksi Cloudflare gagal', r.success?'success':'error'); }); });
        $('#btn-cf-purge').click(function(e){ e.preventDefault(); seomuConfirmModal('Purge Cache Cloudflare?', 'Hapus seluruh cache edge Cloudflare?', function(){ $('#cf-msg').text('⏳...'); $.post(seomuAjaxUrl, {action:'seomu_cf_manual_purge', nonce:seomuNonce}, function(r){ $('#cf-msg').text((r.success?'✅ ':'❌ ')+r.data); seomuToast(r.data, r.success?'success':'error'); }); }); });
        $('#btn_test_wm').click(function(e){ e.preventDefault(); var id=$('#seomu_test_id').val(); if(!id){ seomuToast('Masukkan ID gambar dulu.', 'warning'); return; } $('#wm_debug_log').text('⏳...'); $.post(seomuAjaxUrl, {action:'seomu_debug_watermark', nonce:seomuNonce, post_id:id}, function(r){ $('#wm_debug_log').text(r.success?'✅ OK':'❌ Err'); seomuToast(r.success?'Watermark OK':'Gagal watermark', r.success?'success':'error'); }); });
        $('#btn-ga4-test').click(function(e){ e.preventDefault(); $('#ga4-test-res').text('⏳ Menguji GA4...'); $.post(seomuAjaxUrl, {action:'seomu_ga4_test_connection', nonce:seomuNonce, property_id:$('#seomu_ga4_property_id').val(), sa_json:$('#seomu_ga4_sa_json').val()}, function(r){ $('#ga4-test-res').text((r.success?'✅ ':'❌ ')+r.data); seomuToast(r.data, r.success?'success':'error'); }); });
        function seomuFmtNum(v){ return (v===null||typeof v==='undefined') ? '—' : Number(v).toLocaleString('id-ID'); }
        function seomuFmtDur(s){ if(s===null||typeof s==='undefined') return '—'; s=Math.round(Number(s)); var m=Math.floor(s/60); var r=s%60; return m+'m '+r+'s'; }
        window.seomuChartMode = 'bar';
        function seomuRenderSvgChart(labels, views, users, mode) {
            mode = mode || window.seomuChartMode || 'bar';
            var box = document.getElementById('seomu-an-chart'); if (!box) return;
            if (!labels || !labels.length) { box.innerHTML = '<div style="text-align:center;padding-top:85px;color:#646970;font-size:12px;">Belum ada data grafik.</div>'; return; }
            var w = Math.max(420, box.clientWidth - 20), h = 195, padL = 38, padR = 14, padT = 20, padB = 28;
            var plotW = w - padL - padR, plotH = h - padT - padB;
            var maxV = Math.max(1, Math.max.apply(null, views.concat(users)));
            var n = labels.length, slotW = plotW / n;
            var barW = Math.min(34, Math.max(5, slotW * 0.28));
            function cx(i){ return padL + slotW * i + slotW / 2; }
            function cy(val){ return padT + plotH * (1 - (val / maxV)); }
            var ns = 'http://www.w3.org/2000/svg';
            var svg = document.createElementNS(ns, 'svg'); svg.setAttribute('viewBox', '0 0 '+w+' '+h); svg.setAttribute('style', 'width:100%;height:100%;display:block;');
            [0, 0.5, 1].forEach(function(frac){ var y = padT + plotH*(1-frac); var ln = document.createElementNS(ns,'line'); ln.setAttribute('x1',padL); ln.setAttribute('x2',w-padR); ln.setAttribute('y1',y); ln.setAttribute('y2',y); ln.setAttribute('stroke','#e5e7eb'); ln.setAttribute('stroke-width','1'); svg.appendChild(ln); var tx = document.createElementNS(ns,'text'); tx.setAttribute('x',padL-6); tx.setAttribute('y',y+3); tx.setAttribute('text-anchor','end'); tx.setAttribute('font-size','10'); tx.setAttribute('fill','#646970'); tx.textContent = Math.round(maxV*frac); svg.appendChild(tx); });
            function addBar(x, val, color, showLbl) {
                var bh = Math.max(val > 0 ? 4 : 0, plotH * (val / maxV));
                var by = padT + plotH - bh;
                var r = document.createElementNS(ns,'rect');
                r.setAttribute('x', x); r.setAttribute('y', by); r.setAttribute('width', barW); r.setAttribute('height', bh);
                r.setAttribute('rx', '3'); r.setAttribute('fill', color); r.setAttribute('fill-opacity', '0.88');
                svg.appendChild(r);
                if (showLbl && val > 0) {
                    var vt = document.createElementNS(ns,'text');
                    vt.setAttribute('x', x + barW/2); vt.setAttribute('y', Math.max(12, by - 4));
                    vt.setAttribute('text-anchor','middle'); vt.setAttribute('font-size','10'); vt.setAttribute('font-weight','700'); vt.setAttribute('fill', color);
                    vt.textContent = val; svg.appendChild(vt);
                }
            }
            var showLabels = (n <= 14);
            if (mode === 'bar') {
                for (var i = 0; i < n; i++) {
                    var center = cx(i);
                    addBar(center - barW - 2, views[i] || 0, '#2271b1', showLabels);
                    addBar(center + 2, users[i] || 0, '#059669', showLabels);
                }
            } else {
                function addLine(arr, color, dashed) {
                    if (n > 1) {
                        var pts = arr.map(function(val, i){ return cx(i).toFixed(1)+','+cy(val||0).toFixed(1); }).join(' ');
                        var pl = document.createElementNS(ns,'polyline'); pl.setAttribute('fill','none'); pl.setAttribute('stroke',color); pl.setAttribute('stroke-width','2.2'); if(dashed) pl.setAttribute('stroke-dasharray','4 3'); pl.setAttribute('points',pts); svg.appendChild(pl);
                    }
                    arr.forEach(function(val, i){
                        var px = cx(i), py = cy(val||0);
                        var dot = document.createElementNS(ns,'circle'); dot.setAttribute('cx',px); dot.setAttribute('cy',py); dot.setAttribute('r','4'); dot.setAttribute('fill',color); dot.setAttribute('stroke','#fff'); dot.setAttribute('stroke-width','1.5'); svg.appendChild(dot);
                        if (showLabels && (val||0) > 0) {
                            var vt = document.createElementNS(ns,'text'); vt.setAttribute('x',px); vt.setAttribute('y',Math.max(12,py-8)); vt.setAttribute('text-anchor','middle'); vt.setAttribute('font-size','10'); vt.setAttribute('font-weight','700'); vt.setAttribute('fill',color); vt.textContent=val; svg.appendChild(vt);
                        }
                    });
                }
                addLine(views, '#2271b1', false);
                addLine(users, '#059669', true);
            }
            var every = Math.max(1, Math.ceil(n / 7));
            labels.forEach(function(lb, i){ if (i % every !== 0 && i !== n-1) return; var tx = document.createElementNS(ns,'text'); tx.setAttribute('x',cx(i)); tx.setAttribute('y',h-7); tx.setAttribute('text-anchor','middle'); tx.setAttribute('font-size','10'); tx.setAttribute('fill','#646970'); tx.textContent = lb; svg.appendChild(tx); });
            box.innerHTML = ''; box.appendChild(svg);
            var leg = document.createElement('div'); leg.style.cssText = 'display:flex;gap:14px;font-size:11px;color:#50575e;justify-content:flex-end;margin-top:-18px;padding-right:6px;';
            var sym = (mode === 'bar') ? '■' : '●';
            leg.innerHTML = '<span><strong style="color:#2271b1;">' + sym + '</strong> Pageviews</span><span><strong style="color:#059669;">' + sym + '</strong> Users/Visitors</span>';
            box.appendChild(leg);
        }
        function seomuFillList(id, items, emptyMsg) {
            var $ul = $('#'+id).empty();
            if (!items || !items.length) { $ul.append($('<li>').css('color','#646970').text(emptyMsg)); return; }
            items.forEach(function(it){ $ul.append($('<li>').append($('<span>').text(it.label)).append($('<strong>').text(seomuFmtNum(it.value)))); });
        }
        window.seomuLastAnalytics = null;
        function seomuCsvCell(val) {
            var s = (val === null || typeof val === 'undefined') ? '' : String(val);
            if (/^[=+\-@\t\r]/.test(s)) s = "'" + s;
            return '"' + s.replace(/"/g, '""') + '"';
        }
        $('#btn-ga4-settings').click(function(e){ e.preventDefault(); $('#seomu-ga-modal-backdrop').addClass('is-open'); });
        $('#btn-ga-modal-close, #btn-ga-modal-cancel').click(function(e){ e.preventDefault(); $('#seomu-ga-modal-backdrop').removeClass('is-open'); });
        $('#seomu-ga-modal-backdrop').click(function(e){ if (e.target === this) $(this).removeClass('is-open'); });
        $('#btn-an-export').click(function(e){
            e.preventDefault();
            var d = window.seomuLastAnalytics;
            if (!d) { seomuToast('Data statistik belum dimuat.', 'warning'); return; }
            var rows = [];
            rows.push(['SEOMu Pro Analytics Export', d.source === 'ga4' ? 'GA4 Live' : 'Native Lokal', 'Range: ' + d.range]);
            rows.push([]);
            rows.push(['Metric', 'Value']);
            rows.push(['Pageviews', d.kpis.pageviews]);
            rows.push(['Users / Visitors', d.kpis.users]);
            rows.push(['Sessions', d.kpis.sessions === null ? '' : d.kpis.sessions]);
            rows.push(['Avg. Duration (sec)', d.kpis.avg_dur === null ? '' : d.kpis.avg_dur]);
            rows.push(['Bounce Rate (%)', d.kpis.bounce === null ? '' : d.kpis.bounce]);
            rows.push([]);
            rows.push(['Tanggal', 'Pageviews', 'Users/Visitors']);
            (d.chart.labels || []).forEach(function(lb, i){ rows.push([lb, d.chart.views[i] || 0, d.chart.users[i] || 0]); });
            rows.push([]);
            rows.push(['Top Halaman', 'Path', 'Views', 'Users']);
            (d.top_pages || []).forEach(function(pg){ rows.push([pg.title, pg.path, pg.views, pg.users]); });
            if (d.sources && d.sources.length) { rows.push([]); rows.push(['Traffic Source', 'Sessions']); d.sources.forEach(function(s){ rows.push([s.label, s.value]); }); }
            if (d.devices && d.devices.length) { rows.push([]); rows.push(['Device', 'Sessions']); d.devices.forEach(function(dv){ rows.push([dv.label, dv.value]); }); }
            var csv = '\uFEFF' + rows.map(function(r){ return r.map(seomuCsvCell).join(','); }).join('\r\n');
            var blob = new Blob([csv], {type: 'text/csv;charset=utf-8;'});
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a'); a.href = url; a.download = 'seomu-analytics-' + d.range + '.csv';
            document.body.appendChild(a); a.click(); document.body.removeChild(a); URL.revokeObjectURL(url);
            seomuToast('Statistik berhasil diunduh (CSV).', 'success');
        });
        window.seomuAnSource = 'auto';
        window.seomuLoadAnalytics = function(force) {
            $('#seomu-an-source').text('Memuat...').removeClass('is-ga4');
            $.post(seomuAjaxUrl, {action:'seomu_get_hybrid_analytics', nonce:seomuNonce, range:$('#seomu-an-range').val(), source:window.seomuAnSource, refresh:force?1:0}, function(r){
                if (!r.success || !r.data) { seomuToast('Gagal memuat statistik.', 'error'); return; }
                var d = r.data;
                window.seomuLastAnalytics = d;
                $('#seomu-an-source').text(d.source==='ga4' ? 'GA4 Live' : 'Native Lokal').toggleClass('is-ga4', d.source==='ga4');
                if (d.notice) { $('#seomu-an-notice').text(d.notice).show(); } else { $('#seomu-an-notice').hide(); }
                $('#kpi-pv').text(seomuFmtNum(d.kpis.pageviews));
                $('#kpi-uv').text(seomuFmtNum(d.kpis.users));
                $('#kpi-sess').text(seomuFmtNum(d.kpis.sessions));
                $('#kpi-dur').text(seomuFmtDur(d.kpis.avg_dur));
                $('#kpi-bounce').text(d.kpis.bounce===null ? '—' : d.kpis.bounce + '%');
                seomuRenderSvgChart(d.chart.labels, d.chart.views, d.chart.users);
                var $tb = $('#seomu-an-pages').empty();
                if (!d.top_pages || !d.top_pages.length) { $tb.append($('<tr>').append($('<td colspan="3">').css({'text-align':'center','color':'#646970'}).text('Belum ada data.'))); }
                else { d.top_pages.forEach(function(pg){ $tb.append($('<tr>').append($('<td>').append($('<div>').css('font-weight','600').text(pg.title)).append($('<div style="font-size:11px;color:#646970;">').text(pg.path))).append($('<td>').text(seomuFmtNum(pg.views))).append($('<td>').text(seomuFmtNum(pg.users)))); }); }
                seomuFillList('seomu-an-sources', d.sources, d.source==='ga4' ? 'Belum ada data.' : 'Tersedia saat GA4 Live aktif.');
                seomuFillList('seomu-an-devices', d.devices, d.source==='ga4' ? 'Belum ada data.' : 'Tersedia saat GA4 Live aktif.');
            });
        };
        $('#seomu-an-range').change(function(){ window.seomuLoadAnalytics(false); });
        $('#btn-an-refresh').click(function(e){ e.preventDefault(); window.seomuLoadAnalytics(true); });
        $(document).on('click', '.seomu-src-switch button[data-an-src]', function(){
            window.seomuAnSource = $(this).attr('data-an-src');
            $('.seomu-src-switch button[data-an-src]').removeClass('is-active');
            $(this).addClass('is-active');
            window.seomuLoadAnalytics(false);
        });
        $(document).on('click', '.seomu-chart-switch button[data-chart-mode]', function(){
            var mode = $(this).attr('data-chart-mode');
            window.seomuChartMode = mode;
            $('.seomu-mode-switch button[data-chart-mode]').removeClass('is-active');
            $(this).addClass('is-active');
            if (window.seomuLastAnalytics && window.seomuLastAnalytics.chart) {
                seomuRenderSvgChart(window.seomuLastAnalytics.chart.labels, window.seomuLastAnalytics.chart.views, window.seomuLastAnalytics.chart.users, mode);
            }
        });
        <?php if ( ( isset( $_GET['page'] ) && $_GET['page'] === 'seomu-analytics' ) || ( isset( $_GET['tab'] ) && $_GET['tab'] === 'analytics' ) ) : ?>
        seomuOpenTab(null, 'view-analytics');
        if (typeof window.seomuLoadAnalytics === 'function') window.seomuLoadAnalytics(false);
        <?php endif; ?>
        $('#btn-reset-links').click(function(e){ e.preventDefault(); $('#reset-link-msg').text('⏳...'); $.post(seomuAjaxUrl, {action:'seomu_reset_link_cache', nonce:seomuNonce}, function(r){ $('#reset-link-msg').text(r.success?'✅ '+r.data:'❌ Error'); seomuToast(r.success?r.data:'Gagal reset', r.success?'success':'error'); }); });
        var isRun=false; function runBulk(a,b){ $.post(seomuAjaxUrl,{action:a, nonce:seomuNonce},function(r){ if(r.success&&r.data.status!=='done'){ $('#bulk-log').prepend($('<div>').text(r.data.title)); runBulk(a,b); } else { $('#bulk-log').prepend($('<div style="color:#0f0">').text('Done.')); $(b).prop('disabled',false).text('Start Again'); isRun=false; } }); }
        $('#btn-bulk-text').click(function(){ if(!isRun){ isRun=true; $(this).prop('disabled',true).text('Running...'); runBulk('seomu_ajax_bulk_meta',this); } });
        $('#btn-bulk-img').click(function(){ if(!isRun){ isRun=true; $(this).prop('disabled',true).text('Running...'); runBulk('seomu_ajax_bulk_image',this); } });
        $('#btn-bulk-archive').click(function(e){ e.preventDefault(); var $btn=$(this); seomuConfirmModal('Arsipkan DB Lama?', 'Data tahun lalu akan dipindahkan ke tabel arsip.', function(){ $btn.prop('disabled',true).text('Mengarsip...'); $('#bulk-log').prepend($('<div style="color:#ff0;">').text('⏳ Mengarsipkan DB lama...')); $.post(seomuAjaxUrl, {action:'seomu_archive_old_db', nonce:seomuNonce}, function(r){ var msg=(r.data&&r.data.title)?r.data.title:(r.data||(r.success?'Arsip selesai.':'Gagal.')); $('#bulk-log').prepend($('<div>').css('color',r.success?'#0f0':'#f55').text((r.success?'✅ ':'❌ ')+msg)); seomuToast(msg, r.success?'success':'error'); $btn.prop('disabled',false).text('📦 Arsip DB Lama'); }); }); });
    });
    </script>
    <?php
}
