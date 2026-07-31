{**
 * 2012 - 2025 HiPresta
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0).
 * It is also available through the world-wide-web at this URL: https://opensource.org/licenses/AFL-3.0
 *
 * @author    HiPresta <support@hipresta.com>
 * @copyright HiPresta 2025
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *
 * @website   https://hipresta.com
 *}
{extends file="helpers/form/form.tpl"}

{block name="label"}
    {if isset($input.label)}
        <label class="control-label col-lg-3{if isset($input.required) && $input.required && $input.type != 'radio'} required{/if}">
            {if isset($input.hint)}
            <span class="label-tooltip" data-toggle="tooltip" data-html="true" title="{if is_array($input.hint)}
                        {foreach $input.hint as $hint}
                            {if is_array($hint)}
                                {$hint.text|escape:'html':'UTF-8'}
                            {else}
                                {$hint|escape:'html':'UTF-8'}
                            {/if}
                        {/foreach}
                    {else}
                        {$input.hint|escape:'html':'UTF-8'}
                    {/if}">
            {/if}
            {$input.label}
            {if isset($input.hint)}
            </span>
            {/if}

            {if isset($input.doc) && $input.doc}
                <div class="hi-module-whats-this">
                    <a href="#" data-doc="{$input.doc}">{if isset($input.docTitle) && $input.docTitle}{$input.docTitle}{else}{l s='What\'s this?' mod='hirecaptcha'}{/if}</a>
                </div>
            {/if}
        </label>
    {/if}
{/block}

{block name="field"}
    {if $input.type == 'slider'}
        <div class="col-lg-3" style="padding-top: 10px;">
            <div id="slider">
                <div id="custom-handle" class="ui-slider-handle"></div>
            </div>
            <input type="hidden" name="recaptcha_min_score" id="recaptcha_min_score" value="{$fields_value.recaptcha_min_score|floatval}">
        </div>
        <script type="text/javascript">
            $(function() {
                var handle = $('#custom-handle');
                $('#slider').slider({
                    value: {$fields_value.recaptcha_min_score|floatval},
                    min: 0,
                    max: 1,
                    step: 0.1,
                    create: function() {
                        handle.text( $( this ).slider('value'));
                    },
                    slide: function(event, ui) {
                        handle.text(ui.value);
                        $('#recaptcha_min_score').val(ui.value);
                    }
                });
            });
        </script>
    {/if}
    {$smarty.block.parent}
{/block}
