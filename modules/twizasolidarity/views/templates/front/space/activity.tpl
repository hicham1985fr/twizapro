{*
 * Activity log (ADR-301). What was done in this space: by you, by a
 * colleague — by name, the owner decided members see each other — or by
 * TWIZA, never by a named employee. A refused attempt is shown as refused.
 *}
{if $ts_view.activity.rows}
  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead><tr>
        <th>{l s='When' d='Modules.Twizasolidarity.Shop'}</th>
        <th>{l s='Who' d='Modules.Twizasolidarity.Shop'}</th>
        <th>{l s='What' d='Modules.Twizasolidarity.Shop'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_view.activity.rows item=ev}
          <tr{if $ev.refused} class="is-refused"{/if}>
            <td class="ts-space__cell-title" data-label="{l s='When' d='Modules.Twizasolidarity.Shop'}">{$ev.at|date_format:'%Y-%m-%d %H:%M'}</td>
            <td data-label="{l s='Who' d='Modules.Twizasolidarity.Shop'}">
              {if $ev.who == 'you'}{l s='You' d='Modules.Twizasolidarity.Shop'}{elseif $ev.who == 'twiza'}TWIZA{else}<span dir="auto">{$ev.name|escape:'html':'UTF-8'}</span>{/if}
            </td>
            <td data-label="{l s='What' d='Modules.Twizasolidarity.Shop'}">{$ev.label|escape:'html':'UTF-8'}{if $ev.refused} — {l s='refused' d='Modules.Twizasolidarity.Shop'}{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>
  <p class="ts-space__footnote">{l s='The last 100 actions. Page views are not recorded here.' d='Modules.Twizasolidarity.Shop'}</p>
{else}
  <p class="ts-space__empty">{l s='Nothing has been done in this space yet.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
