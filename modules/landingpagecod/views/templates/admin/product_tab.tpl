
{**
 * Admin template — Landing Page tab inside BO product edit.
 * All strings translatable via {l s='...' mod='landingpagecod'}.
 *}

<input type="hidden" name="landing_submitted" value="1" />

<div class="landing-admin-panel" id="landing-admin-panel">
    <h2>{l s='Landing Page Settings' mod='landingpagecod'}</h2>

    {* ---- CHECKBOXES ---- *}
    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_enable" value="0" />
                <input type="checkbox" name="landing_enable" value="1"
                    {if $landing->enable_landing}checked="checked"{/if} />
                <strong>{l s='Enable Landing Page' mod='landingpagecod'}</strong>
                <p class="help-block">{l s='Activates the landing page layout for this product.' mod='landingpagecod'}</p>
            </label>
        </div>
    </div>

    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_hide_tabs" value="0" />
                <input type="checkbox" name="landing_hide_tabs" value="1"
                    {if $landing->hide_tabs}checked="checked"{/if} />
                <strong>{l s='Hide Description & Product Details tabs' mod='landingpagecod'}</strong>
                <p class="help-block">{l s='Removes the default product tabs (Description, Product Details).' mod='landingpagecod'}</p>
            </label>
        </div>
    </div>

    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_hide_related" value="0" />
                <input type="checkbox" name="landing_hide_related" value="1"
                    {if $landing->hide_related}checked="checked"{/if} />
                <strong>{l s='Hide Related Products section' mod='landingpagecod'}</strong>
                <p class="help-block">{l s='Removes the product accessories / related products block.' mod='landingpagecod'}</p>
            </label>
        </div>
    </div>

    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_hide_category_products" value="0" />
                <input type="checkbox" name="landing_hide_category_products" value="1"
                    {if $landing->hide_category_products}checked="checked"{/if} />
                <strong>{l s='Hide Products from the same category section' mod='landingpagecod'}</strong>
                <p class="help-block">{l s='Removes the Products in the same category block.' mod='landingpagecod'}</p>
            </label>
        </div>
    </div>

    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_hide_chrome" value="0" />
                <input type="checkbox" name="landing_hide_chrome" value="1"
                    {if $landing->hide_chrome}checked="checked"{/if} />
                <strong>{l s='Hide Page Chrome (header, menus, breadcrumb, footer)' mod='landingpagecod'}</strong>
                <p class="help-block">{l s='Removes the header, navigation menus, breadcrumb, and footer — transforms this product page into a full landing page. Uses DOM removal (no theme modification required).' mod='landingpagecod'}</p>
            </label>
        </div>
    </div>

    <hr />

    {* ---- QUANTITY PACKS (UPSELL) ---- *}
    <h3>{l s='Quantity Packs (Upselling)' mod='landingpagecod'}</h3>

    <div class="form-group">
        <div class="checkbox">
            <label>
                <input type="hidden" name="landing_qty_packs_enabled" value="0" />
                <input type="checkbox" id="landing_qty_packs_enabled" name="landing_qty_packs_enabled" value="1"
                    {if $qty_packs_enabled}checked="checked"{/if} />
                <strong>{l s='Enable Quantity Pack Selection' mod='landingpagecod'}</strong>
                <p class="help-block">{l s='Replace the quantity input with selectable pack options (e.g. 1 piece, 2 pieces -10%, 3 pieces -15%). Configure each pack below.' mod='landingpagecod'}</p>
            </label>
        </div>
    </div>

    <div id="landing-packs-wrapper" {if !$qty_packs_enabled}style="display:none;"{/if}>
        <div id="landing-packs-container">
            {if $qty_packs && count($qty_packs) > 0}
                {foreach from=$qty_packs item=pack key=pi}
                    <div class="landing-repeater-item card lpcod-pack-item" data-index="{$pi}">
                        <div class="card-header">
                            <strong>{l s='Pack' mod='landingpagecod'} #{$pi + 1}</strong>
                            <button type="button" class="btn btn-sm btn-danger pull-right lpcod-pack-remove">{l s='Remove' mod='landingpagecod'}</button>
                        </div>
                        <div class="card-body" style="padding:15px;">
                            <div class="row">
                                <div class="col-sm-12">
                                    <div class="form-group">
                                        <label>{l s='Pack Image (optional)' mod='landingpagecod'}</label>
                                        <input type="hidden" name="landing_pack_image_{$pi}" value="{$pack.image|escape:'htmlall':'UTF-8'}" class="landing-image-value" />
                                        <div class="landing-image-preview">
                                            {if $pack.image}<img src="{$upload_url}{$pack.image|escape:'htmlall':'UTF-8'}" style="max-width:80px;max-height:80px;border-radius:4px;" />{/if}
                                        </div>
                                        <input type="file" class="landing-image-upload" data-product="{$id_product}" data-type="pack" data-index="{$pi}" accept="image/jpeg,image/png,image/gif,image/webp" />
                                        {if $pack.image}
                                            <button type="button" class="btn btn-xs btn-warning landing-image-delete" data-product="{$id_product}" data-type="pack" data-index="{$pi}">{l s='Delete Image' mod='landingpagecod'}</button>
                                        {/if}
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-3">
                                    <div class="form-group">
                                        <label>{l s='Quantity' mod='landingpagecod'}</label>
                                        <input type="number" class="form-control" name="landing_pack_qty_{$pi}"
                                               value="{$pack.qty|intval}" min="1" max="999" required />
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-group">
                                        <label>{l s='Label (optional)' mod='landingpagecod'}</label>
                                        <input type="text" class="form-control" name="landing_pack_label_{$pi}"
                                               value="{$pack.label|escape:'htmlall':'UTF-8'}"
                                               placeholder="{l s='e.g. 2 pieces' mod='landingpagecod'}" maxlength="60" />
                                        <p class="help-block" style="font-size:11px;">{l s='Leave empty to auto-generate from quantity' mod='landingpagecod'}</p>
                                    </div>
                                </div>
                                <div class="col-sm-2">
                                    <div class="form-group">
                                        <label>{l s='Reduction type' mod='landingpagecod'}</label>
                                        <select class="form-control lpcod-reduction-type" name="landing_pack_reduction_type_{$pi}">
                                            <option value="none"   {if $pack.reduction_type == 'none'}selected="selected"{/if}>{l s='None' mod='landingpagecod'}</option>
                                            <option value="percent" {if $pack.reduction_type == 'percent'}selected="selected"{/if}>{l s='Percent (%)' mod='landingpagecod'}</option>
                                            <option value="amount" {if $pack.reduction_type == 'amount'}selected="selected"{/if}>{l s='Amount' mod='landingpagecod'}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-3 lpcod-reduction-value-wrap" {if $pack.reduction_type == 'none'}style="display:none;"{/if}>
                                    <div class="form-group">
                                        <label>{l s='Reduction value' mod='landingpagecod'}</label>
                                        <input type="number" class="form-control" name="landing_pack_reduction_value_{$pi}"
                                               value="{$pack.reduction_value}" min="0" max="99999" step="0.01" />
                                        <p class="help-block lpcod-reduction-hint" style="font-size:11px;">
                                            {if $pack.reduction_type == 'percent'}% {l s='off total' mod='landingpagecod'}{else}{l s='off total price' mod='landingpagecod'}{/if}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                {/foreach}
            {/if}
        </div>

        <input type="hidden" id="landing_pack_count" name="landing_pack_count" value="{if $qty_packs}{count($qty_packs)}{else}0{/if}" />
        <button type="button" class="btn btn-sm btn-primary" id="landing-add-pack">+ {l s='Add Pack' mod='landingpagecod'}</button>
        <p class="help-block" style="margin-top:8px;">{l s='Tip: add at least 2 packs for the upsell to be effective. Max 20 packs.' mod='landingpagecod'}</p>
    </div>

    <hr />

    {* ---- FEATURES EDITOR ---- *}
    <h3 style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
        <span>{l s='Features' mod='landingpagecod'} <small>({l s='max 4' mod='landingpagecod'})</small></span>
        {if $ai_enabled && $ai_has_provider}
            <button type="button" id="lpcod-ai-features-btn" class="btn btn-sm" style="background:#e67e22;color:#fff;border:none;padding:5px 12px;font-size:13px;">
                ✨ {l s='Générer avec IA' mod='landingpagecod'}
            </button>
            <span id="lpcod-ai-features-status" style="font-size:12px;color:#666;"></span>
        {elseif $ai_enabled}
            <small style="color:#b53030;font-size:12px;">⚠ {l s='Configurez un provider IA dans les paramètres du module' mod='landingpagecod'}</small>
        {/if}
    </h3>

    <div id="landing-features-container">
        {if $features && count($features) > 0}
            {foreach from=$features item=feat key=fi}
                <div class="landing-repeater-item card" data-type="feature" data-index="{$fi}">
                    <div class="card-header">
                        <strong>{l s='Feature' mod='landingpagecod'} #{$fi + 1}</strong>
                        <button type="button" class="btn btn-sm btn-danger pull-right landing-remove-item">{l s='Remove' mod='landingpagecod'}</button>
                    </div>
                    <div class="card-body" style="padding:15px;">
                        <div class="form-group">
                            <label>{l s='Image' mod='landingpagecod'}</label>
                            <input type="hidden" name="landing_feature_image_{$fi}" value="{$feat.image|escape:'htmlall':'UTF-8'}" class="landing-image-value" />
                            <div class="landing-image-preview">
                                {if $feat.image}<img src="{$upload_url}{$feat.image|escape:'htmlall':'UTF-8'}" style="max-width:100px;max-height:100px;" />{/if}
                            </div>
                            <input type="file" class="landing-image-upload" data-product="{$id_product}" data-type="feature" data-index="{$fi}" accept="image/jpeg,image/png,image/gif,image/webp" />
                            {if $feat.image}
                                <button type="button" class="btn btn-xs btn-warning landing-image-delete" data-product="{$id_product}" data-type="feature" data-index="{$fi}">{l s='Delete Image' mod='landingpagecod'}</button>
                            {/if}
                        </div>
                        <div class="form-group">
                            <label>{l s='Title' mod='landingpagecod'}</label>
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
                            <label>{l s='Short Description' mod='landingpagecod'}</label>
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
    <button type="button" class="btn btn-sm btn-primary" id="landing-add-feature" {if $features && count($features) >= 4}disabled="disabled"{/if}>+ {l s='Add Feature' mod='landingpagecod'}</button>

    <hr />

    {* ---- REVIEWS EDITOR ---- *}
    <h3 style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
        <span>{l s='Reviews' mod='landingpagecod'} <small>({l s='marketing only, not connected to native reviews' mod='landingpagecod'})</small></span>
        {if $ai_enabled && $ai_has_provider}
            <input type="number" id="lpcod-ai-reviews-count" value="10" min="1" max="30" style="width:60px;padding:4px;border:1px solid #ccc;border-radius:3px;font-size:13px;">
            <button type="button" id="lpcod-ai-reviews-btn" class="btn btn-sm" style="background:#e67e22;color:#fff;border:none;padding:5px 12px;font-size:13px;">
                ✨ {l s='Générer avis avec IA' mod='landingpagecod'}
            </button>
            <span id="lpcod-ai-reviews-status" style="font-size:12px;color:#666;"></span>
        {/if}
    </h3>

    <div id="landing-reviews-container">
        {if $reviews && count($reviews) > 0}
            {foreach from=$reviews item=rev key=ri}
                <div class="landing-repeater-item card" data-type="review" data-index="{$ri}">
                    <div class="card-header">
                        <strong>{l s='Review' mod='landingpagecod'} #{$ri + 1}</strong>
                        <button type="button" class="btn btn-sm btn-danger pull-right landing-remove-item">{l s='Remove' mod='landingpagecod'}</button>
                    </div>
                    <div class="card-body" style="padding:15px;">
                        <div class="form-group">
                            <label>{l s='Avatar Image' mod='landingpagecod'}</label>
                            <input type="hidden" name="landing_review_avatar_{$ri}" value="{$rev.avatar|escape:'htmlall':'UTF-8'}" class="landing-image-value" />
                            <div class="landing-image-preview">
                                {if $rev.avatar}<img src="{$upload_url}{$rev.avatar|escape:'htmlall':'UTF-8'}" style="max-width:60px;max-height:60px;border-radius:50%;" />{/if}
                            </div>
                            <input type="file" class="landing-image-upload" data-product="{$id_product}" data-type="review" data-index="{$ri}" accept="image/jpeg,image/png,image/gif,image/webp" />
                            {if $rev.avatar}
                                <button type="button" class="btn btn-xs btn-warning landing-image-delete" data-product="{$id_product}" data-type="review" data-index="{$ri}">{l s='Delete Image' mod='landingpagecod'}</button>
                            {/if}
                        </div>
                        <div class="form-group">
                            <label>{l s='Customer Name' mod='landingpagecod'}</label>
                            <input type="text" class="form-control" name="landing_review_name_{$ri}" value="{$rev.name|escape:'htmlall':'UTF-8'}" />
                        </div>
                        <div class="form-group">
                            <label>{l s='City' mod='landingpagecod'}</label>
                            <input type="text" class="form-control" name="landing_review_city_{$ri}" value="{$rev.city|escape:'htmlall':'UTF-8'}" />
                        </div>
                        <div class="form-group">
                            <label>{l s='Star Rating (1-5)' mod='landingpagecod'}</label>
                            <select class="form-control" name="landing_review_rating_{$ri}" style="width:100px;">
                                {for $s=1 to 5}
                                    <option value="{$s}" {if $rev.rating == $s}selected="selected"{/if}>{$s} ★</option>
                                {/for}
                            </select>
                        </div>
                        <div class="form-group">
                            <label>{l s='Review Text' mod='landingpagecod'}</label>
                            <textarea class="form-control" rows="3" name="landing_review_text_{$ri}">{$rev.text|escape:'htmlall':'UTF-8'}</textarea>
                        </div>
                    </div>
                </div>
            {/foreach}
        {/if}
    </div>

    <input type="hidden" id="landing_review_count" name="landing_review_count" value="{if $reviews}{count($reviews)}{else}0{/if}" />
    <button type="button" class="btn btn-sm btn-primary" id="landing-add-review">+ {l s='Add Review' mod='landingpagecod'}</button>
