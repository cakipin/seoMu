<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 🌐 SEOMu STANDALONE SEO HEAD ENGINE (P0 + P1 + Schema JSON-LD)
 * -----------------------------------------------------------------------------
 * 1. Auto-detect Yoast/RankMath/AIOSEO agar tidak terjadi double meta tag.
 * 2. Output <title>, meta description, canonical, meta robots.
 * 3. OpenGraph (og:*) & Twitter Cards (twitter:*) dengan 4-level image fallback.
 * 4. Schema.org JSON-LD: WebSite, NewsArticle/BlogPosting, WebPage, BreadcrumbList.
 * -----------------------------------------------------------------------------
 */

if ( ! function_exists( 'seomu_has_external_seo_plugin' ) ) {
    function seomu_has_external_seo_plugin() {
        return defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' )
            || defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' )
            || defined( 'AIOSEO_VERSION' );
    }
}

if ( ! function_exists( 'seomu_get_post_seo_meta' ) ) {
    function seomu_get_post_seo_meta( $post_id ) {
        $title = get_post_meta( $post_id, '_seomu_seo_title', true );
        if ( $title === '' ) $title = get_post_meta( $post_id, '_yoast_wpseo_title', true );

        $desc = get_post_meta( $post_id, 'seomu_meta_desc', true );
        if ( $desc === '' ) $desc = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );

        $kw = get_post_meta( $post_id, '_seomu_focus_kw', true );
        if ( $kw === '' ) $kw = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );

        return [
            'title'    => (string) $title,
            'desc'     => (string) $desc,
            'kw'       => (string) $kw,
            'og_image' => (string) get_post_meta( $post_id, '_seomu_og_image', true ),
            'noindex'  => get_post_meta( $post_id, '_seomu_noindex', true ) === '1',
            'nofollow' => get_post_meta( $post_id, '_seomu_nofollow', true ) === '1',
        ];
    }
}

if ( ! function_exists( 'seomu_abs_url' ) ) {
    function seomu_abs_url( $url ) {
        $url = trim( (string) $url );
        if ( $url === '' ) return '';
        if ( strpos( $url, '//' ) === 0 ) {
            return ( is_ssl() ? 'https:' : 'http:' ) . $url;
        }
        if ( strpos( $url, 'http://' ) !== 0 && strpos( $url, 'https://' ) !== 0 ) {
            return home_url( '/' . ltrim( $url, '/' ) );
        }
        return $url;
    }
}

if ( ! function_exists( 'seomu_resolve_social_image' ) ) {
    function seomu_resolve_social_image( $post_id = 0 ) {
        $img_url = '';
        $width   = 0;
        $height  = 0;

        if ( $post_id > 0 ) {
            $custom = trim( (string) get_post_meta( $post_id, '_seomu_og_image', true ) );
            if ( $custom !== '' ) {
                $img_url = seomu_abs_url( $custom );
            }

            if ( $img_url === '' && function_exists( 'has_post_thumbnail' ) && has_post_thumbnail( $post_id ) ) {
                $thumb_id = get_post_thumbnail_id( $post_id );
                $src = wp_get_attachment_image_src( $thumb_id, 'large' );
                if ( is_array( $src ) && ! empty( $src[0] ) ) {
                    $img_url = seomu_abs_url( $src[0] );
                    $width   = intval( $src[1] ?? 0 );
                    $height  = intval( $src[2] ?? 0 );
                }
            }

            if ( $img_url === '' ) {
                $content = (string) get_post_field( 'post_content', $post_id );
                if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $m ) ) {
                    $img_url = seomu_abs_url( $m[1] );
                }
            }
        }

        if ( $img_url === '' ) {
            $default = trim( (string) get_option( 'seomu_default_og_image', '' ) );
            if ( $default !== '' ) {
                $img_url = seomu_abs_url( $default );
            }
        }

        return [
            'url'    => $img_url,
            'width'  => $width,
            'height' => $height,
        ];
    }
}

