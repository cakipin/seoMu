<?php
/**
 * Plugin Name: SEOMu Pro
 * Description: Plugin SEO All-in-One: Standalone Head SEO, OpenGraph/Twitter Card, Schema JSON-LD, Google News Sitemap, Hybrid GA4 Analytics, Auto WebP, Cloudflare, AI Tools (AES-256-GCM), Auto Internal Links & IndexNow.
 * Version: 0.1.0
 * Author: Cak iPin LabMu
 * Author URI: https://muhammadiyah.or.id
 * License: GPLv2
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOMU_VERSION', '0.1.0' );
define( 'SEOMU_PATH', plugin_dir_path( __FILE__ ) );
define( 'SEOMU_URL', plugin_dir_url( __FILE__ ) );

final class SEOMu_Pro {
    
    private static $instance = null;
    public static function get_instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }

    public function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    private function load_dependencies() {
        // A. Core Files
        $core = ['inc/modules/secrets.php', 'inc/functions.php', 'inc/admin-ui.php', 'inc/frontend.php'];
        foreach($core as $f) { if(file_exists(SEOMU_PATH.$f)) require_once SEOMU_PATH.$f; }

        // B. Modules
        $mods = [
            'inc/modules/ai-core.php',      // AI
            'inc/modules/image-seo.php',    // Image Logic
            'inc/modules/watermark.php',    // Watermark
            'inc/modules/webp-converter.php', // Auto WebP
            'inc/modules/cloudflare.php',   // Cloudflare
            'inc/modules/bulk-runner.php',  // Bulk Tools
            'inc/modules/indexnow.php',     // IndexNow
            'inc/modules/monitor-404.php',  // 404 Monitor
            'inc/modules/auto-links.php',   // Internal Links
            'inc/modules/analytics.php',    // Analytics (Tracker)
            'inc/modules/ga4-api.php',      // GA4 Live Data API (Hybrid)
            'inc/modules/seo-head.php',     // Standalone Head SEO, OG & Schema
            'inc/modules/seo-metabox.php',  // Standalone SEO Metabox Editor
            'inc/modules/google-news.php'   // Google News Sitemap & Webmaster
        ];
        foreach($mods as $m) { if(file_exists(SEOMU_PATH.$m)) require_once SEOMU_PATH.$m; }
    }

    private function init_hooks() {
        // 1. REGISTER SETTINGS
        add_action('admin_init', function() {
            $options = [
                'seomu_ai_provider', 'seomu_gemini_api_key', 'seomu_groq_api_key', 'seomu_ai_model',
                'seomu_cf_zone_id', 'seomu_cf_api_token',
                'seomu_img_prefix', 'seomu_img_suffix', 'seomu_default_og_image', 'seomu_watermark_logo_url', 'seomu_watermark_position', 'seomu_watermark_opacity',
                'seomu_ga4_id', 'seomu_ga4_property_id', 'seomu_ga4_service_account_json', 'seomu_indexnow_key', 'seomu_internal_links_data', 'seomu_404_logs', 'seomu_looker_url',
                // SWITCHES
                'seomu_enable_ai_meta', 
                'seomu_enable_ai_image', 
                'seomu_enable_tags', 
                'seomu_enable_rewrite', 
                'seomu_enable_watermark', 
                'seomu_enable_webp', 
                'seomu_webp_quality', 
                'seomu_enable_cf_auto', 
                'seomu_enable_interlinks', 
                'seomu_enable_autolink_titles', 
                'seomu_enable_silo_interlinks',
                'seomu_enable_indexnow', 
                'seomu_enable_404',
                'seomu_enable_redirect',
                'seomu_enable_bulk_tools',
                'seomu_enable_analytics',
                'seomu_enable_seo_head',
                'seomu_enable_og_tags',
                'seomu_enable_schema',
                'seomu_enable_news_sitemap',
                'seomu_enable_core_sitemap',
                'seomu_gnews_name',
                'seomu_gnews_lang',
                'seomu_publisher_logo'
            ];
            
            foreach ($options as $opt) { 
                register_setting('seomu_options', $opt); 
            }

            // Encrypt Secret API Keys & Token (AES-256-GCM, empty preserves old value)
            foreach (['seomu_cf_api_token', 'seomu_groq_api_key', 'seomu_gemini_api_key', 'seomu_ga4_service_account_json'] as $secret_opt) {
                register_setting('seomu_options', $secret_opt, [
                    'sanitize_callback' => function($val) use ($secret_opt) {
                        return seomu_sanitize_secret_option($val, $secret_opt);
                    }
                ]);
            }

            // Extract verification code if user pastes full <meta> tag
            foreach (['seomu_gsc_verify', 'seomu_bing_verify'] as $v_opt) {
                register_setting('seomu_options', $v_opt, [
                    'sanitize_callback' => function($val) {
                        return function_exists('seomu_extract_verify_code') ? seomu_extract_verify_code($val) : sanitize_text_field((string) $val);
                    }
                ]);
            }

            // Sanitize GA4 Property ID (digits only)
            register_setting('seomu_options', 'seomu_ga4_property_id', [
                'sanitize_callback' => function($val) {
                    return preg_replace('/\D/', '', (string) $val);
                }
            ]);

            // Clamp WebP Quality (10-100)
            register_setting('seomu_options', 'seomu_webp_quality', [
                'sanitize_callback' => function($val) {
                    $q = intval($val);
                    if ($q <= 0) return 82;
                    return max(10, min(100, $q));
                }
            ]);

            // Fix Looker URL
            register_setting('seomu_options', 'seomu_looker_url', [
                'sanitize_callback' => function($url) {
                    $url = esc_url_raw($url);
                    if (strpos($url, 'lookerstudio.google.com') !== false && strpos($url, '/embed/') === false && strpos($url, '/reporting/') !== false) {
                        $url = str_replace('/reporting/', '/embed/reporting/', $url);
                    }
                    return $url;
                }
            ]);
        });

        // 2. Unlock Yoast REST API
        add_action('init', function() {
            foreach(['_yoast_wpseo_title','_yoast_wpseo_metadesc','_yoast_wpseo_focuskw'] as $k) {
                register_post_meta('post', $k, ['show_in_rest'=>true,'single'=>true,'type'=>'string','auth_callback'=>function(){return current_user_can('edit_posts');}]);
            }
        });

        // 3. Admin Assets (UPDATED FOR V26)
        add_action('admin_enqueue_scripts', function($h) {
            if(strpos($h,'seomu')!==false) {
                // Style Tab
                wp_add_inline_style('admin-bar', '.seomu-tab-pane{display:none}.seomu-tab-pane.active{display:block;animation:f 0.5s}@keyframes f{from{opacity:0}to{opacity:1}}');
                
                // 1. Local Assets (Style & Script Dashboard)
                wp_enqueue_style( 'seomu-css', SEOMU_URL . 'assets/style.css', [], SEOMU_VERSION );
                wp_enqueue_script( 'seomu-js', SEOMU_URL . 'assets/script.js', ['jquery'], SEOMU_VERSION, true );

                // 4. Data untuk JS (AJAX URL & Nonce)
                wp_localize_script( 'seomu-js', 'seomu_vars', [
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'nonce'    => wp_create_nonce( 'seomu_nonce' )
                ]);
            }
        });

        // 4. Credit Footer
        add_filter('admin_footer_text', function($text) {
            if(isset($_GET['page']) && $_GET['page'] == 'seomu-pro') return '<span style="font-weight:bold;">🛠️ SEOMu Pro dikembangkan oleh <a href="#" style="text-decoration:none; color:#2271b1;">Cak iPin LabMu</a></span>';
            return $text;
        });
    }
}

// 5. DATABASE INSTALLER (Create Tables on Activation)
register_activation_hook(__FILE__, 'seomu_install_db');
function seomu_install_db() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

    // Tabel 1: Statistik Harian Global
    $table_stats = $wpdb->prefix . 'seomu_stats';
    $sql_stats = "CREATE TABLE $table_stats (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        date date NOT NULL,
        pageviews mediumint(9) DEFAULT 0,
        visitors mediumint(9) DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY date (date)
    ) $charset_collate;";
    dbDelta($sql_stats);

    // Tabel 2: Statistik Per Post (Untuk Konten Populer)
    $table_posts = $wpdb->prefix . 'seomu_post_stats';
    $sql_posts = "CREATE TABLE $table_posts (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        post_id bigint(20) NOT NULL,
        date date NOT NULL,
        views mediumint(9) DEFAULT 0,
        visitors mediumint(9) DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY post_date (post_id, date)
    ) $charset_collate;";
    dbDelta($sql_posts);
}

add_action('plugins_loaded', ['SEOMu_Pro','get_instance']);