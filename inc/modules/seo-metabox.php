<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 📝 SEOMu STANDALONE SEO METABOX (Editor Panel — Clean Toggle-Aware)
 * -----------------------------------------------------------------------------
 * 1. Hanya menampilkan field yang switchnya ON (bersih & tanpa duplikasi).
 * 2. Jika plugin SEO lain (Yoast/RankMath/AIOSEO) aktif, field Head SEO & OG
 *    disembunyikan otomatis; alat AI tetap dapat dipakai bila diaktifkan.
 * 3. Menyimpan ke meta mandiri (_seomu_*) & sinkron ke _yoast_wpseo_* bila ada.
 * -----------------------------------------------------------------------------
 */

if ( ! function_exists( 'seomu_get_metabox_flags' ) ) {
    function seomu_get_metabox_flags() {
        $has_ext     = function_exists( 'seomu_has_external_seo_plugin' ) && seomu_has_external_seo_plugin();
        $show_head   = (bool) get_option( 'seomu_enable_seo_head' ) && ! $has_ext;
        $show_og     = (bool) get_option( 'seomu_enable_og_tags' ) && ! $has_ext;
        $show_meta   = $show_head || (bool) get_option( 'seomu_enable_ai_meta' );
        $show_gen    = (bool) get_option( 'seomu_enable_ai_meta' ) || (bool) get_option( 'seomu_enable_tags' );
        $show_rw     = (bool) get_option( 'seomu_enable_rewrite' );
        $show_kw_btn = (bool) get_option( 'seomu_enable_ai_meta' ) || $show_rw;
        $show_wm     = (bool) get_option( 'seomu_enable_watermark' );
        $any         = $show_head || $show_og || $show_meta || $show_gen || $show_rw || $show_kw_btn || $show_wm;

        return compact( 'has_ext', 'show_head', 'show_og', 'show_meta', 'show_gen', 'show_rw', 'show_kw_btn', 'show_wm', 'any' );
    }
}

add_action( 'add_meta_boxes', function() {
    $flags = seomu_get_metabox_flags();
    if ( ! $flags['any'] ) return; // Clean: jangan tampilkan metabox kosong
    $box_title = $flags['show_head'] ? '🚀 SEOMu SEO & AI Tools' : '🚀 SEOMu AI Tools';
    add_meta_box( 'seomu_pro_tools', $box_title, 'seomu_render_metabox', [ 'post', 'page' ], 'normal', 'high' );
} );

