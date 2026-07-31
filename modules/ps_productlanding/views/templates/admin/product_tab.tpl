
{**
 * Admin template — Landing Page tab inside BO product edit.
 * All strings translatable via {l s='...' mod='ps_productlanding'}.
 *}

<input type="hidden" name="landing_submitted" value="1" />

<div class="landing-admin-panel" id="landing-admin-panel">
    <h2>{l s='Landing Page Settings' mod='ps_productlanding'}</h2>

    {* ---- CHECKBOXES ---- *}
    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_enable" value="0" />
                <input type="checkbox" name="landing_enable" value="1"
                    {if $landing->enable_landing}checked="checked"{/if} />
                <strong>{l s='Enable Landing Page' mod='ps_productlanding'}</strong>
                <p class="help-block">{l s='Activates the landing page layout for this product.' mod='ps_productlanding'}</p>
            </label>
        </div>
    </div>

    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_hide_tabs" value="0" />
                <input type="checkbox" name="landing_hide_tabs" value="1"
                    {if $landing->hide_tabs}checked="checked"{/if} />
                <strong>{l s='Hide Description & Product Details tabs' mod='ps_productlanding'}</strong>
                <p class="help-block">{l s='Removes the default product tabs (Description, Product Details).' mod='ps_productlanding'}</p>
            </label>
        </div>
    </div>

    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_hide_related" value="0" />
                <input type="checkbox" name="landing_hide_related" value="1"
                    {if $landing->hide_related}checked="checked"{/if} />
                <strong>{l s='Hide Related Products section' mod='ps_productlanding'}</strong>
                <p class="help-block">{l s='Removes the product accessories / related products block.' mod='ps_productlanding'}</p>
            </label>
        </div>
    </div>

    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_hide_category_products" value="0" />
                <input type="checkbox" name="landing_hide_category_products" value="1"
                    {if $landing->hide_category_products}checked="checked"{/if} />
                <strong>{l s='Hide Products from the same category section' mod='ps_productlanding'}</strong>
                <p class="help-block">{l s='Removes the Products in the same category block.' mod='ps_productlanding'}</p>
            </label>
        </div>
    </div>

    <hr />

    {* ---- FEATURES EDITOR ---- *}
    <h3>{l s='Features' mod='ps_productlanding'} <small>({l s='max 4' mod='ps_productlanding'})</small></h3>

    <div id="landing-features-container">
        {if $features && count($features) > 0}
            {foreach from=$features item=feat key=fi}
                <div class="landing-repeater-item card" data-type="feature" data-index="{$fi}">
                    <div class="card-header">
                        <strong>{l s='Feature' mod='ps_productlanding'} #{$fi + 1}</strong>
                        <button type="button" class="btn btn-sm btn-danger pull-right landing-remove-item">{l s='Remove' mod='ps_productlanding'}</button>
                    </div>
                    <div class="card-body" style="padding:15px;">
                        <div class="form-group">
                            <label>{l s='Image' mod='ps_productlanding'}</label>
                            <input type="hidden" name="landing_feature_image_{$fi}" value="{$feat.image|escape:'htmlall':'UTF-8'}" class="landing-image-value" />
                            <div class="landing-image-preview">
                                {if $feat.image}<img src="{$upload_url}{$feat.image|escape:'htmlall':'UTF-8'}" style="max-width:100px;max-height:100px;" />{/if}
                            </div>
                            <input type="file" class="landing-image-upload" data-product="{$id_product}" data-type="feature" data-index="{$fi}" accept="image/jpeg,image/png,image/gif,image/webp" />
                            {if $feat.image}
                                <button type="button" class="btn btn-xs btn-warning landing-image-delete" data-product="{$id_product}" data-type="feature" data-index="{$fi}">{l s='Delete Image' mod='ps_productlanding'}</button>
                            {/if}
                        </div>
                        <div class="form-group">
                            <label>{l s='Title' mod='ps_productlanding'}</label>
                            {foreach from=$languages item=lang}
                                <div class="input-group" {if $lang.id_lang != $default_lang}style="display:none;"{/if} data-lang="{$lang.id_lang}">
                                    <span class="input-group-addon">{$lang.iso_code}</span>
                                    <input type="text" class="form-control" name="landing_feature_title_{$fi}_{$lang.id_lang}" value="{if isset($feat.title[$lang.id_lang])}{$feat.title[$lang.id_lang]|escape:'htmlall':'UTF-8'}{/if}" />
                                </div>
                            {/foreach}
                            {if count($languages) > 1}
                                <div class="landing-lang-switcher">
                                    {foreach from=$languages item=lang}
                                        <button type="button" class="btn btn-xs btn-default landing-lang-btn{if $lang.id_lang == $default_lang} active{/if}" data-lang="{$lang.id_lang}">{$lang.iso_code}</button>
                                    {/foreach}
                                </div>
                            {/if}
                        </div>
                        <div class="form-group">
                            <label>{l s='Short Description' mod='ps_productlanding'}</label>
                            {foreach from=$languages item=lang}
                                <div class="input-group" {if $lang.id_lang != $default_lang}style="display:none;"{/if} data-lang="{$lang.id_lang}">
                                    <span class="input-group-addon">{$lang.iso_code}</span>
                                    <textarea class="form-control" rows="2" name="landing_feature_desc_{$fi}_{$lang.id_lang}">{if isset($feat.description[$lang.id_lang])}{$feat.description[$lang.id_lang]|escape:'htmlall':'UTF-8'}{/if}</textarea>
                                </div>
                            {/foreach}
                            {if count($languages) > 1}
                                <div class="landing-lang-switcher">
                                    {foreach from=$languages item=lang}
                                        <button type="button" class="btn btn-xs btn-default landing-lang-btn{if $lang.id_lang == $default_lang} active{/if}" data-lang="{$lang.id_lang}">{$lang.iso_code}</button>
                                    {/foreach}
                                </div>
                            {/if}
                        </div>
                    </div>
                </div>
            {/foreach}
        {/if}
    </div>

    <input type="hidden" id="landing_feature_count" name="landing_feature_count" value="{if $features}{count($features)}{else}0{/if}" />
    <button type="button" class="btn btn-sm btn-primary" id="landing-add-feature" {if $features && count($features) >= 4}disabled="disabled"{/if}>+ {l s='Add Feature' mod='ps_productlanding'}</button>

    <hr />

    {* ---- REVIEWS EDITOR ---- *}
    <h3>{l s='Reviews' mod='ps_productlanding'} <small>({l s='marketing only, not connected to native reviews' mod='ps_productlanding'})</small></h3>

    <div id="landing-reviews-container">
        {if $reviews && count($reviews) > 0}
            {foreach from=$reviews item=rev key=ri}
                <div class="landing-repeater-item card" data-type="review" data-index="{$ri}">
                    <div class="card-header">
                        <strong>{l s='Review' mod='ps_productlanding'} #{$ri + 1}</strong>
                        <button type="button" class="btn btn-sm btn-danger pull-right landing-remove-item">{l s='Remove' mod='ps_productlanding'}</button>
                    </div>
                    <div class="card-body" style="padding:15px;">
                        <div class="form-group">
                            <label>{l s='Avatar Image' mod='ps_productlanding'}</label>
                            <input type="hidden" name="landing_review_avatar_{$ri}" value="{$rev.avatar|escape:'htmlall':'UTF-8'}" class="landing-image-value" />
                            <div class="landing-image-preview">
                                {if $rev.avatar}<img src="{$upload_url}{$rev.avatar|escape:'htmlall':'UTF-8'}" style="max-width:60px;max-height:60px;border-radius:50%;" />{/if}
                            </div>
                            <input type="file" class="landing-image-upload" data-product="{$id_product}" data-type="review" data-index="{$ri}" accept="image/jpeg,image/png,image/gif,image/webp" />
                            {if $rev.avatar}
                                <button type="button" class="btn btn-xs btn-warning landing-image-delete" data-product="{$id_product}" data-type="review" data-index="{$ri}">{l s='Delete Image' mod='ps_productlanding'}</button>
                            {/if}
                        </div>
                        <div class="form-group">
                            <label>{l s='Customer Name' mod='ps_productlanding'}</label>
                            <input type="text" class="form-control" name="landing_review_name_{$ri}" value="{$rev.name|escape:'htmlall':'UTF-8'}" />
                        </div>
                        <div class="form-group">
                            <label>{l s='City' mod='ps_productlanding'}</label>
                            <input type="text" class="form-control" name="landing_review_city_{$ri}" value="{$rev.city|escape:'htmlall':'UTF-8'}" />
                        </div>
                        <div class="form-group">
                            <label>{l s='Star Rating (1-5)' mod='ps_productlanding'}</label>
                            <select class="form-control" name="landing_review_rating_{$ri}" style="width:100px;">
                                {for $s=1 to 5}
                                    <option value="{$s}" {if $rev.rating == $s}selected="selected"{/if}>{$s} ★</option>
                                {/for}
                            </select>
                        </div>
                        <div class="form-group">
                            <label>{l s='Review Text' mod='ps_productlanding'}</label>
                            <textarea class="form-control" rows="3" name="landing_review_text_{$ri}">{$rev.text|escape:'htmlall':'UTF-8'}</textarea>
                        </div>
                    </div>
                </div>
            {/foreach}
        {/if}
    </div>

    <input type="hidden" id="landing_review_count" name="landing_review_count" value="{if $reviews}{count($reviews)}{else}0{/if}" />
    <button type="button" class="btn btn-sm btn-primary" id="landing-add-review">+ {l s='Add Review' mod='ps_productlanding'}</button>
