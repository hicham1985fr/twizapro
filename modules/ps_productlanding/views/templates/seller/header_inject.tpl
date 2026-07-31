{*
 * Injected into <head> via displayHeader when on ETS Marketplace product edit page.
 * Passes config to the seller-landing.js script.
 *}
<script>
    window.psProductLandingCfg = {
        apiUrl: '{$lp_api_url|escape:"javascript":"UTF-8"}',
        uploadUrl: '{$lp_upload_url|escape:"javascript":"UTF-8"}',
        tabLabel: '{$lp_tab_label|escape:"javascript":"UTF-8"}',
        languages: {$lp_languages nofilter},
        defaultLang: {$lp_default_lang|intval},
        i18n: {$lp_i18n nofilter}
    };
</script>
<script src="/modules/ps_productlanding/views/js/seller-landing.js?v=3" defer></script>
<style>
.landing-seller-panel { max-width: 100%; }
.landing-repeater-item { margin-bottom: 15px; border: 1px solid #ddd; border-radius: 5px; background: #fff; }
.landing-item-header { padding: 10px 15px; background: #f7f7f7; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #ddd; border-radius: 5px 5px 0 0; }
.landing-item-body { padding: 15px; }
.landing-image-preview { margin: 8px 0; }
.landing-image-preview img { max-width: 100px; max-height: 100px; border-radius: 4px; border: 1px solid #eee; }
.landing-avatar-preview img { border-radius: 50%; max-width: 60px; max-height: 60px; }
.landing-lang-switcher { margin-top: 5px; }
.landing-lang-switcher .btn.active { background-color: #25b9d7; color: #fff; }
.landing-lang-switcher .btn { margin-right: 3px; }
.landing-check-label { cursor: pointer; }
.landing-check-label input[type="checkbox"] { margin-right: 5px; }
.landing-loading { text-align: center; padding: 40px; color: #999; }
</style>
