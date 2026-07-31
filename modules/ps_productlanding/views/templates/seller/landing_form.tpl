{*
 * Landing Page form for ETS Marketplace seller product edit.
 * Loaded via AJAX into a dynamically injected tab.
 *}

<div class="landing-seller-panel" id="landing-seller-panel">

    {* ---- CHECKBOXES ---- *}
    <div class="form-group">
        <label class="landing-check-label">
            <input type="hidden" name="landing_enable" value="0" />
            <input type="checkbox" name="landing_enable" value="1"
                {if $landing->enable_landing}checked="checked"{/if} />
            <strong>{l s='Enable Landing Page' mod='ps_productlanding'}</strong>
        </label>
        <p class="help-block">{l s='Activates the landing page layout for this product.' mod='ps_productlanding'}</p>
    </div>

    <div class="form-group">
        <label class="landing-check-label">
            <input type="hidden" name="landing_hide_tabs" value="0" />
            <input type="checkbox" name="landing_hide_tabs" value="1"
                {if $landing->hide_tabs}checked="checked"{/if} />
            <strong>{l s='Hide Description & Product Details tabs' mod='ps_productlanding'}</strong>
        </label>
    </div>

    <div class="form-group">
        <label class="landing-check-label">
            <input type="hidden" name="landing_hide_related" value="0" />
            <input type="checkbox" name="landing_hide_related" value="1"
                {if $landing->hide_related}checked="checked"{/if} />
            <strong>{l s='Hide Related Products section' mod='ps_productlanding'}</strong>
        </label>
    </div>

    <div class="form-group">
        <label class="landing-check-label">
            <input type="hidden" name="landing_hide_category_products" value="0" />
            <input type="checkbox" name="landing_hide_category_products" value="1"
                {if $landing->hide_category_products}checked="checked"{/if} />
            <strong>{l s='Hide Products from the same category section' mod='ps_productlanding'}</strong>
        </label>
    </div>

    <hr />

    {* ---- FEATURES ---- *}
    <h3>{l s='Features' mod='ps_productlanding'} <small>({l s='max 4' mod='ps_productlanding'})</small></h3>

    <div id="landing-features-container">
        {if $features && count($features) > 0}
            {foreach from=$features item=feat key=fi}
                <div class="landing-repeater-item" data-type="feature" data-index="{$fi}">
                    <div class="landing-item-header">
                        <strong>{l s='Feature' mod='ps_productlanding'} #{$fi + 1}</strong>
                        <button type="button" class="btn btn-sm btn-danger landing-remove-item">{l s='Remove' mod='ps_productlanding'}</button>
                    </div>
                    <div class="landing-item-body">
                        <div class="form-group">
                            <label>{l s='Image' mod='ps_productlanding'}</label>
                            <input type="hidden" name="landing_feature_image_{$fi}" value="{$feat.image|escape:'htmlall':'UTF-8'}" class="landing-image-value" />
                            <div class="landing-image-preview">
                                {if $feat.image}<img src="{$upload_url}{$feat.image|escape:'htmlall':'UTF-8'}" />{/if}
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
                                        <button type="button" class="btn btn-xs landing-lang-btn{if $lang.id_lang == $default_lang} active{/if}" data-lang="{$lang.id_lang}">{$lang.iso_code}</button>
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
                                        <button type="button" class="btn btn-xs landing-lang-btn{if $lang.id_lang == $default_lang} active{/if}" data-lang="{$lang.id_lang}">{$lang.iso_code}</button>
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

    {* ---- REVIEWS ---- *}
    <h3>{l s='Reviews' mod='ps_productlanding'} <small>({l s='marketing reviews' mod='ps_productlanding'})</small></h3>

    <div id="landing-reviews-container">
        {if $reviews && count($reviews) > 0}
            {foreach from=$reviews item=rev key=ri}
                <div class="landing-repeater-item" data-type="review" data-index="{$ri}">
                    <div class="landing-item-header">
                        <strong>{l s='Review' mod='ps_productlanding'} #{$ri + 1}</strong>
                        <button type="button" class="btn btn-sm btn-danger landing-remove-item">{l s='Remove' mod='ps_productlanding'}</button>
                    </div>
                    <div class="landing-item-body">
                        <div class="form-group">
                            <label>{l s='Avatar Image' mod='ps_productlanding'}</label>
                            <input type="hidden" name="landing_review_avatar_{$ri}" value="{$rev.avatar|escape:'htmlall':'UTF-8'}" class="landing-image-value" />
                            <div class="landing-image-preview landing-avatar-preview">
                                {if $rev.avatar}<img src="{$upload_url}{$rev.avatar|escape:'htmlall':'UTF-8'}" />{/if}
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