if ( ! function_exists( 'seomu_build_json_ld' ) ) {
    function seomu_build_json_ld() {
        $site_name = get_bloginfo( 'name' );
        $home_url  = home_url( '/' );
        $graph     = [];

        if ( is_front_page() || is_home() ) {
            $graph[] = [
                '@context'        => 'https://schema.org',
                '@type'           => 'WebSite',
                'name'            => $site_name,
                'url'             => $home_url,
                'potentialAction' => [
                    '@type'       => 'SearchAction',
                    'target'      => [
                        '@type'       => 'EntryPoint',
                        'urlTemplate' => home_url( '/?s={search_term_string}' ),
                    ],
                    'query-input' => 'required name=search_term_string',
                ],
            ];
            return $graph;
        }

        if ( is_singular() ) {
            global $post;
            if ( ! $post ) return $graph;
            $meta      = seomu_get_post_seo_meta( $post->ID );
            $permalink = get_permalink( $post->ID );
            $headline  = $meta['title'] !== '' ? $meta['title'] : get_the_title( $post->ID );
            $desc      = $meta['desc'] !== '' ? $meta['desc'] : wp_trim_words( wp_strip_all_tags( $post->post_content ), 24 );
            $img       = seomu_resolve_social_image( $post->ID );

            $breadcrumbs = [
                [
                    '@type'    => 'ListItem',
                    'position' => 1,
                    'name'     => 'Beranda',
                    'item'     => $home_url,
                ],
            ];

            if ( $post->post_type === 'post' ) {
                $pub_logo = trim( (string) get_option( 'seomu_publisher_logo', '' ) );
                $publisher = [
                    '@type' => 'Organization',
                    'name'  => $site_name,
                ];
                if ( $pub_logo !== '' ) {
                    $publisher['logo'] = [ '@type' => 'ImageObject', 'url' => seomu_abs_url( $pub_logo ) ];
                }
                $article = [
                    '@context'         => 'https://schema.org',
                    '@type'            => get_option( 'seomu_enable_news_sitemap' ) ? 'NewsArticle' : 'BlogPosting',
                    'mainEntityOfPage' => [ '@type' => 'WebPage', '@id' => $permalink ],
                    'headline'         => $headline,
                    'description'      => $desc,
                    'datePublished'    => get_the_date( 'c', $post->ID ),
                    'dateModified'     => get_the_modified_date( 'c', $post->ID ),
                    'author'           => [
                        '@type' => 'Person',
                        'name'  => get_the_author_meta( 'display_name', $post->post_author ) ?: $site_name,
                    ],
                    'publisher'        => $publisher,
                ];
                if ( $img['url'] !== '' ) {
                    $article['image'] = [ $img['url'] ];
                }
                $graph[] = $article;

                $cats = get_the_category( $post->ID );
                if ( ! empty( $cats ) && isset( $cats[0]->term_id ) ) {
                    $breadcrumbs[] = [
                        '@type'    => 'ListItem',
                        'position' => 2,
                        'name'     => (string) $cats[0]->name,
                        'item'     => get_category_link( $cats[0]->term_id ),
                    ];
                }
            } else {
                $graph[] = [
                    '@context'    => 'https://schema.org',
                    '@type'       => 'WebPage',
                    'name'        => $headline,
                    'url'         => $permalink,
                    'description' => $desc,
                ];
            }

            $breadcrumbs[] = [
                '@type'    => 'ListItem',
                'position' => count( $breadcrumbs ) + 1,
                'name'     => get_the_title( $post->ID ),
                'item'     => $permalink,
            ];
            $graph[] = [
                '@context'        => 'https://schema.org',
                '@type'           => 'BreadcrumbList',
                'itemListElement' => $breadcrumbs,
            ];
        }

        return $graph;
    }
}

// 1. CUSTOM <title> TAG
add_filter( 'pre_get_document_title', function( $title ) {
    if ( is_admin() || seomu_has_external_seo_plugin() || ! get_option( 'seomu_enable_seo_head' ) ) {
        return $title;
    }
    if ( is_singular() ) {
        $meta = seomu_get_post_seo_meta( get_the_ID() );
        if ( $meta['title'] !== '' ) {
            return $meta['title'];
        }
    }
    return $title;
}, 20 );

// 2. OUTPUT HEAD TAGS (Meta Desc, Canonical, Robots, OpenGraph, Twitter, JSON-LD)
add_action( 'wp_head', 'seomu_render_seo_head', 2 );

