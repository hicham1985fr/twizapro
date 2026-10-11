{* 2026-10-11 — one box of a badge's request form: its kind, whether it is
   required, its place, and its words in each language. `ts_box` is null for
   a new box. A list's options are one per line, in the same order in every
   language: a partner's answer is the option's number. *}
<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_edit_badge={$ts_edit.id_ts_badge|intval}#ts-badge-boxes" class="ts-box__form">
  <input type="hidden" name="ts_action" value="save_field" />
  <input type="hidden" name="ts_id" value="{if $ts_box}{$ts_box.id_ts_badge_field|intval}{else}0{/if}" />
  <input type="hidden" name="ts_edit_badge" value="{$ts_edit.id_ts_badge|intval}" />
  <div class="row">
    <div class="col-lg-4">
      <label>{l s='Kind of box' d='Modules.Twizabadges.Admin'}</label>
      <select class="form-control" name="ts_field_type" required="required">
        {foreach from=$ts_field_types key=value item=label}
          <option value="{$value|escape:'html':'UTF-8'}"{if $ts_box && $ts_box.field_type == $value} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
        {/foreach}
      </select>
    </div>
    <div class="col-lg-2">
      <label>{l s='Position' d='Modules.Twizabadges.Admin'}</label>
      <input type="number" class="form-control" name="ts_field_position" min="0" value="{if $ts_box}{$ts_box.position|intval}{else}{count($ts_boxes) + 1}{/if}" />
    </div>
    <div class="col-lg-3">
      <label>&nbsp;</label>
      <div class="checkbox"><label><input type="checkbox" name="ts_field_required" value="1"{if !$ts_box || $ts_box.required} checked="checked"{/if} /> {l s='Required' d='Modules.Twizabadges.Admin'}</label></div>
    </div>
  </div>
  {foreach from=$ts_languages item=language}
    {assign var=tsW value=null}
    {if $ts_box && isset($ts_box.translations[$language.id_lang])}{assign var=tsW value=$ts_box.translations[$language.id_lang]}{/if}
    <div class="row ts-lang-row" dir="{if $language.iso_code == 'ar'}rtl{else}ltr{/if}">
      <div class="col-lg-4">
        <label>{l s='Question' d='Modules.Twizabadges.Admin'} — <code>{$language.iso_code|escape:'html':'UTF-8'}</code></label>
        <input type="text" class="form-control" maxlength="128" name="ts_field_label_{$language.id_lang|intval}" value="{if $tsW}{$tsW.label|escape:'html':'UTF-8'}{/if}" />
      </div>
      <div class="col-lg-4">
        <label>{l s='Help line (optional)' d='Modules.Twizabadges.Admin'} — <code>{$language.iso_code|escape:'html':'UTF-8'}</code></label>
        <input type="text" class="form-control" maxlength="255" name="ts_field_help_{$language.id_lang|intval}" value="{if $tsW}{$tsW.help|escape:'html':'UTF-8'}{/if}" />
      </div>
      <div class="col-lg-4">
        <label>{l s='Options, one per line (lists only)' d='Modules.Twizabadges.Admin'} — <code>{$language.iso_code|escape:'html':'UTF-8'}</code></label>
        <textarea class="form-control" rows="3" name="ts_field_choices_{$language.id_lang|intval}">{if $tsW}{$tsW.choices|escape:'html':'UTF-8'}{/if}</textarea>
      </div>
    </div>
  {/foreach}
  <div class="ts-actions">
    <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary btn-sm"><i class="icon-save"></i> {l s='Save the box' d='Modules.Twizabadges.Admin'}</button>
  </div>
</form>
