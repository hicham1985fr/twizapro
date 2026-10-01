{*
 * TWIZA Solidarity — revendeurs' selling links (ADR-315). The commission is
 * set on the partner's agreement (Commissions, « percentage of the online
 * sales that came through the seller's link ») and recorded by the pass.
 *}
<div class="ts-admin ts-seller-links">
  <div class="panel">
    <div class="panel-heading"><i class="icon-link"></i> {l s='Resellers\' selling links' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="text-muted">{l s='A revendeur asks for its link in its space. An order placed within 30 days of following it is kept with the link; the commission is set on the revendeur\'s agreement and recorded on delivery by the commission pass. A demonstration partner\'s link brings no order.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_links}
      <table class="table">
        <thead><tr>
          <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-right">{l s='Orders' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Decision' d='Modules.Twizasolidarity.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_links item=l}
            <tr>
              <td><bdi style="white-space:nowrap">{$l.code|escape:'html':'UTF-8'}</bdi><br><small class="text-muted"><bdi>{$l.created_at|escape:'html':'UTF-8'}</bdi></small></td>
              <td>{$l.partner_name|escape:'html':'UTF-8'}<br><small class="text-muted">{$l.partner_code|escape:'html':'UTF-8'}{if $l.is_demo} · {l s='demonstration — brings no order' d='Modules.Twizasolidarity.Admin'}{/if}</small></td>
              <td class="text-right">{$l.orders|intval}</td>
              <td>{if $l.disabled_at}{l s='Disabled' d='Modules.Twizasolidarity.Admin'}<br><small dir="auto">{$l.disable_reason|escape:'html':'UTF-8'}</small>{else}{l s='Active' d='Modules.Twizasolidarity.Admin'}{/if}</td>
              <td>
                {if $ts_can_edit && !$l.disabled_at}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_link" value="{$l.id_ts_seller_link|intval}">
                    <input type="text" name="ts_reason" class="form-control input-sm" maxlength="255" required dir="auto" placeholder="{l s='Reason the revendeur reads' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="submitTsSellerLink" value="1" class="btn btn-default btn-sm">{l s='Disable' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No revendeur has asked for its selling link yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-cogs"></i> {l s='Order states that earn and undo the commission' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="text-muted">{l s='The commission is earned the first time an order reaches a « delivered » state, and reversed if it reaches a « cancelled » state after that. Commissions already recorded are not rewritten.' d='Modules.Twizasolidarity.Admin'}</p>
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
      <table class="table">
        <thead><tr>
          <th>{l s='Order state' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-center">{l s='Delivered' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-center">{l s='Cancelled or refunded' d='Modules.Twizasolidarity.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_states item=s}
            <tr>
              <td><span class="label" style="background:{$s.color|escape:'html':'UTF-8'}">&nbsp;</span> {$s.name|escape:'html':'UTF-8'} <small class="text-muted">#{$s.id_order_state|intval}</small></td>
              <td class="text-center"><input type="checkbox" name="ts_delivered[]" value="{$s.id_order_state|intval}"{if in_array($s.id_order_state, $ts_delivered)} checked{/if}{if !$ts_can_edit} disabled{/if}></td>
              <td class="text-center"><input type="checkbox" name="ts_undone[]" value="{$s.id_order_state|intval}"{if in_array($s.id_order_state, $ts_undone)} checked{/if}{if !$ts_can_edit} disabled{/if}></td>
            </tr>
          {/foreach}
        </tbody>
      </table>
      {if $ts_can_edit}<button type="submit" name="submitTsAttributionStates" value="1" class="btn btn-primary">{l s='Save' d='Modules.Twizasolidarity.Admin'}</button>{/if}
    </form>
  </div>
</div>
