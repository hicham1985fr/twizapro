{*
 * TWIZA Solidarity — production units' workshops and floor prices (ADR-314).
 * A workshop is checked (say how) or not accepted; a floor is applied to the
 * offer — refused when the price in force is below it — or not. Nothing is sent.
 *}
<div class="ts-admin ts-production-units">
  <div class="panel">
    <div class="panel-heading"><i class="icon-cogs"></i> {l s='Workshops declared by production units' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_open|intval}</span></div>
    <p class="text-muted">{l s='Check a workshop before relying on it — a visit, photographs, a call — and say how. The latest checked declaration is the workshop TWIZA relies on.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_workshops}
      <table class="table">
        <thead><tr>
          <th>{l s='Declaration' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Place' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Equipment' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-right">{l s='People (women)' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Decision' d='Modules.Twizasolidarity.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_workshops item=w}
            <tr>
              <td><strong><bdi style="white-space:nowrap">{$w.code|escape:'html':'UTF-8'}</bdi></strong><br><small class="text-muted"><bdi>{$w.declared_at|escape:'html':'UTF-8'}</bdi></small></td>
              <td>{$w.partner_name|escape:'html':'UTF-8'}<br><small class="text-muted">{$w.partner_code|escape:'html':'UTF-8'}</small></td>
              <td dir="auto">{$w.locality|escape:'html':'UTF-8'}<br><small>{$w.premises_label|escape:'html':'UTF-8'}{if $w.surface_m2} · <bdi>{$w.surface_m2|intval} m²</bdi>{/if}</small></td>
              <td><span dir="auto">{$w.equipment|escape:'html':'UTF-8'|nl2br nofilter}</span>{if $w.processes}<br><small dir="auto">{$w.processes|escape:'html':'UTF-8'|nl2br nofilter}</small>{/if}</td>
              <td class="text-right">{$w.people_total|intval}{if $w.people_women !== null} ({$w.people_women|intval}){/if}</td>
              <td>{$w.status_label|escape:'html':'UTF-8'}{if $w.review_reason}<br><small dir="auto">{$w.review_reason|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>
                {if $ts_can_edit && $w.status == 'submitted'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_declaration" value="{$w.id_ts_partner_workplace_declaration|intval}">
                    <input type="text" name="ts_text" class="form-control input-sm" maxlength="255" required dir="auto" placeholder="{l s='How it was checked, or why not' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="ts_action" value="verify" class="btn btn-primary btn-sm">{l s='Checked' d='Modules.Twizasolidarity.Admin'}</button>
                    <button type="submit" name="ts_action" value="reject_workshop" class="btn btn-default btn-sm">{l s='Not accepted' d='Modules.Twizasolidarity.Admin'}</button>
                    <input type="hidden" name="submitTsUnit" value="1">
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No production unit has declared its workshop yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-money"></i> {l s='Lowest prices accepted, proposed by production units' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="text-muted">{l s='Applied, the floor refuses any later price below it on the offer, including a volume price. A floor above the price in force is refused: that is a price revision.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_floors}
      <table class="table">
        <thead><tr>
          <th>{l s='Declaration' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Offer' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-right">{l s='Price in force' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-right">{l s='Floor now' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-right">{l s='Floor proposed' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Decision' d='Modules.Twizasolidarity.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_floors item=f}
            <tr>
              <td><strong><bdi style="white-space:nowrap">{$f.code|escape:'html':'UTF-8'}</bdi></strong><br><small class="text-muted"><bdi>{$f.declared_at|escape:'html':'UTF-8'}</bdi></small></td>
              <td>{$f.partner_name|escape:'html':'UTF-8'}<br><small class="text-muted">{$f.partner_code|escape:'html':'UTF-8'}</small></td>
              <td><bdi style="white-space:nowrap">{$f.offer_code|escape:'html':'UTF-8'}</bdi><br><small dir="auto">{$f.product_name|escape:'html':'UTF-8'}</small>{if $f.note}<br><small dir="auto">{$f.note|escape:'html':'UTF-8'}</small>{/if}</td>
              <td class="text-right">{$f.purchase_price|string_format:'%.2f'}</td>
              <td class="text-right">{if $f.floor_now !== null}{$f.floor_now|string_format:'%.2f'}{else}—{/if}</td>
              <td class="text-right">{if $f.floor_price !== null}{$f.floor_price|string_format:'%.2f'}{else}{l s='none — remove it' d='Modules.Twizasolidarity.Admin'}{/if}</td>
              <td>{$f.status_label|escape:'html':'UTF-8'}{if $f.review_reason}<br><small dir="auto">{$f.review_reason|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>
                {if $ts_can_edit && $f.status == 'submitted'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_declaration" value="{$f.id_ts_offer_floor_declaration|intval}">
                    <input type="text" name="ts_text" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Note, or the reason if not applied' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="ts_action" value="apply_floor" class="btn btn-primary btn-sm">{l s='Apply to the offer' d='Modules.Twizasolidarity.Admin'}</button>
                    <button type="submit" name="ts_action" value="reject_floor" class="btn btn-default btn-sm">{l s='Not applied' d='Modules.Twizasolidarity.Admin'}</button>
                    <input type="hidden" name="submitTsUnit" value="1">
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No floor price has been proposed yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
</div>
