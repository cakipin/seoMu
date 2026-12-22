<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_init', function() {
    $opts = [
        'seomu_ai_provider', 'seomu_gemini_api_key', 'seomu_ai_model', 'seomu_groq_api_key',
        'seomu_enable_ai_meta', 'seomu_enable_ai_image', 'seomu_enable_rewrite',
        'seomu_enable_tags', 'seomu_enable_watermark', 'seomu_enable_cf_auto', 'seomu_enable_interlinks',
        'seomu_cf_zone_id', 'seomu_cf_api_token',
        
        // --- IMAGE CAPTION SETTINGS (BARU) ---
        'seomu_img_prefix', 'seomu_img_suffix',
        // -------------------------------------
        
        'seomu_watermark_logo_url', 'seomu_watermark_opacity', 'seomu_watermark_position',
        'seomu_internal_links_data', 'seomu_ga4_id',
        'seomu_prompt_meta', 'seomu_prompt_image',

        // --- TAMBAHAN FIX: Opsi yang sebelumnya lupa diregistrasi ---
        'seomu_enable_autolink_titles', 
        'seomu_enable_silo_interlinks', 
        'seomu_enable_indexnow', 
        'seomu_enable_404',
        'seomu_enable_redirect' // <--- Opsi Auto-Redirect 301
    ];
    foreach($opts as $opt) register_setting('seomu_options', $opt);
});

// Load Modules
$base = plugin_dir_path(__FILE__);
require_once $base . 'admin-ui.php';           
require_once $base . 'modules/ai-core.php';    

if(file_exists($base . 'modules/bulk-runner.php')) require_once $base . 'modules/bulk-runner.php';
if(file_exists($base . 'modules/watermark.php')) require_once $base . 'modules/watermark.php';
if(file_exists($base . 'modules/cloudflare.php')) require_once $base . 'modules/cloudflare.php';
if(file_exists($base . 'frontend.php')) require_once $base . 'frontend.php';

// Helper
function seomu_get_existing_desc($post_id) {
    $d = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
    if(!$d) $d = get_post_meta($post_id, 'seomu_meta_desc', true);
    return $d;
}