add_action( 'wp_head', function() {
    if ( is_admin() ) return;
    $gsc  = trim( (string) get_option( 'seomu_gsc_verify', '' ) );
    $bing = trim( (string) get_option( 'seomu_bing_verify', '' ) );
    if ( $gsc !== '' )  echo '<meta name="google-site-verification" content="' . esc_attr( $gsc ) . '" />' . "\n";
    if ( $bing !== '' ) echo '<meta name="msvalidate.01" content="' . esc_attr( $bing ) . '" />' . "\n";
}, 1 );

function seomu_render_seo_head() {
    if ( is_admin() || seomu_has_external_seo_plugin() ) return;

    $enable_head   = (bool) get_option( 'seomu_enable_seo_head' );
    $enable_og     = (bool) get_option( 'seomu_enable_og_tags' );
    $enable_schema = (bool) get_option( 'seomu_enable_schema' );

    if ( ! $enable_head && ! $enable_og && ! $enable_schema ) return;

    $site_name = get_bloginfo( 'name' );
    $post_id   = is_singular() ? intval( get_the_ID() ) : 0;
    $title     = $site_name;
    $desc      = (string) get_bloginfo( 'description' );
    $canonical = home_url( '/' );
    $og_type   = 'website';
    $robots    = [ 'max-image-preview:large' ];

    if ( is_singular() && $post_id > 0 ) {
        global $post;
        $meta      = seomu_get_post_seo_meta( $post_id );
        $title     = $meta['title'] !== '' ? $meta['title'] : get_the_title( $post_id );
        $desc      = $meta['desc'] !== '' ? $meta['desc'] : wp_trim_words( wp_strip_all_tags( $post ? $post->post_content : '' ), 24 );
        $canonical = get_permalink( $post_id );
        $og_type   = ( $post && $post->post_type === 'post' ) ? 'article' : 'website';
        if ( $meta['noindex'] )  $robots[] = 'noindex';
        if ( $meta['nofollow'] ) $robots[] = 'nofollow';
    } elseif ( is_search() || is_404() ) {
        $robots[] = 'noindex';
    } elseif ( is_category() || is_tag() || is_tax() ) {
        $term = get_queried_object();
        if ( $term && isset( $term->term_id ) ) {
            $term_link = get_term_link( $term );
            if ( ! is_wp_error( $term_link ) ) $canonical = (string) $term_link;
            $title = single_term_title( '', false ) . ' | ' . $site_name;
            $tdesc = trim( wp_strip_all_tags( term_description( $term->term_id ) ) );
            if ( $tdesc !== '' ) $desc = $tdesc;
        }
    }

    echo "\n<!-- SEOMu Pro Standalone SEO -->\n";

    if ( $enable_head ) {
        if ( $desc !== '' ) {
            echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
        }
        if ( ! is_404() && $canonical !== '' ) {
            echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
        }
        echo '<meta name="robots" content="' . esc_attr( implode( ', ', $robots ) ) . '" />' . "\n";
    }

    if ( $enable_og && ! is_404() ) {
        $img = seomu_resolve_social_image( $post_id );
        echo '<meta property="og:type" content="' . esc_attr( $og_type ) . '" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr( $site_name ) . '" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
        if ( $desc !== '' ) {
            echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
        }
        echo '<meta property="og:url" content="' . esc_url( $canonical ) . '" />' . "\n";
        echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
        if ( $desc !== '' ) {
            echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '" />' . "\n";
        }
        if ( $img['url'] !== '' ) {
            echo '<meta property="og:image" content="' . esc_url( $img['url'] ) . '" />' . "\n";
            if ( $img['width'] > 0 && $img['height'] > 0 ) {
                echo '<meta property="og:image:width" content="' . intval( $img['width'] ) . '" />' . "\n";
                echo '<meta property="og:image:height" content="' . intval( $img['height'] ) . '" />' . "\n";
            }
            echo '<meta name="twitter:image" content="' . esc_url( $img['url'] ) . '" />' . "\n";
        }
    }

    if ( $enable_schema && ! is_404() ) {
        $schemas = seomu_build_json_ld();
        foreach ( $schemas as $schema ) {
            $json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
            if ( $json ) {
                echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
            }
        }
    }
    echo "<!-- /SEOMu Pro -->\n";
}
