{*
 * « Tags hérités » (CPS §13): on the product page, READ-ONLY. The words this
 * product inherits and where each comes from, so nobody types again a word
 * the Type or the category already hands down. Editing happens on the
 * keywords screen, on the source.
 *}
<style>
  .tk .tk-chip { display: inline-block; border: 1px solid #c7d6db; border-radius: 12px; padding: 1px 10px; margin: 2px 4px 2px 0; background: #f8fbfc; }
  .tk .tk-chip small, .tk .tk-note { color: #6c868e; }
</style>
<div class="tk">
  <h3>{l s='Inherited search words' d='Modules.Twizakeywords.Admin'}</h3>
  <p class="tk-note">{l s='Read-only. These words are found by the search and shown nowhere. Do not type them again on this product: change them on their source.' d='Modules.Twizakeywords.Admin'}</p>
  {include file=$smarty.const._PS_MODULE_DIR_|cat:'twizakeywords/views/templates/hook/_explained.tpl'}
  <p><a href="{$tk_screen|escape:'html':'UTF-8'}#tk-explain" target="_blank" rel="noopener">{l s='Open the keywords screen for this product' d='Modules.Twizakeywords.Admin'}</a>
    {if !$tk_auto} — <span class="tk-note">{l s='the engine is not automatic: a word waiting is written when somebody applies.' d='Modules.Twizakeywords.Admin'}</span>{/if}</p>
</div>