</div>

{* ---- JS: Repeater + AJAX + i18n + Packs ---- *}
<script type="text/javascript">
(function() {
    'use strict';

    var ajaxUrl    = '{$ajax_url|escape:"javascript":"UTF-8"}';
    var uploadUrl  = '{$upload_url|escape:"javascript":"UTF-8"}';
    var idProduct  = {$id_product|intval};
    var languages  = {$languages|json_encode};
    var defaultLang = {$default_lang|intval};

    /* ════════════════════════════════════════════════════════
     * QUANTITY PACKS SECTION
     * ════════════════════════════════════════════════════════ */

    var packI18n = {
        pack:           '{l s="Pack" mod="landingpagecod" js=1}',
        remove:         '{l s="Remove" mod="landingpagecod" js=1}',
        packImage:      '{l s="Pack Image (optional)" mod="landingpagecod" js=1}',
        deleteImage:    '{l s="Delete Image" mod="landingpagecod" js=1}',
        quantity:       '{l s="Quantity" mod="landingpagecod" js=1}',
        labelOptional:  '{l s="Label (optional)" mod="landingpagecod" js=1}',
        labelPlaceholder: '{l s="e.g. 2 pieces" mod="landingpagecod" js=1}',
        reductionType:  '{l s="Reduction type" mod="landingpagecod" js=1}',
        optNone:        '{l s="None" mod="landingpagecod" js=1}',
        optPercent:     '{l s="Percent (%)" mod="landingpagecod" js=1}',
        optAmount:      '{l s="Amount" mod="landingpagecod" js=1}',
        reductionValue: '{l s="Reduction value" mod="landingpagecod" js=1}',
        hintPercent:    '{l s="% off total" mod="landingpagecod" js=1}',
        hintAmount:     '{l s="off total price" mod="landingpagecod" js=1}',
        leaveEmpty:     '{l s="Leave empty to auto-generate from quantity" mod="landingpagecod" js=1}'
    };

    /* Toggle pack wrapper visibility when checkbox changes */
    var packsCheckbox = document.getElementById('landing_qty_packs_enabled');
    var packsWrapper  = document.getElementById('landing-packs-wrapper');
    if (packsCheckbox && packsWrapper) {
        packsCheckbox.addEventListener('change', function() {
            packsWrapper.style.display = this.checked ? '' : 'none';
        });
    }

    function buildPackItem(index) {
        return '<div class="landing-repeater-item card lpcod-pack-item" data-index="' + index + '">'
            + '<div class="card-header"><strong>' + packI18n.pack + ' #' + (index + 1) + '</strong>'
            + '<button type="button" class="btn btn-sm btn-danger pull-right lpcod-pack-remove">' + packI18n.remove + '</button>'
            + '</div>'
            + '<div class="card-body" style="padding:15px;">'
            /* Image row */
            + '<div class="row"><div class="col-sm-12"><div class="form-group">'
            + '<label>' + packI18n.packImage + '</label>'
            + '<input type="hidden" class="landing-image-value" name="landing_pack_image_' + index + '" value="" />'
            + '<div class="landing-image-preview"></div>'
            + '<input type="file" class="landing-image-upload" data-product="' + idProduct + '" data-type="pack" data-index="' + index + '" accept="image/jpeg,image/png,image/gif,image/webp" />'
            + '</div></div></div>'
            /* Qty / Label / Reduction row */
            + '<div class="row">'
            /* Qty */
            + '<div class="col-sm-3"><div class="form-group">'
            + '<label>' + packI18n.quantity + '</label>'
            + '<input type="number" class="form-control" name="landing_pack_qty_' + index + '" value="1" min="1" max="999" required />'
            + '</div></div>'
            /* Label */
            + '<div class="col-sm-4"><div class="form-group">'
            + '<label>' + packI18n.labelOptional + '</label>'
            + '<input type="text" class="form-control" name="landing_pack_label_' + index + '" value="" placeholder="' + packI18n.labelPlaceholder + '" maxlength="60" />'
            + '<p class="help-block" style="font-size:11px;">' + packI18n.leaveEmpty + '</p>'
            + '</div></div>'
            /* Reduction type */
            + '<div class="col-sm-2"><div class="form-group">'
            + '<label>' + packI18n.reductionType + '</label>'
            + '<select class="form-control lpcod-reduction-type" name="landing_pack_reduction_type_' + index + '">'
            + '<option value="none">'    + packI18n.optNone    + '</option>'
            + '<option value="percent">' + packI18n.optPercent + '</option>'
            + '<option value="amount">'  + packI18n.optAmount  + '</option>'
            + '</select>'
            + '</div></div>'
            /* Reduction value (hidden initially) */
            + '<div class="col-sm-3 lpcod-reduction-value-wrap" style="display:none;"><div class="form-group">'
            + '<label>' + packI18n.reductionValue + '</label>'
            + '<input type="number" class="form-control" name="landing_pack_reduction_value_' + index + '" value="0" min="0" max="99999" step="0.01" />'
            + '<p class="help-block lpcod-reduction-hint" style="font-size:11px;">' + packI18n.hintPercent + '</p>'
            + '</div></div>'
            + '</div>'
            + '</div>'
            + '</div>';
    }

    /* Add pack button */
    var addPackBtn = document.getElementById('landing-add-pack');
    if (addPackBtn) {
        addPackBtn.addEventListener('click', function() {
            var container = document.getElementById('landing-packs-container');
            var count = container.querySelectorAll('.lpcod-pack-item').length;
            if (count >= 20) return;
            container.insertAdjacentHTML('beforeend', buildPackItem(count));
            document.getElementById('landing_pack_count').value = count + 1;
        });
    }

    /* Remove pack + reindex */
    var packsContainer = document.getElementById('landing-packs-container');
    if (packsContainer) {
        packsContainer.addEventListener('click', function(e) {
            if (!e.target.classList.contains('lpcod-pack-remove')) return;
            var item = e.target.closest('.lpcod-pack-item');
            if (!item) return;
            item.parentNode.removeChild(item);
            /* Reindex remaining items */
            var items = packsContainer.querySelectorAll('.lpcod-pack-item');
            items.forEach(function(el, newIdx) {
                el.setAttribute('data-index', newIdx);
                var hdr = el.querySelector('.card-header strong');
                if (hdr) hdr.textContent = packI18n.pack + ' #' + (newIdx + 1);
                el.querySelectorAll('input, select').forEach(function(field) {
                    if (field.name) {
                        field.name = field.name.replace(/_(\d+)$/, '_' + newIdx);
                    }
                });
                el.querySelectorAll('.landing-image-upload, .landing-image-delete').forEach(function(imgEl) {
                    imgEl.setAttribute('data-index', newIdx);
                });
            });
            document.getElementById('landing_pack_count').value = items.length;
        });

        /* Toggle reduction value visibility when type changes */
        packsContainer.addEventListener('change', function(e) {
            if (!e.target.classList.contains('lpcod-reduction-type')) return;
            var row = e.target.closest('.row');
            if (!row) return;
            var valueWrap = row.querySelector('.lpcod-reduction-value-wrap');
            var hint      = row.querySelector('.lpcod-reduction-hint');
            var isNone    = e.target.value === 'none';
            valueWrap.style.display = isNone ? 'none' : '';
            if (hint) {
                hint.textContent = e.target.value === 'percent'
                    ? packI18n.hintPercent
                    : packI18n.hintAmount;
            }
            /* Cap percent value at 99 */
            if (e.target.value === 'percent') {
                var valInput = row.querySelector('input[name*="landing_pack_reduction_value_"]');
                if (valInput && parseFloat(valInput.value) > 99) valInput.value = 99;
            }
        });
    }

    var i18n = {
        feature:          '{l s="Feature" mod="landingpagecod" js=1}',
        review:           '{l s="Review" mod="landingpagecod" js=1}',
        remove:           '{l s="Remove" mod="landingpagecod" js=1}',
        image:            '{l s="Image" mod="landingpagecod" js=1}',
        deleteImage:      '{l s="Delete Image" mod="landingpagecod" js=1}',
        title:            '{l s="Title" mod="landingpagecod" js=1}',
        shortDescription: '{l s="Short Description" mod="landingpagecod" js=1}',
        avatarImage:      '{l s="Avatar Image" mod="landingpagecod" js=1}',
        customerName:     '{l s="Customer Name" mod="landingpagecod" js=1}',
        city:             '{l s="City" mod="landingpagecod" js=1}',
        starRating:       '{l s="Star Rating (1-5)" mod="landingpagecod" js=1}',
        reviewText:       '{l s="Review Text" mod="landingpagecod" js=1}'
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

<script>
/* ════════════════════ AI GENERATION ════════════════════ */
var LPCOD_AI_CONFIG = {
    url: "{$ai_ajax_url|escape:'javascript':'UTF-8'}",
    id_product: {$id_product|intval},
    default_lang: {$default_lang|intval},
    languages: {$languages|json_encode nofilter}
};
{literal}
(function() {
    var AI_AJAX_URL = LPCOD_AI_CONFIG.url;
    var ID_PRODUCT  = LPCOD_AI_CONFIG.id_product;
    var DEFAULT_LANG = LPCOD_AI_CONFIG.default_lang;
    var LANGUAGES = LPCOD_AI_CONFIG.languages;

    function langIdByIso(iso) {
        for (var i = 0; i < LANGUAGES.length; i++) {
            if (LANGUAGES[i].iso_code === iso) return parseInt(LANGUAGES[i].id_lang, 10);
        }
        return null;
    }

    function aiCall(action, data, cb) {
        var fd = new FormData();
        fd.append('action', action);
        fd.append('id_product', ID_PRODUCT);
        for (var k in data) {
            if (data.hasOwnProperty(k)) fd.append(k, data[k]);
        }
        fetch(AI_AJAX_URL + '&ajax=1', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        }).then(function(r) { return r.json(); })
          .then(cb)
          .catch(function(e) { cb({success: false, message: e.message}); });
    }

    /* ──────── FEATURES ──────── */
    var featBtn = document.getElementById('lpcod-ai-features-btn');
    if (featBtn) {
        featBtn.addEventListener('click', function() {
            var hasContent = document.querySelectorAll('#landing-features-container .landing-repeater-item').length > 0;
            if (hasContent && !confirm('Cette action remplacera les caractéristiques existantes. Continuer ?')) return;

            var status = document.getElementById('lpcod-ai-features-status');
            status.textContent = '⏳ Génération en cours...';
            featBtn.disabled = true;

            aiCall('generateFeatures', {}, function(r) {
                featBtn.disabled = false;
                if (!r.success) {
                    status.textContent = '✗ ' + r.message;
                    status.style.color = '#b53030';
                    return;
                }
                applyFeatures(r.features);
                status.textContent = '✓ Généré (' + (r.features ? r.features.length : 0) + ' items, '
                    + (r.tokens_in + r.tokens_out) + ' tokens, ' + r.duration_ms + 'ms)';
                status.style.color = '#197d19';
            });
        });
    }

    function applyFeatures(features) {
        var container = document.getElementById('landing-features-container');
        container.innerHTML = '';
        var counter = document.getElementById('landing_feature_count');
        if (counter) counter.value = 0;
        var addBtn = document.getElementById('landing-add-feature');
        if (addBtn) addBtn.removeAttribute('disabled');

        features.forEach(function(f) {
            if (!addBtn) return;
            addBtn.click(); // synchronous — DOM is updated immediately
            var items = container.querySelectorAll('.landing-repeater-item');
            var item = items[items.length - 1];
            if (!item) return;
            var idx = parseInt(item.getAttribute('data-index'), 10);
            LANGUAGES.forEach(function(lang) {
                var iso = lang.iso_code;
                var idl = parseInt(lang.id_lang, 10);
                var titleInput = item.querySelector('input[name="landing_feature_title_' + idx + '_' + idl + '"]');
                var descInput  = item.querySelector('textarea[name="landing_feature_desc_' + idx + '_' + idl + '"]');
                if (titleInput && f.title && f.title[iso]) titleInput.value = f.title[iso];
                if (descInput && f.description && f.description[iso]) descInput.value = f.description[iso];
            });
        });
    }

    /* ──────── REVIEWS ──────── */
    var revBtn = document.getElementById('lpcod-ai-reviews-btn');
    if (revBtn) {
        revBtn.addEventListener('click', function() {
            var count = parseInt(document.getElementById('lpcod-ai-reviews-count').value, 10) || 10;
            var hasContent = document.querySelectorAll('#landing-reviews-container .landing-repeater-item').length > 0;
            if (hasContent && !confirm('Cette action ajoutera ' + count + ' avis aux avis existants. Continuer ?')) return;

            var status = document.getElementById('lpcod-ai-reviews-status');
            status.textContent = '⏳ Génération en cours...';
            revBtn.disabled = true;

            aiCall('generateReviews', { count: count }, function(r) {
                revBtn.disabled = false;
                if (!r.success) {
                    status.textContent = '✗ ' + r.message;
                    status.style.color = '#b53030';
                    return;
                }
                applyReviews(r.reviews);
                status.textContent = '✓ ' + (r.reviews ? r.reviews.length : 0) + ' avis ajoutés ('
                    + (r.tokens_in + r.tokens_out) + ' tokens, ' + r.duration_ms + 'ms)';
                status.style.color = '#197d19';
            });
        });
    }

    function applyReviews(reviews) {
        var container = document.getElementById('landing-reviews-container');
        var addBtn = document.getElementById('landing-add-review');
        if (!addBtn) return;

        reviews.forEach(function(rev) {
            addBtn.click(); // synchronous add
            var items = container.querySelectorAll('.landing-repeater-item');
            var item = items[items.length - 1];
            if (!item) return;
            var idx = parseInt(item.getAttribute('data-index'), 10);

            var nameInput = item.querySelector('input[name="landing_review_name_' + idx + '"]');
            var cityInput = item.querySelector('input[name="landing_review_city_' + idx + '"]');
            var ratingInput = item.querySelector('select[name="landing_review_rating_' + idx + '"], input[name="landing_review_rating_' + idx + '"]');
            var textInput = item.querySelector('textarea[name="landing_review_text_' + idx + '"]');

            if (nameInput) nameInput.value = rev.name || '';
            if (cityInput) cityInput.value = rev.city || '';
            if (ratingInput) ratingInput.value = rev.rating || 5;
            if (textInput) textInput.value = rev.text || '';
        });
    }
})();
{/literal}
</script>
