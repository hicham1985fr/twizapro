{**
 * TWIZA Clair — language selector override → FR / ع pill toggle.
 * Uses the module's $languages + $current_language (always populated by the widget).
 *}
{if $languages|count > 1}
  <div class="tw-langsw" role="group" aria-label="Language / اللغة">
    {foreach from=$languages item=language}
      <a class="tw-langsw__btn{if $language.id_lang == $current_language.id_lang} is-active{/if}"
         href="{$link->getLanguageLink($language.id_lang)}"
         hreflang="{$language.iso_code}" lang="{$language.iso_code}"
         {if $language.id_lang == $current_language.id_lang}aria-current="true"{/if}
         title="{$language.name}">{$language.iso_code|upper}</a>
    {/foreach}
  </div>
{/if}
