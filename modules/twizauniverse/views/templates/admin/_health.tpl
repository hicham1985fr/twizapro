{*
 * TWIZA Universe — where a univers stands, in words (UniverseHealth).
 * Parameters: h (the verdict), fix_url (its screen, the section added here;
 * empty on the univers' own screen, where the anchor alone is enough).
 *}
{assign var=tsHLabel value=''}
{if $h.state == 'marketplace'}{capture assign=tsHLabel}{l s='Marketplace: the whole catalogue' d='Modules.Twizauniverse.Admin'}{/capture}
{elseif $h.state == 'off'}{capture assign=tsHLabel}{l s='Switched off' d='Modules.Twizauniverse.Admin'}{/capture}
{elseif $h.state == 'no_scope'}{capture assign=tsHLabel}{l s='No scope: add a place' d='Modules.Twizauniverse.Admin'}{/capture}
{elseif $h.state == 'nothing_admitted'}{capture assign=tsHLabel}{l s='Admits nothing: add a category or a product type' d='Modules.Twizauniverse.Admin'}{/capture}
{elseif $h.state == 'partners_unknown'}{capture assign=tsHLabel}{l s='Partners unknown: the partner module did not answer' d='Modules.Twizauniverse.Admin'}{/capture}
{elseif $h.state == 'no_partner'}{capture assign=tsHLabel}{l s='No partner stands inside its scope' d='Modules.Twizauniverse.Admin'}{/capture}
{elseif $h.state == 'no_offer'}{capture assign=tsHLabel}{l s='Its partners offer nothing it admits' d='Modules.Twizauniverse.Admin'}{/capture}
{elseif $h.state == 'pending'}{capture assign=tsHLabel}{l s='The rule has changes waiting' d='Modules.Twizauniverse.Admin'}{/capture}
{elseif $h.state == 'hidden'}{capture assign=tsHLabel}{l s='Hidden: no product on sale' d='Modules.Twizauniverse.Admin'}{/capture}
{* ADR-342 — « Online » only when visitors can open it: with the pages unpublished, it is ready, not visible *}
{elseif !($ts_pages_public|default:true)}{capture assign=tsHLabel}{l s='Ready — pages not published' d='Modules.Twizauniverse.Admin'}{/capture}
{else}{capture assign=tsHLabel}{l s='Online' d='Modules.Twizauniverse.Admin'}{/capture}{/if}
{assign var=tsHTone value=$h.tone}
{if $h.state == 'ready' && !($ts_pages_public|default:true)}{assign var=tsHTone value='info'}{/if}
<span class="ts-uv-health">
  <span class="ts-badge ts-{if $tsHTone == 'muted'}info ts-uv-badge--off{else}{$tsHTone|escape:'html':'UTF-8'}{/if}">{$tsHLabel|escape:'html':'UTF-8'}</span>
  {if $h.fix && $fix_url|default:false}
    <a class="ts-uv-health__fix" href="{$fix_url|escape:'html':'UTF-8'}#ts-uv-{$h.fix|escape:'html':'UTF-8'}">{l s='Fix' d='Modules.Twizauniverse.Admin'} <i class="icon-angle-right"></i></a>
  {/if}
</span>
