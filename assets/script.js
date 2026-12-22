jQuery(document).ready(function($) {

    // ==========================================================================
    // BAGIAN 1: EXISTING CODE
    // ==========================================================================

    $('.nav-tab-wrapper a').click(function(e) {
        e.preventDefault();
        $('.nav-tab-wrapper a').removeClass('nav-tab-active');
        $('.seomu-tab-pane').removeClass('active');
        $(this).addClass('nav-tab-active');
        var target = $(this).attr('href');
        $(target).addClass('active');
    });

    $('#seomu-save-top').click(function(e) { e.preventDefault(); $('#seomu-main-form').submit(); });

    $('#ai_provider').change(function() {
        if($(this).val() === 'gemini') { $('#row-gemini').show(); $('#row-groq').hide(); } 
        else { $('#row-gemini').hide(); $('#row-groq').show(); }
    }).trigger('change');

    $('#btn-scan').click(function(e){ 
        e.preventDefault(); var box = $('#scan-result'); box.html('⏳ Checking...'); 
        $.post(seomu_vars.ajax_url, { action: 'seomu_test_connection' }, function(r){ 
            if(r.success) box.html('<span style="color:green;">✅ '+r.data+'</span>'); else box.html('<span style="color:red;">❌ '+r.data+'</span>'); 
        }); 
    });

    $('#btn-purge-cf').click(function(e){
        e.preventDefault(); if(!confirm('Hapus seluruh cache Cloudflare?')) return;
        $('#cf-msg').text('Memproses...');
        $.post(seomu_vars.ajax_url, { action: 'seomu_cf_manual_purge' }, function(r){
            if(r.success) $('#cf-msg').text('✅ Sukses!').css('color', 'green'); else $('#cf-msg').text('❌ Gagal').css('color', 'red');
        });
    });

    var isRunning = false;
    function runBulkProcess(actionName, logId, btnId) {
        $.ajax({
            url: seomu_vars.ajax_url, type: 'POST', data: { action: actionName, nonce: seomu_vars.nonce },
            success: function(res) {
                if (res.success) {
                    if (res.data.status === 'done') {
                        $(logId).prepend('<div style="color:green; font-weight:bold;">🎉 SEMUA SELESAI!</div>');
                        $(btnId).prop('disabled', false).text('Selesai');
                        isRunning = false;
                    } else {
                        var color = res.data.note.includes('AI') ? '#00ff00' : '#aaa';
                        $(logId).prepend('<div>'+ res.data.title + ' <span style="color:'+color+'">['+res.data.note+']</span></div>');
                        runBulkProcess(actionName, logId, btnId);
                    }
                } else {
                    $(logId).prepend('<div style="color:red;">Error: '+res.data+'</div>');
                    setTimeout(function(){ runBulkProcess(actionName, logId, btnId); }, 3000);
                }
            },
            error: function() {
                $(logId).prepend('<div style="color:red;">Timeout. Retrying...</div>');
                setTimeout(function(){ runBulkProcess(actionName, logId, btnId); }, 3000);
            }
        });
    }
    $('#btn-bulk-text').click(function(e) { if(isRunning) return; isRunning=true; $(this).prop('disabled', true).text('Sedang Jalan...'); runBulkProcess('seomu_ajax_bulk_meta', '#bulk-log', '#btn-bulk-text'); });
    $('#btn-bulk-img').click(function(e) { if(isRunning) return; isRunning=true; $(this).prop('disabled', true).text('Sedang Jalan...'); runBulkProcess('seomu_ajax_bulk_image', '#bulk-log', '#btn-bulk-img'); });

});