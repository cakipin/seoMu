<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Meta Output
add_action('wp_head', function() {
    if(!get_option('seomu_enable_frontend') || (!is_single() && !is_page())) return;
    global $post; $desc = seomu_get_existing_desc($post->ID);
    if(!$desc) $desc = wp_trim_words($post->post_content, 20);
    echo '<meta name="description" content="'.esc_attr($desc).'">'."\n";
    echo '<link rel="canonical" href="'.get_permalink().'">'."\n";
}, 1);

// Content Filters (Links & Readtime)
add_filter('the_content', function($content) {
    if(is_admin()) return $content;
    if(get_option('seomu_enable_links') && is_single()) {
        $ls = get_option('seomu_internal_links_data');
        if($ls) foreach(explode("\n",$ls) as $l) { $p=explode('|',$l); if(count($p)==2&&trim($p[0])) $content=preg_replace('/(?!(?:[^<]+>|[^>]+<\/a>))\b('.preg_quote(trim($p[0]),'/').')\b/i','<a href="'.esc_url(trim($p[1])).'">$1</a>',$content,1); }
    }
    if(get_option('seomu_enable_readtime') && is_single()) $content='<p><em>⏱️ '.ceil(str_word_count(strip_tags($content))/200).' mnt baca</em></p>'.$content;
    return $content;
});

// Auto Redirect
add_action('post_updated', function($id,$a,$b){ if(get_option('seomu_enable_redirect')&&$b->post_name!==$a->post_name&&$b->post_status==='publish') add_post_meta($id,'_seomu_old_slug',$b->post_name); },10,3);
add_action('template_redirect', function() {
    if (!get_option('seomu_enable_redirect') || !is_404()) return;
    global $wp;
    $old_slug = sanitize_title(basename((string) $wp->request));
    if (empty($old_slug)) return;
    $q = new WP_Query([
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'no_found_rows'  => true,
        'meta_key'       => '_seomu_old_slug',
        'meta_value'     => $old_slug
    ]);
    if ($q->have_posts()) {
        wp_safe_redirect(get_permalink($q->posts[0]->ID), 301);
        exit;
    }
});