<div class="card mt-2" id="categorystyle-panel">
    <div class="card-header">
        <h3 class="card-header-title">
            <i class="material-icons">palette</i>
            {l s='Category Style' mod='categorystyle'}
        </h3>
    </div>
    <div class="card-body">

        {* Layout *}
        <div class="form-group row">
            <label class="form-control-label col-lg-3 required">
                {l s='Page Layout' mod='categorystyle'}
            </label>
            <div class="col-lg-9">
                <select name="categorystyle_layout" class="form-control custom-select">
                    {foreach $categorystyle_layout_options as $key => $label}
                        <option value="{$key|escape:'htmlall':'UTF-8'}"{if $key == $categorystyle_layout} selected{/if}>
                            {$label|escape:'htmlall':'UTF-8'}
                        </option>
                    {/foreach}
                </select>
                <small class="form-text text-muted">
                    {l s='Choose the page layout for this category.' mod='categorystyle'}
                </small>
            </div>
        </div>

        {* Extra CSS Class *}
        <div class="form-group row">
            <label class="form-control-label col-lg-3">
                {l s='Extra CSS Class' mod='categorystyle'}
            </label>
            <div class="col-lg-9">
                <input type="text"
                       name="categorystyle_extra_class"
                       value="{$categorystyle_extra_class|escape:'htmlall':'UTF-8'}"
                       class="form-control"
                       placeholder="{l s='e.g. artisanat-wood dark-theme' mod='categorystyle'}" />
                <small class="form-text text-muted">
                    {l s='Added to the <body> tag on this category page. Separate multiple classes with spaces.' mod='categorystyle'}
                </small>
            </div>
        </div>

        {* Custom CSS *}
        <div class="form-group row">
            <label class="form-control-label col-lg-3">
                {l s='Custom CSS' mod='categorystyle'}
            </label>
            <div class="col-lg-9">
                <textarea name="categorystyle_custom_css"
                          rows="10"
                          class="form-control"
                          style="font-family: monospace; font-size: 13px; background: #1e1e1e; color: #d4d4d4; border-radius: 4px; padding: 12px;"
                          placeholder="{l s='/* Custom CSS for this category */' mod='categorystyle'}">{$categorystyle_custom_css|escape:'htmlall':'UTF-8'}</textarea>
                <small class="form-text text-muted">
                    {l s='Injected in <head> on this category page only. Use body.category-id-XX to target specific elements.' mod='categorystyle'}
                </small>
            </div>
        </div>

    </div>
</div>
