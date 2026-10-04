{*
 * TWIZA Solidarity — products put out to producers (ADR-310). Who is asked is
 * frozen when the call opens; each producer sees only its own answer; an
 * accepted answer becomes a DRAFT offer that still needs its approval.
 *}
<div class="ts-admin ts-supply-calls">
  <div class="panel">
    <div class="panel-heading"><i class="icon-bullhorn"></i> {l s='Put a product out to producers' d='Modules.Twizasolidarity.Admin'}</div>
    <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
      <input type="hidden" name="controller" value="AdminTsSupplyCalls">
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
      <label>{l s='Catalogue product (id)' d='Modules.Twizasolidarity.Admin'}</label>
      <input type="number" name="ts_product" class="form-control input-sm" min="1" value="{if $ts_product}{$ts_product|intval}{/if}">
      <button type="submit" class="btn btn-default btn-sm">{l s='Show the producers to ask' d='Modules.Twizasolidarity.Admin'}</button>
    </form>

    {if $ts_product}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" style="margin-top:1rem">
        <input type="hidden" name="ts_action" value="open">
        <input type="hidden" name="ts_product" value="{$ts_product|intval}">
        <p><strong>{$ts_product_name|escape:'html':'UTF-8'}</strong> <span class="text-muted">#{$ts_product|intval}</span></p>
        <div class="form-group">
          <label>{l s='Title the producers read' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" name="ts_title" class="form-control" maxlength="160" required dir="auto" value="{$ts_product_name|escape:'html':'UTF-8'}">
        </div>
        <div class="form-group">
          <label>{l s='What TWIZA is looking for (finish, size, material, packaging…)' d='Modules.Twizasolidarity.Admin'}</label>
          <textarea name="ts_brief" class="form-control" rows="3" dir="auto"></textarea>
        </div>
        <div class="form-inline">
          <label>{l s='Quantity wanted (optional)' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" name="ts_quantity" class="form-control input-sm" min="1">
          <label>{l s='Answers until' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="date" name="ts_closes_on" class="form-control input-sm" required value="{$ts_default_close|escape:'html':'UTF-8'}">
        </div>
        <h4>{l s='Suggested producers' d='Modules.Twizasolidarity.Admin'}</h4>
        {if $ts_candidates}
          {foreach from=$ts_candidates item=c}
            <div class="checkbox"><label><input type="checkbox" name="ts_suggested[{$c.id|intval}]" value="{$c.reason|escape:'html':'UTF-8'}"{if !$c.uncertified} checked{/if}> {$c.name|escape:'html':'UTF-8'} <span class="text-muted">{$c.code|escape:'html':'UTF-8'} · {$c.kind_label|escape:'html':'UTF-8'} · {$c.reason_label|escape:'html':'UTF-8'}</span>{if $c.outside} <span class="label label-warning">{l s='outside its approved specialities' d='Modules.Twizasolidarity.Admin'}</span>{/if}{if $c.uncertified} <span class="label label-danger">{l s='lacks the required certificate' d='Modules.Twizasolidarity.Admin'}</span>{/if}</label></div>
          {/foreach}
        {else}
          <p class="text-muted">{l s='No supplier declared this speciality or supplies this category yet. Invite producers below.' d='Modules.Twizasolidarity.Admin'}</p>
        {/if}
        <p class="text-muted">{l s='A producer outside its approved specialities may still be asked: you decide. Producers declare their specialities in their space, and you approve them under « Partner profiles ».' d='Modules.Twizasolidarity.Admin'}</p>
        <div class="form-group">
          <label>{l s='Invite other producers' d='Modules.Twizasolidarity.Admin'}</label>
          <select name="ts_invite[]" class="form-control" multiple size="8">
            {foreach from=$ts_suppliers item=s}<option value="{$s.id|intval}">{$s.name|escape:'html':'UTF-8'}{if $s.outside} — {l s='outside its approved specialities' d='Modules.Twizasolidarity.Admin'}{/if}{if $s.uncertified} — {l s='lacks the required certificate' d='Modules.Twizasolidarity.Admin'}{/if}</option>{/foreach}
          </select>
        </div>
        {if $ts_can_edit}<button type="submit" name="submitTsCall" value="1" class="btn btn-primary">{l s='Put the product out' d='Modules.Twizasolidarity.Admin'}</button>{/if}
      </form>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-list"></i> {l s='Products put out' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_open_answers|intval}</span></div>
    {if $ts_calls}
      <table class="table">
        <thead><tr>
          <th>{l s='Call' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Asked / answered' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Answers until' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_calls item=k}
            <tr{if $ts_call && $ts_call.id_ts_supply_call == $k.id_ts_supply_call} class="info"{/if}>
              <td><a href="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_view={$k.id_ts_supply_call|intval}">{$k.code|escape:'html':'UTF-8'}</a></td>
              <td dir="auto">{$k.title|escape:'html':'UTF-8'}<br><span class="text-muted">{$k.product_name|escape:'html':'UTF-8'}{if $k.quantity_wanted} · {$k.quantity_wanted|intval}{/if}</span></td>
              <td>{$k.asked|intval} / {$k.answered|intval}</td>
              <td>{$k.closes_on|escape:'html':'UTF-8'}</td>
              <td>{$k.status_label|escape:'html':'UTF-8'}</td>
              <td>
                {if $ts_can_edit && $k.status == 'open'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_call" value="{$k.id_ts_supply_call|intval}">
                    <input type="hidden" name="ts_action" value="close">
                    <button type="submit" name="submitTsCall" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='close'">{l s='Close' d='Modules.Twizasolidarity.Admin'}</button>
                    <button type="submit" name="submitTsCall" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='cancel'">{l s='Cancel' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No product has been put out yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  {if $ts_call}
    <div class="panel">
      <div class="panel-heading"><i class="icon-balance-scale"></i> {l s='Answers to %code%' sprintf=['%code%' => $ts_call.code] d='Modules.Twizasolidarity.Admin'}</div>
      <p class="text-muted">{l s='Asked' d='Modules.Twizasolidarity.Admin'}: {foreach from=$ts_recipients item=r name=rs}{$r.name|escape:'html':'UTF-8'}{if !$smarty.foreach.rs.last}, {/if}{/foreach}</p>
      {if $ts_answers}
        <table class="table">
          <thead><tr>
            <th>{l s='Producer' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Price to TWIZA' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Time (days)' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Capacity' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Quantity → facility' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
            <th></th>
          </tr></thead>
          <tbody>
            {foreach from=$ts_answers item=a}
              <tr{if $a.status == 'withdrawn'} class="text-muted"{/if}>
                <td>{$a.partner_name|escape:'html':'UTF-8'} <span class="text-muted">{$a.partner_code|escape:'html':'UTF-8'}</span>{if $a.via_label}<br><span class="label label-info">{l s='Recorded by TWIZA' d='Modules.Twizasolidarity.Admin'} — {$a.via_label|escape:'html':'UTF-8'}, <bdi>{$a.received_on|escape:'html':'UTF-8'}</bdi></span>{/if}{if $a.note}<br><small dir="auto">{$a.note|escape:'html':'UTF-8'}</small>{/if}</td>
                <td><strong>{$a.purchase_price|string_format:"%.2f"} {$a.currency_iso|escape:'html':'UTF-8'}</strong></td>
                <td>{$a.preparation_days_min|intval}–{$a.preparation_days_max|intval}</td>
                <td>{if $a.capacity_quantity}{$a.capacity_quantity|intval} / {$a.capacity_period|escape:'html':'UTF-8'}{else}—{/if}</td>
                <td>{$a.quantity_offered|intval} → {$a.point_code|escape:'html':'UTF-8'}</td>
                <td>{$a.status_label|escape:'html':'UTF-8'}{if $a.resulting_id_offer} <span class="text-muted">#{$a.resulting_id_offer|intval}</span>{/if}{if $a.decision_reason}<br><small class="text-muted" dir="auto">{$a.decision_reason|escape:'html':'UTF-8'}</small>{/if}</td>
                <td>
                  {if $ts_can_edit && $a.status == 'submitted'}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_view={$ts_call.id_ts_supply_call|intval}" class="form-inline">
                      <input type="hidden" name="ts_answer" value="{$a.id_ts_supply_call_answer|intval}">
                      <input type="hidden" name="ts_action" value="accept">
                      <button type="submit" name="submitTsCall" value="1" class="btn btn-primary btn-sm" onclick="this.form.ts_action.value='accept'">{l s='Accept — create the offer' d='Modules.Twizasolidarity.Admin'}</button>
                      <input type="text" name="ts_reason" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Reason, if not retained' d='Modules.Twizasolidarity.Admin'}">
                      <button type="submit" name="submitTsCall" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='decline'">{l s='Not retained' d='Modules.Twizasolidarity.Admin'}</button>
                    </form>
                  {/if}
                </td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      {else}
        <p class="text-muted">{l s='No answer yet.' d='Modules.Twizasolidarity.Admin'}</p>
      {/if}

      {if $ts_can_edit && $ts_may_record}
        <hr>
        <h4>{l s='Record an answer given by telephone, WhatsApp or a visit' d='Modules.Twizasolidarity.Admin'}</h4>
        <p class="text-muted">{l s='For a producer that answered you outside its space. The same rules apply as to its own answer; it reads it in its space, marked as recorded by TWIZA.' d='Modules.Twizasolidarity.Admin'}</p>
        <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_view={$ts_call.id_ts_supply_call|intval}">
          <input type="hidden" name="ts_call" value="{$ts_call.id_ts_supply_call|intval}">
          <input type="hidden" name="ts_action" value="record">
          <div class="row">
            <div class="form-group col-sm-4">
              <label>{l s='Producer' d='Modules.Twizasolidarity.Admin'}</label>
              <select name="ts_partner" class="form-control" required>
                {foreach from=$ts_may_record item=r}<option value="{$r.id_ts_cooperative|intval}">{$r.name|escape:'html':'UTF-8'} — {$r.code|escape:'html':'UTF-8'}</option>{/foreach}
              </select>
            </div>
            <div class="form-group col-sm-4">
              <label>{l s='Received' d='Modules.Twizasolidarity.Admin'}</label>
              <select name="ts_via" class="form-control" required>
                {foreach from=$ts_channels key=k item=label}<option value="{$k|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>{/foreach}
              </select>
            </div>
            <div class="form-group col-sm-4">
              <label>{l s='On' d='Modules.Twizasolidarity.Admin'}</label>
              <input type="date" name="ts_received_on" class="form-control" required max="{$ts_today|escape:'html':'UTF-8'}" value="{$ts_today|escape:'html':'UTF-8'}">
            </div>
          </div>
          <div class="row">
            <div class="form-group col-sm-3">
              <label>{l s='Price to TWIZA' d='Modules.Twizasolidarity.Admin'}</label>
              <input type="text" name="ts_price" class="form-control" inputmode="decimal" dir="ltr" required>
            </div>
            <div class="form-group col-sm-3">
              <label>{l s='Time (days)' d='Modules.Twizasolidarity.Admin'}</label>
              <div class="form-inline">
                <input type="number" name="ts_lead_min" class="form-control input-sm" min="0" max="365" required style="width:5em">
                –
                <input type="number" name="ts_lead_max" class="form-control input-sm" min="0" max="365" required style="width:5em">
              </div>
            </div>
            <div class="form-group col-sm-3">
              <label>{l s='Capacity' d='Modules.Twizasolidarity.Admin'}</label>
              <div class="form-inline">
                <input type="number" name="ts_capacity" class="form-control input-sm" min="1" style="width:6em">
                <select name="ts_period" class="form-control input-sm">
                  <option value="day">{l s='per day' d='Modules.Twizasolidarity.Admin'}</option>
                  <option value="week" selected>{l s='per week' d='Modules.Twizasolidarity.Admin'}</option>
                  <option value="month">{l s='per month' d='Modules.Twizasolidarity.Admin'}</option>
                </select>
              </div>
            </div>
            <div class="form-group col-sm-3">
              <label>{l s='Quantity → facility' d='Modules.Twizasolidarity.Admin'}</label>
              <div class="form-inline">
                <input type="number" name="ts_quantity" class="form-control input-sm" min="1" required style="width:6em">
                <select name="ts_point" class="form-control input-sm" required>
                  {foreach from=$ts_points item=pt}<option value="{$pt.id_ts_sales_point|intval}">{$pt.code|escape:'html':'UTF-8'}</option>{/foreach}
                </select>
              </div>
            </div>
          </div>
          <div class="form-group">
            <label>{l s='What the producer said (optional)' d='Modules.Twizasolidarity.Admin'}</label>
            <textarea name="ts_note" class="form-control" rows="2" maxlength="1000" dir="auto"></textarea>
          </div>
          <button type="submit" name="submitTsCall" value="1" class="btn btn-primary">{l s='Record the answer' d='Modules.Twizasolidarity.Admin'}</button>
        </form>
      {/if}
    </div>
  {/if}
</div>