</div>

{* ---- JS: Repeater + AJAX + i18n ---- *}
<script type="text/javascript">
(function() {
    'use strict';

    var ajaxUrl    = '{$ajax_url|escape:"javascript":"UTF-8"}';
    var uploadUrl  = '{$upload_url|escape:"javascript":"UTF-8"}';
    var idProduct  = {$id_product|intval};
    var languages  = {$languages|json_encode};
    var defaultLang = {$default_lang|intval};

    var i18n = {
        feature:          '{l s="Feature" mod="ps_productlanding" js=1}',
        review:           '{l s="Review" mod="ps_productlanding" js=1}',
        remove:           '{l s="Remove" mod="ps_productlanding" js=1}',
        image:            '{l s="Image" mod="ps_productlanding" js=1}',
        deleteImage:      '{l s="Delete Image" mod="ps_productlanding" js=1}',
        title:            '{l s="Title" mod="ps_productlanding" js=1}',
        shortDescription: '{l s="Short Description" mod="ps_productlanding" js=1}',
        avatarImage:      '{l s="Avatar Image" mod="ps_productlanding" js=1}',
        customerName:     '{l s="Customer Name" mod="ps_productlanding" js=1}',
        city:             '{l s="City" mod="ps_productlanding" js=1}',
        starRating:       '{l s="Star Rating (1-5)" mod="ps_productlanding" js=1}',
        reviewText:       '{l s="Review Text" mod="ps_productlanding" js=1}'
    };

    function buildFeatureItem(index) {
        var html = '<div class="landing-repeater-item card" data-type="feature" data-index="' + index + '">';
        html += '<div class="card-header"><strong>' + i18n.feature + ' #' + (index + 1) + '</strong>';
        html += '<button type="button" class="btn btn-sm btn-danger pull-right landing-remove-item">' + i18n.remove + '</button>';
        html += '</div><div class="card-body" style="padding:15px;">';
        html += '<div class="form-group"><label>' + i18n.image + '</label>';
        html += '<input type="hidden" name="landing_feature_image_' + index + '" value="" class="landing-image-value" />';
        html += '<div class="landing-image-preview"></div>';
        html += '<input type="file" class="landing-image-upload" data-product="' + idProduct + '" data-type="feature" data-index="' + index + '" accept="image/jpeg,image/png,image/gif,image/webp" /></div>';
        html += '<div class="form-group"><label>' + i18n.title + '</label>';
        for (var i = 0; i < languages.length; i++) {
            var lang = languages[i];
            var display = (lang.id_lang == defaultLang) ? '' : 'display:none;';
            html += '<div class="input-group" data-lang="' + lang.id_lang + '" style="' + display + '"><span class="input-group-addon">' + lang.iso_code + '</span>';
            html += '<input type="text" class="form-control" name="landing_feature_title_' + index + '_' + lang.id_lang + '" value="" /></div>';
        }
        if (languages.length > 1) { html += '<div class="landing-lang-switcher">'; for (var j = 0; j < languages.length; j++) { var l = languages[j]; var cls = (l.id_lang == defaultLang) ? ' active' : ''; html += '<button type="button" class="btn btn-xs btn-default landing-lang-btn' + cls + '" data-lang="' + l.id_lang + '">' + l.iso_code + '</button>'; } html += '</div>'; }
        html += '</div>';
        html += '<div class="form-group"><label>' + i18n.shortDescription + '</label>';
        for (var k = 0; k < languages.length; k++) {
            var la = languages[k]; var disp = (la.id_lang == defaultLang) ? '' : 'display:none;';
            html += '<div class="input-group" data-lang="' + la.id_lang + '" style="' + disp + '"><span class="input-group-addon">' + la.iso_code + '</span>';
            html += '<textarea class="form-control" rows="2" name="landing_feature_desc_' + index + '_' + la.id_lang + '"></textarea></div>';
        }
        if (languages.length > 1) { html += '<div class="landing-lang-switcher">'; for (var m = 0; m < languages.length; m++) { var lb = languages[m]; var cl = (lb.id_lang == defaultLang) ? ' active' : ''; html += '<button type="button" class="btn btn-xs btn-default landing-lang-btn' + cl + '" data-lang="' + lb.id_lang + '">' + lb.iso_code + '</button>'; } html += '</div>'; }
        html += '</div></div></div>';
        return html;
    }

    function buildReviewItem(index) {
        var html = '<div class="landing-repeater-item card" data-type="review" data-index="' + index + '">';
        html += '<div class="card-header"><strong>' + i18n.review + ' #' + (index + 1) + '</strong>';
        html += '<button type="button" class="btn btn-sm btn-danger pull-right landing-remove-item">' + i18n.remove + '</button>';
        html += '</div><div class="card-body" style="padding:15px;">';
        html += '<div class="form-group"><label>' + i18n.avatarImage + '</label>';
        html += '<input type="hidden" name="landing_review_avatar_' + index + '" value="" class="landing-image-value" />';
        html += '<div class="landing-image-preview"></div>';
        html += '<input type="file" class="landing-image-upload" data-product="' + idProduct + '" data-type="review" data-index="' + index + '" accept="image/jpeg,image/png,image/gif,image/webp" /></div>';
        html += '<div class="form-group"><label>' + i18n.customerName + '</label><input type="text" class="form-control" name="landing_review_name_' + index + '" value="" /></div>';
        html += '<div class="form-group"><label>' + i18n.city + '</label><input type="text" class="form-control" name="landing_review_city_' + index + '" value="" /></div>';
        html += '<div class="form-group"><label>' + i18n.starRating + '</label><select class="form-control" name="landing_review_rating_' + index + '" style="width:100px;">';
        for (var s = 1; s <= 5; s++) { var sel = (s === 5) ? ' selected="selected"' : ''; html += '<option value="' + s + '"' + sel + '>' + s + ' ★</option>'; }
        html += '</select></div>';
        html += '<div class="form-group"><label>' + i18n.reviewText + '</label><textarea class="form-control" rows="3" name="landing_review_text_' + index + '"></textarea></div>';
        html += '</div></div>';
        return html;
    }

    function reindexItems(container, type) {
        var items = container.querySelectorAll('.landing-repeater-item');
        var count = items.length;
        items.forEach(function(item, newIndex) {
            var oldIndex = parseInt(item.getAttribute('data-index'), 10);
            item.setAttribute('data-index', newIndex);
            var header = item.querySelector('.card-header strong');
            if (header) { header.textContent = ((type === 'feature') ? i18n.feature : i18n.review) + ' #' + (newIndex + 1); }
            item.querySelectorAll('input, textarea, select').forEach(function(field) {
                if (field.name) { field.name = field.name.replace(new RegExp('_' + oldIndex + '(_|$)'), '_' + newIndex + '$1'); }
            });
            item.querySelectorAll('.landing-image-upload, .landing-image-delete').forEach(function(el) { el.setAttribute('data-index', newIndex); });
        });
        var counterField = document.getElementById('landing_' + type + '_count');
        if (counterField) { counterField.value = count; }
        return count;
    }

    document.getElementById('landing-add-feature').addEventListener('click', function() {
        var container = document.getElementById('landing-features-container');
        var count = container.querySelectorAll('.landing-repeater-item').length;
        if (count >= 4) return;
        container.insertAdjacentHTML('beforeend', buildFeatureItem(count));
        document.getElementById('landing_feature_count').value = count + 1;
        if (count + 1 >= 4) this.setAttribute('disabled', 'disabled');
    });

    document.getElementById('landing-add-review').addEventListener('click', function() {
        var container = document.getElementById('landing-reviews-container');
        var count = container.querySelectorAll('.landing-repeater-item').length;
        container.insertAdjacentHTML('beforeend', buildReviewItem(count));
        document.getElementById('landing_review_count').value = count + 1;
    });

    document.getElementById('landing-admin-panel').addEventListener('click', function(e) {
        if (!e.target.classList.contains('landing-remove-item')) return;
        var item = e.target.closest('.landing-repeater-item');
        if (!item) return;
        var type = item.getAttribute('data-type');
        var container = item.parentNode;
        item.parentNode.removeChild(item);
        var newCount = reindexItems(container, type);
        if (type === 'feature') { var btn = document.getElementById('landing-add-feature'); if (btn && newCount < 4) btn.removeAttribute('disabled'); }
    });

    document.getElementById('landing-admin-panel').addEventListener('click', function(e) {
        if (!e.target.classList.contains('landing-lang-btn')) return;
        var langId = e.target.getAttribute('data-lang');
        var formGroup = e.target.closest('.form-group');
        if (!formGroup) return;
        formGroup.querySelectorAll('.input-group[data-lang]').forEach(function(g) { g.style.display = (g.getAttribute('data-lang') === langId) ? '' : 'none'; });
        formGroup.querySelectorAll('.landing-lang-btn').forEach(function(b) { b.classList.toggle('active', b.getAttribute('data-lang') === langId); });
    });

    document.getElementById('landing-admin-panel').addEventListener('change', function(e) {
        if (!e.target.classList.contains('landing-image-upload')) return;
        var input = e.target, file = input.files[0];
        if (!file) return;
        var fd = new FormData();
        fd.append('ajax', '1'); fd.append('action', 'uploadImage');
        fd.append('id_product', input.getAttribute('data-product'));
        fd.append('image_type', input.getAttribute('data-type'));
        fd.append('image_index', input.getAttribute('data-index'));
        fd.append('image_file', file);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', ajaxUrl, true);
        xhr.onload = function() {
            if (xhr.status === 200) {
                try {
                    var resp = JSON.parse(xhr.responseText);
                    if (resp.success && resp.filename) {
                        var item = input.closest('.landing-repeater-item') || input.closest('.form-group');
                        var hidden = item.querySelector('.landing-image-value') || input.parentNode.querySelector('.landing-image-value');
                        if (hidden) hidden.value = resp.filename;
                        var preview = item.querySelector('.landing-image-preview') || input.parentNode.querySelector('.landing-image-preview');
                        if (preview) preview.innerHTML = '<img src="' + uploadUrl + resp.filename + '" style="max-width:100px;max-height:100px;" />';
                    }
                } catch (ex) {}
            }
        };
        xhr.send(fd);
    });

    document.getElementById('landing-admin-panel').addEventListener('click', function(e) {
        if (!e.target.classList.contains('landing-image-delete')) return;
        var btn = e.target;
        var fd = new FormData();
        fd.append('ajax', '1'); fd.append('action', 'deleteImage');
        fd.append('id_product', btn.getAttribute('data-product'));
        fd.append('image_type', btn.getAttribute('data-type'));
        fd.append('image_index', btn.getAttribute('data-index'));
        var xhr = new XMLHttpRequest();
        xhr.open('POST', ajaxUrl, true);
        xhr.onload = function() {
            if (xhr.status === 200) {
                var item = btn.closest('.landing-repeater-item') || btn.closest('.form-group');
                var hidden = item.querySelector('.landing-image-value') || btn.parentNode.querySelector('.landing-image-value');
                if (hidden) hidden.value = '';
                var preview = item.querySelector('.landing-image-preview') || btn.parentNode.querySelector('.landing-image-preview');
                if (preview) preview.innerHTML = '';
                btn.parentNode.removeChild(btn);
            }
        };
        xhr.send(fd);
    });
})();
</script>

<style>
.landing-admin-panel { max-width: 900px; }
.landing-repeater-item { margin-bottom: 15px; border: 1px solid #ddd; }
.landing-repeater-item .card-header { padding: 10px 15px; background: #f7f7f7; display: flex; justify-content: space-between; align-items: center; }
.landing-image-preview { margin: 8px 0; }
.landing-lang-switcher { margin-top: 5px; }
.landing-lang-switcher .btn.active { background-color: #5bc0de; color: #fff; }
</style>
