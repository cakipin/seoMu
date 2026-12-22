<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 📰 SEOMu GOOGLE NEWS, SITEMAP, WEBMASTER & ALL-POSTS SEO
 * -----------------------------------------------------------------------------
 * 1. Google News XML Sitemap (/sitemap-news.xml) — 48 jam terakhir, anti-noindex.
 * 2. Exclude artikel noindex dari WordPress core /wp-sitemap.xml.
 * 3. Tambahkan directive Sitemap: .../sitemap-news.xml ke robots.txt.
 * 4. Kolom status 'SEOMu SEO' pada tabel Posts -> All Posts.
 * 5. Card Pengaturan Google News & Verifikasi Webmaster (GSC/Bing) di Data Link.
 * -----------------------------------------------------------------------------
 */

if ( ! function_exists( 'seomu_extract_verify_code' ) ) {
    function seomu_extract_verify_code( $input ) {
        $input = trim( wp_unslash( (string) $input ) );
        if ( $input === '' ) return '';
        if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $input, $m ) ) {
            return sanitize_text_field( trim( $m[1] ) );
        }
        return sanitize_text_field( $input );
    }
}

if ( ! function_exists( 'seomu_xml_esc' ) ) {
    function seomu_xml_esc( $str ) {
        return htmlspecialchars( (string) $str, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! function_exists( 'seomu_build_news_sitemap_xml' ) ) {
    function seomu_build_news_sitemap_xml( $posts = null ) {
        $pub_name = trim( (string) get_option( 'seomu_gnews_name', '' ) );
        if ( $pub_name === '' ) $pub_name = get_bloginfo( 'name' );

        $pub_lang = strtolower( trim( (string) get_option( 'seomu_gnews_lang', 'id' ) ) );
        if ( $pub_lang === '' ) $pub_lang = 'id';

        if ( $posts === null ) {
            $q = new WP_Query( [
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => 1000,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'no_found_rows'  => true,
                'date_query'     => [
                    [ 'after' => '48 hours ago', 'inclusive' => true ],
                ],
                'meta_query'     => [
                    'relation' => 'OR',
                    [ 'key' => '_seomu_noindex', 'compare' => 'NOT EXISTS' ],
                    [ 'key' => '_seomu_noindex', 'value' => '1', 'compare' => '!=' ],
                ],
            ] );
            $posts = $q->posts ?: [];
        }

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";

        foreach ( $posts as $p ) {
            $pid  = intval( is_object( $p ) ? $p->ID : $p );
            $loc  = get_permalink( $pid );
            $date = get_the_date( 'c', $pid );
            $tit  = html_entity_decode( (string) get_the_title( $pid ), ENT_QUOTES, 'UTF-8' );
            if ( ! $loc ) continue;

            $xml .= "  <url>\n";
            $xml .= '    <loc>' . seomu_xml_esc( $loc ) . "</loc>\n";
            $xml .= "    <news:news>\n";
            $xml .= "      <news:publication>\n";
            $xml .= '        <news:name>' . seomu_xml_esc( $pub_name ) . "</news:name>\n";
            $xml .= '        <news:language>' . seomu_xml_esc( $pub_lang ) . "</news:language>\n";
            $xml .= "      </news:publication>\n";
            $xml .= '      <news:publication_date>' . seomu_xml_esc( $date ) . "</news:publication_date>\n";
            $xml .= '      <news:title>' . seomu_xml_esc( $tit ) . "</news:title>\n";
            $xml .= "    </news:news>\n";
            $xml .= "  </url>\n";
        }

        $xml .= "</urlset>\n";
        return $xml;
    }
}

// 1. VIRTUAL ENDPOINT: /sitemap-news.xml
add_action( 'parse_request', function() {
    if ( ! get_option( 'seomu_enable_news_sitemap' ) ) return;
    $uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
    if ( $uri === '' || basename( $uri ) !== 'sitemap-news.xml' ) return;

    if ( ! headers_sent() ) {
        status_header( 200 );
        header( 'Content-Type: application/xml; charset=UTF-8' );
        header( 'X-Robots-Tag: noindex, follow' );
    }
    echo seomu_build_news_sitemap_xml();
    exit;
}, 5 );

// 2A. ON/OFF WORDPRESS CORE SITEMAP (/wp-sitemap.xml — anti-duplikat plugin sitemap lain)
add_filter( 'wp_sitemaps_enabled', function( $enabled ) {
    if ( ! get_option( 'seomu_enable_core_sitemap' ) ) return false;
    return $enabled;
} );

// 2B. EXCLUDE NOINDEX DARI WORDPRESS CORE /wp-sitemap.xml
add_filter( 'wp_sitemaps_posts_query_args', function( $args, $post_type ) {
    if ( $post_type !== 'post' && $post_type !== 'page' ) return $args;
    $meta_q = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : [];
    $meta_q[] = [
        'relation' => 'OR',
        [ 'key' => '_seomu_noindex', 'compare' => 'NOT EXISTS' ],
        [ 'key' => '_seomu_noindex', 'value' => '1', 'compare' => '!=' ],
    ];
    $args['meta_query'] = $meta_q;
    return $args;
}, 10, 2 );

// 3. TAMBAHKAN NEWS SITEMAP KE robots.txt
add_filter( 'robots_txt', function( $output ) {
    if ( get_option( 'seomu_enable_news_sitemap' ) ) {
        $news_url = home_url( '/sitemap-news.xml' );
        if ( strpos( $output, $news_url ) === false ) {
            $output = rtrim( $output ) . "\nSitemap: " . $news_url . "\n";
        }
    }
    return $output;
}, 20 );

// 4. KOLOM STATUS SEO DI TABEL POSTS -> ALL POSTS
add_filter( 'manage_post_posts_columns', function( $cols ) {
    $cols['seomu_seo'] = 'SEOMu SEO';
    return $cols;
} );

add_action( 'manage_post_posts_custom_column', function( $col, $post_id ) {
    if ( $col !== 'seomu_seo' ) return;
    $kw      = (string) ( get_post_meta( $post_id, '_seomu_focus_kw', true ) ?: get_post_meta( $post_id, '_yoast_wpseo_focuskw', true ) );
    $desc    = (string) ( get_post_meta( $post_id, 'seomu_meta_desc', true ) ?: get_post_meta( $post_id, '_yoast_wpseo_metadesc', true ) );
    $noindex = get_post_meta( $post_id, '_seomu_noindex', true ) === '1';

    $dot_color = $desc !== '' ? '#059669' : '#94a3b8';
    $dot_label = $desc !== '' ? 'Meta OK' : 'No Meta';
    echo '<div style="font-size:11.5px; line-height:1.45;">';
    echo '<div><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:' . $dot_color . ';margin-right:4px;"></span><strong>' . esc_html( $dot_label ) . '</strong></div>';
    if ( $kw !== '' ) {
        echo '<div style="color:#475569;">KW: ' . esc_html( $kw ) . '</div>';
    }
    if ( $noindex ) {
        echo '<span style="display:inline-block;margin-top:2px;padding:1px 6px;border-radius:999px;background:#fef2f2;color:#b91c1c;font-size:10px;font-weight:700;">NOINDEX</span>';
    }
    echo '</div>';
}, 10, 2 );

// 5. CARD ADMIN: GOOGLE NEWS & WEBMASTER VERIFICATION (Tab Data Link)
if ( ! function_exists( 'seomu_render_gnews_card' ) ) {
    function seomu_render_gnews_card() {
        $news_url   = home_url( '/sitemap-news.xml' );
        $wp_sitemap = home_url( '/wp-sitemap.xml' );
        $rss_url    = home_url( '/feed/' );
        $gnews_on   = (bool) get_option( 'seomu_enable_news_sitemap' );
        ?>
        <div class="seomu-card">
            <h3>🔍 Webmaster Verification (Google &amp; Bing)</h3>
            <table class="form-table">
                <tr>
                    <th>Google Search Console</th>
                    <td>
                        <input type="text" name="seomu_gsc_verify" value="<?php echo esc_attr( get_option( 'seomu_gsc_verify' ) ); ?>" class="seomu-input code-box" placeholder="Paste verification code or full &lt;meta name=&quot;google-site-verification&quot; ...&gt; tag">
                        <p class="desc-text">Paste the code (full meta tags are extracted automatically). <a href="https://search.google.com/search-console" target="_blank" rel="noopener noreferrer">Open Search Console ↗</a></p>
                    </td>
                </tr>
                <tr>
                    <th>Bing Webmaster</th>
                    <td>
                        <input type="text" name="seomu_bing_verify" value="<?php echo esc_attr( get_option( 'seomu_bing_verify' ) ); ?>" class="seomu-input code-box" placeholder="Paste verification code or full &lt;meta name=&quot;msvalidate.01&quot; ...&gt; tag">
                        <p class="desc-text"><a href="https://www.bing.com/webmasters" target="_blank" rel="noopener noreferrer">Open Bing Webmaster ↗</a></p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="seomu-card" data-seomu-card-for="seomu_enable_news_sitemap">
            <h3>📰 Google News &amp; Publisher Center</h3>
            <table class="form-table">
                <tr>
                    <th>Publication Name</th>
                    <td><input type="text" name="seomu_gnews_name" value="<?php echo esc_attr( get_option( 'seomu_gnews_name', get_bloginfo( 'name' ) ) ); ?>" class="seomu-input" style="max-width:320px;" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></td>
                </tr>
                <tr>
                    <th>Language (ISO 639-1)</th>
                    <td><input type="text" name="seomu_gnews_lang" value="<?php echo esc_attr( get_option( 'seomu_gnews_lang', 'id' ) ); ?>" class="seomu-input code-box" style="max-width:100px;" placeholder="id"></td>
                </tr>
                <tr>
                    <th>Publisher Logo URL</th>
                    <td>
                        <input type="url" name="seomu_publisher_logo" value="<?php echo esc_attr( get_option( 'seomu_publisher_logo' ) ); ?>" class="seomu-input" placeholder="https://domainanda.com/logo-news.png">
                        <p class="desc-text">Used for <code>NewsArticle.publisher.logo</code> schema (PNG/JPG recommended).</p>
                    </td>
                </tr>
                <tr>
                    <th>Submission URLs</th>
                    <td>
                        <div style="font-size:12px; line-height:1.75; color:#2c3338;">
                            <div><strong>News Sitemap (48h):</strong> <a href="<?php echo esc_url( $news_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $news_url ); ?></a> <?php echo $gnews_on ? '<span style="color:#059669;font-weight:700;">● Active</span>' : '<span style="color:#64748b;">(Enable toggle in Features tab)</span>'; ?></div>
                            <div><strong>Core XML Sitemap:</strong> <a href="<?php echo esc_url( $wp_sitemap ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $wp_sitemap ); ?></a> <?php echo get_option( 'seomu_enable_core_sitemap' ) ? '<span style="color:#059669;font-weight:700;">● Active</span>' : '<span style="color:#64748b;">(Disabled — using another plugin)</span>'; ?></div>
                            <div><strong>RSS Feed:</strong> <a href="<?php echo esc_url( $rss_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $rss_url ); ?></a></div>
                            <div style="margin-top:6px;"><a class="button button-secondary button-small" href="https://publishercenter.google.com/" target="_blank" rel="noopener noreferrer">Submit to Google Publisher Center ↗</a></div>
                        </div>
                    </td>
                </tr>
            </table>
        </div>
        <?php
    }
}
