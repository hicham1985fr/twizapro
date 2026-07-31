{*
 * Configuration page for landingpagecod module — AI settings.
 *}

<style>
.lpcod-cfg-card {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 6px;
    margin-bottom: 16px;
    padding: 18px 22px;
}
.lpcod-cfg-card h3 {
    margin: 0 0 14px;
    font-size: 16px;
    font-weight: 700;
    color: #232323;
    border-bottom: 2px solid #e67e22;
    padding-bottom: 6px;
    display: inline-block;
}
.lpcod-provider-row {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px;
    background: #fafafa;
    border: 1px solid #e8e8e8;
    border-radius: 6px;
    margin-bottom: 10px;
    flex-wrap: wrap;
}
.lpcod-provider-name {
    font-weight: 700;
    font-size: 14px;
    color: #232323;
    min-width: 130px;
}
.lpcod-provider-status {
    font-size: 12px;
    padding: 2px 8px;
    border-radius: 10px;
    font-weight: 600;
}
.lpcod-status-ok { background: #d4f8d4; color: #197d19; }
.lpcod-status-no { background: #fff0f0; color: #b53030; }
.lpcod-input { padding: 6px 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 13px; min-width: 220px; }
.lpcod-select { padding: 6px 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 13px; min-width: 180px; }
.lpcod-btn {
    padding: 7px 14px;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    transition: background .2s;
}
.lpcod-btn-primary { background: #e67e22; color: #fff; }
.lpcod-btn-primary:hover { background: #cf6d17; }
.lpcod-btn-test { background: #2fb5d2; color: #fff; }
.lpcod-btn-test:hover { background: #2599b3; }
.lpcod-btn-del { background: #e74c3c; color: #fff; }
.lpcod-btn-del:hover { background: #c0392b; }
.lpcod-test-result {
    width: 100%;
    margin-top: 8px;
    padding: 8px 12px;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 600;
    display: none;
}
.lpcod-test-ok { background: #d4f8d4; color: #197d19; display: block; }
.lpcod-test-err { background: #fff0f0; color: #b53030; display: block; }
.lpcod-help-link {
    font-size: 12px;
    color: #2fb5d2;
    text-decoration: none;
}
.lpcod-help-link:hover { text-decoration: underline; }
</style>

<div class="lpcod-cfg-card">
    <h3>{l s='Paramètres généraux IA' mod='landingpagecod'}</h3>
    <form method="POST" action="{$lpcod_form_action|escape:'htmlall':'UTF-8'}">
        <div class="form-group">
            <label>
                <input type="checkbox" name="ai_enabled" value="1" {if $ai_enabled}checked{/if}>
                {l s="Activer la génération par IA" mod='landingpagecod'}
            </label>
        </div>
        <div class="form-group">
            <label>{l s='Langues à générer' mod='landingpagecod'}</label>
            <input type="text" class="lpcod-input" name="ai_langs" value="{$ai_langs|escape:'htmlall':'UTF-8'}" placeholder="fr,ar,en">
            <small class="form-text text-muted">{l s='Codes ISO séparés par virgule. Ex: fr,ar' mod='landingpagecod'}</small>
        </div>
        <div class="form-group">
            <label>{l s='Région cible' mod='landingpagecod'}</label>
            <input type="text" class="lpcod-input" name="ai_region" value="{$ai_region|escape:'htmlall':'UTF-8'}" placeholder="maroc">
        </div>
        <div class="form-group">
            <label>{l s='Provider par défaut' mod='landingpagecod'}</label>
            <select class="lpcod-select" name="ai_default_provider">
                {foreach from=$ai_providers item=p}
                    <option value="{$p.key|escape:'htmlall':'UTF-8'}" {if $ai_default == $p.key}selected{/if}>{$p.display_name|escape:'htmlall':'UTF-8'}</option>
                {/foreach}
            </select>
        </div>
        <button type="submit" name="submitLandingAIGeneral" class="lpcod-btn lpcod-btn-primary">
            💾 {l s='Enregistrer' mod='landingpagecod'}
        </button>
    </form>
</div>

<div class="lpcod-cfg-card">
    <h3>{l s='Providers IA' mod='landingpagecod'}</h3>
    <p style="font-size: 13px; color: #666; margin-bottom: 14px;">
        {l s="Configurez vos clés API pour chaque provider IA. Les clés sont chiffrées en base de données." mod='landingpagecod'}
    </p>

    {foreach from=$ai_providers item=p}
        <div class="lpcod-provider-row" data-provider="{$p.key|escape:'htmlall':'UTF-8'}">
            <div class="lpcod-provider-name">{$p.display_name|escape:'htmlall':'UTF-8'}</div>
            <span class="lpcod-provider-status {if $p.has_key}lpcod-status-ok{else}lpcod-status-no{/if}">
                {if $p.has_key}✓ {l s='Configuré' mod='landingpagecod'}{else}✗ {l s='Non configuré' mod='landingpagecod'}{/if}
            </span>

            <input type="password" class="lpcod-input lpcod-api-key"
                placeholder="{if $p.has_key}{$p.masked_key|escape:'htmlall':'UTF-8'}{else}API Key{/if}"
                autocomplete="new-password">

            <select class="lpcod-select lpcod-model">
                {foreach from=$p.models item=m}
                    <option value="{$m|escape:'htmlall':'UTF-8'}" {if $p.model == $m}selected{/if}>{$m|escape:'htmlall':'UTF-8'}</option>
                {/foreach}
            </select>

            <button type="button" class="lpcod-btn lpcod-btn-test lpcod-test-btn">
                🔌 {l s='Tester' mod='landingpagecod'}
            </button>
            <button type="button" class="lpcod-btn lpcod-btn-primary lpcod-save-btn">
                💾 {l s='Enregistrer' mod='landingpagecod'}
            </button>
            {if $p.has_key}
                <button type="button" class="lpcod-btn lpcod-btn-del lpcod-del-btn">
                    🗑️ {l s='Supprimer' mod='landingpagecod'}
                </button>
            {/if}

            <div class="lpcod-test-result"></div>
        </div>
    {/foreach}
</div>

<div class="lpcod-cfg-card">
    <h3>{l s='Aide' mod='landingpagecod'}</h3>
    <ul style="font-size: 13px; line-height: 1.8;">
        <li><strong>Gemini (Google)</strong> — {l s='Gratuit jusqu’à 1500 requêtes/jour.' mod='landingpagecod'}
            <a href="https://aistudio.google.com/apikey" target="_blank" class="lpcod-help-link">{l s='Obtenir une clé →' mod='landingpagecod'}</a></li>
    </ul>
</div>

<script>
var LPCOD_CFG_URL = {$ai_ajax_url|json_encode nofilter};
{literal}
(function() {
    var AJAX_URL = LPCOD_CFG_URL;

    function ajax(action, data, cb) {
        var fd = new FormData();
        fd.append('action', action);
        for (var k in data) {
            if (data.hasOwnProperty(k)) fd.append(k, data[k]);
        }
        fetch(AJAX_URL + '&ajax=1', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        }).then(function(r) { return r.json(); })
          .then(cb)
          .catch(function(e) { cb({success: false, message: e.message}); });
    }

    function getRowData(row) {
        return {
            provider_key: row.dataset.provider,
            api_key: row.querySelector('.lpcod-api-key').value || '___KEEP___',
            model: row.querySelector('.lpcod-model').value
        };
    }

    function showResult(row, ok, msg) {
        var box = row.querySelector('.lpcod-test-result');
        box.className = 'lpcod-test-result ' + (ok ? 'lpcod-test-ok' : 'lpcod-test-err');
        box.textContent = (ok ? '✓ ' : '✗ ') + msg;
    }

    document.querySelectorAll('.lpcod-test-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var row = btn.closest('.lpcod-provider-row');
            var data = getRowData(row);
            if (!data.api_key || data.api_key === '___KEEP___') {
                showResult(row, false, 'Veuillez saisir une API key');
                return;
            }
            btn.disabled = true; btn.textContent = '⏳ Test...';
            ajax('testConnection', data, function(r) {
                btn.disabled = false; btn.textContent = '🔌 Tester';
                showResult(row, r.success, r.message);
            });
        });
    });

    document.querySelectorAll('.lpcod-save-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var row = btn.closest('.lpcod-provider-row');
            var data = getRowData(row);
            data.is_active = 1;
            btn.disabled = true; btn.textContent = '⏳ ...';
            ajax('saveProvider', data, function(r) {
                btn.disabled = false; btn.textContent = '💾 Enregistrer';
                showResult(row, r.success, r.message);
                if (r.success) setTimeout(function() { location.reload(); }, 800);
            });
        });
    });

    document.querySelectorAll('.lpcod-del-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!confirm('Supprimer ce provider ?')) return;
            var row = btn.closest('.lpcod-provider-row');
            ajax('deleteProvider', { provider_key: row.dataset.provider }, function(r) {
                showResult(row, r.success, r.message);
                if (r.success) setTimeout(function() { location.reload(); }, 600);
            });
        });
    });
})();
{/literal}
</script>