function seomu_render_metabox( $post ) {
    $flags = seomu_get_metabox_flags();

    $seo_title = get_post_meta( $post->ID, '_seomu_seo_title', true );
    if ( $seo_title === '' ) $seo_title = get_post_meta( $post->ID, '_yoast_wpseo_title', true );

    $desc = get_post_meta( $post->ID, 'seomu_meta_desc', true );
    if ( $desc === '' ) $desc = get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );

    $focus_kw = get_post_meta( $post->ID, '_seomu_focus_kw', true );
    if ( $focus_kw === '' ) $focus_kw = get_post_meta( $post->ID, '_yoast_wpseo_focuskw', true );

    $og_image = (string) get_post_meta( $post->ID, '_seomu_og_image', true );
    $noindex  = get_post_meta( $post->ID, '_seomu_noindex', true ) === '1';
    $nofollow = get_post_meta( $post->ID, '_seomu_nofollow', true ) === '1';
    $wm_state = get_post_meta( $post->ID, 'seomu_enable_wm_post', true ) ?: 'yes';
    $site_url = rtrim( home_url(), '/' );
    $slug_val = (string) $post->post_name;

    wp_nonce_field( 'seomu_mb_save', 'seomu_mb_nonce' );
    ?>
    <div class="seomu-metabox">
        <style>
            .seomu-metabox { font-size: 13px; color: #1d2327; }
            .seomu-serp { background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; margin-bottom: 12px; }
            .seomu-serp-url { font-size: 11.5px; color: #202124; margin-bottom: 2px; word-break: break-all; }
            .seomu-serp-title { font-size: 17px; color: #1a0dab; font-weight: 500; line-height: 1.3; margin-bottom: 2px; }
            .seomu-serp-desc { font-size: 12.5px; color: #4d5156; line-height: 1.45; }
            .seomu-mb-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 10px; }
            .seomu-mb-field { margin-bottom: 10px; }
            .seomu-mb-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; gap: 8px; }
            .seomu-mb-head label { font-weight: 600; color: #1d2327; font-size: 12.5px; }
            .seomu-mb-counter { font-size: 11px; color: #646970; font-weight: 600; }
            .seomu-mb-counter.is-ok { color: #059669; }
            .seomu-mb-counter.is-warn { color: #b45309; }
            .seomu-mb-input { width: 100%; padding: 6px 10px; border: 1px solid #c3c4c7; border-radius: 6px; font-size: 13px; box-sizing: border-box; background: #fff; }
            .seomu-mb-input:focus { border-color: #2271b1; outline: none; box-shadow: 0 0 0 1px #2271b1; }
            #seomu_manual_desc { min-height: 70px; resize: vertical; line-height: 1.45; }
            .seomu-mb-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding-top: 4px; }
            .seomu-mb-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
            .seomu-mb-btn { display: inline-flex !important; align-items: center; justify-content: center; gap: 5px; height: 32px !important; line-height: 1 !important; padding: 0 12px !important; border-radius: 6px !important; font-size: 12.5px !important; margin: 0 !important; cursor: pointer; }
            #btn-mb-full-seo { background: #2271b1; border-color: #2271b1; color: #fff; font-weight: 600; }
            #btn-mb-full-seo:hover { background: #135e96; border-color: #135e96; }
            .seomu-mb-pills { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
            .seomu-mb-wm { display: inline-flex; align-items: center; gap: 8px; padding: 5px 10px; background: #f6f7f7; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 12px; }
            .seomu-mb-wm label { display: inline-flex; align-items: center; gap: 4px; cursor: pointer; margin: 0; }
            #seomu-ai-result { display: none; padding: 10px 12px; background: #f9fafb; border: 1px solid #dcdcde; margin-top: 10px; border-radius: 6px; font-size: 12.5px; line-height: 1.5; }
            .seomu-notice { margin-top: 8px; font-size: 12px; color: #50575e; background: #f0f6fc; padding: 6px 10px; border-left: 3px solid #2271b1; border-radius: 4px; }
            .seomu-score-box { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; padding-top: 10px; border-top: 1px dashed #e2e8f0; align-items: center; }
            .seomu-chk { font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; color: #64748b; border: 1px solid #e2e8f0; }
            .seomu-chk.is-ok { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
            .seomu-chk.is-warn { background: #fffbeb; color: #b45309; border-color: #fde68a; }
            @media (max-width: 782px) { .seomu-mb-grid { grid-template-columns: 1fr; } }
        </style>

        <?php if ( $flags['show_head'] ) : ?>
            <!-- Live Google SERP Preview -->
            <div class="seomu-serp">
                <div id="seomu-serp-url" class="seomu-serp-url"><?php echo esc_html( $site_url . '/' . ( $slug_val !== '' ? $slug_val . '/' : '' ) ); ?></div>
                <div id="seomu-serp-title" class="seomu-serp-title"><?php echo esc_html( $seo_title !== '' ? $seo_title : ( $post->post_title ?: 'Judul Artikel Anda' ) ); ?></div>
                <div id="seomu-serp-desc" class="seomu-serp-desc"><?php echo esc_html( $desc !== '' ? $desc : 'Ringkasan meta description akan tampil di hasil pencarian Google...' ); ?></div>
            </div>

            <div class="seomu-mb-grid">
                <div>
                    <div class="seomu-mb-head"><label for="seomu_focus_kw">Focus Keyword</label></div>
                    <input type="text" id="seomu_focus_kw" name="seomu_focus_kw" class="seomu-mb-input" value="<?php echo esc_attr( $focus_kw ); ?>" placeholder="Contoh: panduan seo wordpress">
                </div>
                <div>
                    <div class="seomu-mb-head"><label for="seomu_custom_slug">URL Slug</label></div>
                    <input type="text" id="seomu_custom_slug" name="seomu_custom_slug" class="seomu-mb-input" value="<?php echo esc_attr( $slug_val ); ?>" placeholder="otomatis-dari-judul-artikel">
                </div>
            </div>

            <div class="seomu-mb-field">
                <div class="seomu-mb-head">
                    <label for="seomu_seo_title">SEO Title</label>
                    <span id="seomu-title-counter" class="seomu-mb-counter">0 / 60 karakter</span>
                </div>
                <input type="text" id="seomu_seo_title" name="seomu_seo_title" class="seomu-mb-input" value="<?php echo esc_attr( $seo_title ); ?>" placeholder="Target 50–60 karakter | Nama Situs">
            </div>
        <?php endif; ?>

        <?php if ( $flags['show_meta'] ) : ?>
            <div class="seomu-mb-field">
                <div class="seomu-mb-head">
                    <label for="seomu_manual_desc">Meta Description</label>
                    <span id="seomu-desc-counter" class="seomu-mb-counter">0 / 160 karakter</span>
                </div>
                <textarea id="seomu_manual_desc" name="seomu_manual_desc" class="seomu-mb-input" placeholder="Tulis ringkasan artikel (target 140–160 karakter) atau klik Generate SEO..."><?php echo esc_textarea( $desc ); ?></textarea>
            </div>
        <?php endif; ?>

        <?php if ( $flags['show_og'] ) : ?>
            <div class="seomu-mb-field">
                <div class="seomu-mb-head"><label for="seomu_og_image">Custom OG Image (Thumbnail Share Medsos — opsional)</label></div>
                <input type="url" id="seomu_og_image" name="seomu_og_image" class="seomu-mb-input" value="<?php echo esc_attr( $og_image ); ?>" placeholder="Kosong = otomatis pakai Featured Image (disarankan JPG/PNG 1200×630 untuk WhatsApp)">
            </div>
        <?php endif; ?>

        <div class="seomu-mb-bar">
            <div class="seomu-mb-actions">
                <?php if ( $flags['show_gen'] ) : ?>
                    <button type="button" class="button button-primary seomu-mb-btn" id="btn-mb-full-seo"><span>🚀 Generate SEO</span></button>
                <?php endif; ?>
                <?php if ( $flags['show_rw'] ) : ?>
                    <button type="button" class="button seomu-mb-btn" id="btn-mb-rewrite"><span>✨ Rewrite</span></button>
                <?php endif; ?>
                <?php if ( $flags['show_kw_btn'] ) : ?>
                    <button type="button" class="button seomu-mb-btn" id="btn-mb-keywords"><span>🔑 Keywords</span></button>
                <?php endif; ?>
            </div>
            <?php if ( $flags['show_head'] || $flags['show_wm'] ) : ?>
                <div class="seomu-mb-pills">
                    <?php if ( $flags['show_head'] ) : ?>
                        <div class="seomu-mb-wm">
                            <strong>Robots:</strong>
                            <label><input type="checkbox" name="seomu_noindex" value="1" <?php checked( true, $noindex ); ?>> Noindex</label>
                            <label><input type="checkbox" name="seomu_nofollow" value="1" <?php checked( true, $nofollow ); ?>> Nofollow</label>
                        </div>
                    <?php endif; ?>
                    <?php if ( $flags['show_wm'] ) : ?>
                        <div class="seomu-mb-wm">
                            <strong>Watermark:</strong>
                            <label><input type="radio" name="seomu_enable_wm_post" value="yes" <?php checked( 'yes', $wm_state ); ?>> On</label>
                            <label><input type="radio" name="seomu_enable_wm_post" value="no" <?php checked( 'no', $wm_state ); ?>> Off</label>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ( $flags['show_head'] || $flags['show_meta'] ) : ?>
            <div id="seomu-score-box" class="seomu-score-box" aria-label="Checklist SEO On-Page"></div>
        <?php endif; ?>
        <div id="seomu-ai-result"></div>
    </div>

    <script>
    jQuery(document).ready(function($){
        var postId = <?php echo intval( $post->ID ); ?>;
        var siteUrl = '<?php echo esc_js( $site_url ); ?>';
        var securityNonce = $('#seomu_mb_nonce').val();

        function seomuUpdateSerp() {
            if ($('#seomu-serp-title').length) {
                var t = $('#seomu_seo_title').val() || $('#title').val() || 'Judul Artikel Anda';
                var d = $('#seomu_manual_desc').val() || 'Ringkasan meta description akan tampil di hasil pencarian Google...';
                var s = ($('#seomu_custom_slug').val() || '').trim();
                $('#seomu-serp-title').text(t);
                $('#seomu-serp-desc').text(d);
                $('#seomu-serp-url').text(siteUrl + '/' + (s ? s + '/' : ''));
            }
            if ($('#seomu-title-counter').length) {
                var tl = ($('#seomu_seo_title').val() || '').length;
                var $tc = $('#seomu-title-counter').text(tl + ' / 60 karakter').removeClass('is-ok is-warn');
                if (tl >= 50 && tl <= 60) $tc.addClass('is-ok'); else if (tl > 60) $tc.addClass('is-warn');
            }
            if ($('#seomu-desc-counter').length) {
                var dl = ($('#seomu_manual_desc').val() || '').length;
                var $dc = $('#seomu-desc-counter').text(dl + ' / 160 karakter').removeClass('is-ok is-warn');
                if (dl >= 140 && dl <= 160) $dc.addClass('is-ok'); else if (dl > 160) $dc.addClass('is-warn');
            }
        }
        function seomuUpdateChecklist() {
            var $box = $('#seomu-score-box'); if (!$box.length) return;
            var kw = ($('#seomu_focus_kw').val() || '').trim().toLowerCase();
            var t  = ($('#seomu_seo_title').val() || $('#title').val() || '').toLowerCase();
            var s  = ($('#seomu_custom_slug').val() || '').toLowerCase();
            var d  = ($('#seomu_manual_desc').val() || '').toLowerCase();
            var rawContent = (typeof tinymce!=='undefined' && tinymce.get('content')) ? tinymce.get('content').getContent({format:'text'}) : ($('#content').val() || '');
            var words = rawContent.trim() ? rawContent.trim().split(/\s+/).length : 0;
            var items = [
                { label: 'Title 50-60', state: (t.length>=50 && t.length<=60) ? 'is-ok' : (t.length>0 ? 'is-warn' : '') },
                { label: 'Meta 140-160', state: (d.length>=140 && d.length<=160) ? 'is-ok' : (d.length>0 ? 'is-warn' : '') },
                { label: '≥300 kata ('+words+')', state: words>=300 ? 'is-ok' : (words>=100 ? 'is-warn' : '') }
            ];
            if (kw) {
                items.push({ label: 'KW di Title', state: t.indexOf(kw)!==-1 ? 'is-ok' : 'is-warn' });
                items.push({ label: 'KW di Slug', state: s.indexOf(kw.replace(/\s+/g,'-'))!==-1 ? 'is-ok' : 'is-warn' });
                items.push({ label: 'KW di Meta', state: d.indexOf(kw)!==-1 ? 'is-ok' : 'is-warn' });
            }
            $box.empty();
            items.forEach(function(it){ $box.append($('<span>').addClass('seomu-chk ' + it.state).text((it.state==='is-ok'?'✓ ':'• ') + it.label)); });
        }
        $('#seomu_seo_title, #seomu_manual_desc, #seomu_custom_slug, #seomu_focus_kw, #title, #content').on('input', function(){ seomuUpdateSerp(); seomuUpdateChecklist(); });
        seomuUpdateSerp(); seomuUpdateChecklist();

        $('#btn-mb-full-seo').click(function(e){
            e.preventDefault();
            var btn = $(this), resBox = $('#seomu-ai-result');
            var content = (typeof tinymce!=='undefined' && tinymce.get('content')) ? tinymce.get('content').getContent({format:'text'}) : $('#content').val();
            var title = $('#title').val();
            var manualKw = $('#seomu_focus_kw').val() || $('#yoast_wpseo_focuskw').val() || '';

            if (!content || content.length < 50) {
                resBox.show().html('<span style="color:#b45309; font-weight:600;">⚠️ Tulisan masih kosong/pendek (minimal 50 karakter).</span>');
                return;
            }
            btn.prop('disabled', true).text('⏳ Meracik...');
            resBox.show().text(manualKw ? 'Menggunakan Keyword: "' + manualKw + '"' : 'Mencari Keyword Otomatis...');

            $.post(ajaxurl, {
                action: 'seomu_gen_complete_seo',
                post_id: postId, title: title, content: content, keyword: manualKw, nonce: securityNonce
            }, function(r){
                btn.prop('disabled', false).html('<span>🚀 Generate SEO</span>');
                if (r.success) {
                    var d = r.data;
                    $('#seomu_focus_kw').val(d.keyword);
                    $('#seomu_seo_title').val(d.seo_title);
                    $('#seomu_manual_desc').val(d.meta_desc);
                    seomuUpdateSerp();
                    resBox.empty()
                        .append($('<div style="color:#059669;font-weight:700;margin-bottom:4px;">').text('✅ SEO Berhasil Dibuat!'))
                        .append($('<div>').text('KW: ' + d.keyword + ' | Tags: ' + (d.tags || '-')))
                        .append($('<div class="seomu-notice">').text('Data otomatis tersimpan ke SEOMu Pro (dan sinkron ke Yoast jika aktif).'));
                    $('input[name="yoast_wpseo_focuskw"], #yoast_wpseo_focuskw').val(d.keyword);
                    $('input[name="yoast_wpseo_title"], #yoast_wpseo_title').val(d.seo_title);
                    $('textarea[name="yoast_wpseo_metadesc"], #yoast_wpseo_metadesc').val(d.meta_desc);
                    if (typeof wp!=='undefined' && wp.data && wp.data.dispatch) {
                        wp.data.dispatch('core/editor').editPost({meta: {'_yoast_wpseo_title': d.seo_title, '_yoast_wpseo_metadesc': d.meta_desc, '_yoast_wpseo_focuskw': d.keyword}});
                    }
                } else {
                    resBox.empty().append($('<span style="color:#b91c1c;">').text('Error: ' + r.data));
                }
            });
        });

        $('#btn-mb-rewrite').click(function(e){
            e.preventDefault(); $('#seomu-ai-result').show().text('Loading Rewrite...');
            $.post(ajaxurl, { action: 'seomu_ajax_optimize_content', post_id: postId, nonce: securityNonce }, function(r){
                if (r.success) $('#seomu-ai-result').empty().append($('<textarea style="width:100%;height:260px;border-radius:6px;padding:8px;">').val(r.data));
                else $('#seomu-ai-result').empty().append($('<span style="color:#b91c1c;">').text('Error: ' + r.data));
            });
        });

        $('#btn-mb-keywords').click(function(e){
            e.preventDefault(); $('#seomu-ai-result').show().text('Loading Research...');
            $.post(ajaxurl, { action: 'seomu_ajax_get_keywords', post_id: postId, nonce: securityNonce }, function(r){
                if (r.success) $('#seomu-ai-result').empty().append($('<strong>').text('Focus: ' + r.data.focus)).append('<br>').append($('<span>').text('LSI: ' + (r.data.lsi || []).join(', ')));
                else $('#seomu-ai-result').empty().append($('<span style="color:#b91c1c;">').text('Error: ' + r.data));
            });
        });
    });
    </script>
    <?php
}

// SAVE POST HANDLER (Secure, Toggle-Aware & Anti-Recursion)
add_action( 'save_post', 'seomu_save_seo_metabox', 10, 2 );

function seomu_save_seo_metabox( $post_id, $post ) {
    if ( ! isset( $_POST['seomu_mb_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['seomu_mb_nonce'] ), 'seomu_mb_save' ) ) return;
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
    if ( wp_is_post_revision( $post_id ) ) return;
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;

    $flags = seomu_get_metabox_flags();

    if ( $flags['show_head'] && isset( $_POST['seomu_focus_kw'] ) ) {
        $kw = sanitize_text_field( wp_unslash( $_POST['seomu_focus_kw'] ) );
        update_post_meta( $post_id, '_seomu_focus_kw', $kw );
        update_post_meta( $post_id, '_yoast_wpseo_focuskw', $kw );
    }
    if ( $flags['show_head'] && isset( $_POST['seomu_seo_title'] ) ) {
        $title = sanitize_text_field( wp_unslash( $_POST['seomu_seo_title'] ) );
        update_post_meta( $post_id, '_seomu_seo_title', $title );
        update_post_meta( $post_id, '_yoast_wpseo_title', $title );
    }
    if ( $flags['show_meta'] && isset( $_POST['seomu_manual_desc'] ) ) {
        $desc = sanitize_textarea_field( wp_unslash( $_POST['seomu_manual_desc'] ) );
        update_post_meta( $post_id, 'seomu_meta_desc', $desc );
        update_post_meta( $post_id, '_yoast_wpseo_metadesc', $desc );
    }
    if ( $flags['show_og'] && isset( $_POST['seomu_og_image'] ) ) {
        update_post_meta( $post_id, '_seomu_og_image', esc_url_raw( wp_unslash( $_POST['seomu_og_image'] ) ) );
    }
    if ( $flags['show_head'] ) {
        update_post_meta( $post_id, '_seomu_noindex', ! empty( $_POST['seomu_noindex'] ) ? '1' : '' );
        update_post_meta( $post_id, '_seomu_nofollow', ! empty( $_POST['seomu_nofollow'] ) ? '1' : '' );
    }
    if ( $flags['show_wm'] && isset( $_POST['seomu_enable_wm_post'] ) ) {
        $wm = $_POST['seomu_enable_wm_post'] === 'no' ? 'no' : 'yes';
        update_post_meta( $post_id, 'seomu_enable_wm_post', $wm );
    }
    if ( $flags['show_head'] && isset( $_POST['seomu_custom_slug'] ) ) {
        $new_slug = sanitize_title( wp_unslash( $_POST['seomu_custom_slug'] ) );
        if ( $new_slug !== '' && $post && $new_slug !== $post->post_name ) {
            remove_action( 'save_post', 'seomu_save_seo_metabox', 10 );
            wp_update_post( [ 'ID' => $post_id, 'post_name' => $new_slug ] );
            add_action( 'save_post', 'seomu_save_seo_metabox', 10, 2 );
        }
    }
}
