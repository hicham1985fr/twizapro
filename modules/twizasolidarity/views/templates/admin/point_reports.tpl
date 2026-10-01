{*
 * TWIZA Solidarity — shelf counts and restock requests from the showroom
 * partners (ADR-307). Checking a count writes no stock; taking a request
 * names the replenishment it became.
 *}
<div class="ts-admin ts-point-reports">
  <div class="panel">
    <div class="panel-heading"><i class="icon-list-ol"></i> {l s='Shelf counts' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_open_counts|intval}</span></div>
    <p class="ts-intro">{l s='What the partner counted beside what the ledger held at that moment. Checking a count changes no stock: if a difference is real, correct the ledger with an adjustment and its reason.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_counts}
      <table class="table">
        <thead><tr>
          <th>{l s='Count' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Partner and point' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Counted / ledger' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_counts item=c}
            <tr{if $c.status == 'submitted' && $c.differs} class="warning"{/if}>
              <td>{$c.code|escape:'html':'UTF-8'}<br><span class="text-muted">{$c.counted_at|escape:'html':'UTF-8'}</span></td>
              <td>{$c.partner_name|escape:'html':'UTF-8'} <span class="text-muted">{$c.partner_code|escape:'html':'UTF-8'}</span><br>{$c.point_code|escape:'html':'UTF-8'}</td>
              <td>
                {foreach from=$c.lines item=l}
                  <span dir="auto">{$l.product_name|escape:'html':'UTF-8'}</span>: {$l.counted_quantity|intval} / {$l.system_quantity|intval}{if $l.counted_quantity != $l.system_quantity} <strong>({$l.counted_quantity-$l.system_quantity})</strong>{/if}<br>
                {/foreach}
                {if $c.note}<small class="text-muted" dir="auto">{$c.note|escape:'html':'UTF-8'}</small>{/if}
              </td>
              <td>{$c.status_label|escape:'html':'UTF-8'}{if $c.review_note}<br><small class="text-muted" dir="auto">{$c.review_note|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>
                {if $ts_can_edit && $c.status == 'submitted'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_report" value="{$c.id_ts_point_count|intval}">
                    <input type="hidden" name="ts_action" value="review">
                    <input type="text" name="ts_note" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Note the partner will read (optional)' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="submitTsPointReport" value="1" class="btn btn-primary btn-sm">{l s='Mark as checked' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No count has been sent yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-truck"></i> {l s='Restock requests' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_open_restocks|intval}</span></div>
    <p class="ts-intro">{l s='Raise the replenishment request in the replenishment screen, then name it here (REQ-…); or decline with a reason the partner reads.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_restocks}
      <table class="table">
        <thead><tr>
          <th>{l s='Request' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Partner and point' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Products' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_restocks item=r}
            <tr>
              <td>{$r.code|escape:'html':'UTF-8'}<br><span class="text-muted">{$r.requested_at|escape:'html':'UTF-8'}</span></td>
              <td>{$r.partner_name|escape:'html':'UTF-8'} <span class="text-muted">{$r.partner_code|escape:'html':'UTF-8'}</span><br>{$r.point_code|escape:'html':'UTF-8'}</td>
              <td>
                {foreach from=$r.lines item=l}<span dir="auto">{$l.product_name|escape:'html':'UTF-8'}</span> × {$l.quantity|intval}<br>{/foreach}
                {if $r.note}<small class="text-muted" dir="auto">{$r.note|escape:'html':'UTF-8'}</small>{/if}
              </td>
              <td>{$r.status_label|escape:'html':'UTF-8'}{if $r.replenishment_code}<br><code>{$r.replenishment_code|escape:'html':'UTF-8'}</code>{/if}{if $r.decision_reason}<br><small class="text-muted" dir="auto">{$r.decision_reason|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>
                {if $ts_can_edit && $r.status == 'submitted'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
                    <input type="hidden" name="ts_report" value="{$r.id_ts_point_restock|intval}">
                    <input type="hidden" name="ts_action" value="take">
                    <div class="form-inline">
                      <input type="text" name="ts_replenishment" class="form-control input-sm" maxlength="32" dir="ltr" placeholder="REQ-…">
                      <button type="submit" name="submitTsPointReport" value="1" class="btn btn-primary btn-sm" onclick="this.form.ts_action.value='take'">{l s='Taken into this replenishment' d='Modules.Twizasolidarity.Admin'}</button>
                    </div>
                    <div class="form-inline" style="margin-top:.4rem">
                      <input type="text" name="ts_note" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Reason the partner will read' d='Modules.Twizasolidarity.Admin'}">
                      <button type="submit" name="submitTsPointReport" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='decline'">{l s='Decline' d='Modules.Twizasolidarity.Admin'}</button>
                    </div>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No restock request has been sent yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
  <div class="panel">
    <div class="panel-heading"><i class="icon-time"></i> {l s='Opening hours proposed by the points' d='Modules.Twizasolidarity.Admin'}</div>
    {if $ts_hours}
      <table class="table">
        <thead><tr>
          <th>{l s='Point' d='Modules.Twizasolidarity.Admin'}</th>
          {foreach from=$ts_days item=dn}<th>{$dn|escape:'html':'UTF-8'}</th>{/foreach}
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_hours item=h}
            <tr>
              <td><bdi>{$h.point_code|escape:'html':'UTF-8'}</bdi><br><small class="text-muted">{$h.partner_name|escape:'html':'UTF-8'} · <bdi>{$h.requested_at|escape:'html':'UTF-8'}</bdi></small>{if $h.note}<br><small dir="auto">{$h.note|escape:'html':'UTF-8'}</small>{/if}</td>
              {foreach from=$ts_days key=d item=dn}
                <td><bdi>{if isset($h.week[$d])}{if $h.week[$d].is_closed}—{else}{$h.week[$d].opens_at|truncate:5:''|escape:'html':'UTF-8'}–{$h.week[$d].closes_at|truncate:5:''|escape:'html':'UTF-8'}{/if}{/if}</bdi>
                  {if isset($h.now[$d])}<br><small class="text-muted"><bdi>{if $h.now[$d].is_closed}—{else}{$h.now[$d].opens_at|truncate:5:''|escape:'html':'UTF-8'}–{$h.now[$d].closes_at|truncate:5:''|escape:'html':'UTF-8'}{/if}</bdi></small>{/if}</td>
              {/foreach}
              <td>{$h.status_label|escape:'html':'UTF-8'}{if $h.decision_reason}<br><small dir="auto">{$h.decision_reason|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>
                {if $ts_can_edit && $h.status == 'submitted'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_report" value="{$h.id_ts_point_hours_request|intval}">
                    <input type="hidden" name="submitTsPointReport" value="1">
                    <button type="submit" name="ts_action" value="apply_hours" class="btn btn-primary btn-sm">{l s='Apply' d='Modules.Twizasolidarity.Admin'}</button>
                    <input type="text" name="ts_note" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Reason, if not applied' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="ts_action" value="decline_hours" class="btn btn-default btn-sm">{l s='Not applied' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
      <p class="text-muted">{l s='Under each proposed day, in grey: the hours in force.' d='Modules.Twizasolidarity.Admin'}</p>
    {else}
      <p class="text-muted">{l s='No point has proposed opening hours yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
</div>
