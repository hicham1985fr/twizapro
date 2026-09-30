{*
 * TWIZA Solidarity — which cooperative serves each line of this order.
 *
 * The candidate list is NOT ranked, sorted or recommended. It appears in the
 * order the canonical eligibility query produced it. There is no score, no
 * "best" marker and no default selection: choosing is the operator's act, and
 * this screen only records it.
 *}

<div class="card mt-2 ts-assignment">
  <div class="card-header">
    <h3 class="card-header-title">
      {l s='Cooperative assignment' d='Modules.Twizasolidarity.Admin'}
    </h3>
  </div>

  <div class="card-body">
  {foreach from=$ts_assign_rows item=row}
    <div class="ts-assign-line mb-4">

      <p>
        <strong>{$row.product_name|escape:'html':'UTF-8'}</strong>
        <span class="text-muted">
          — {l s='ordered' d='Modules.Twizasolidarity.Admin'}: {$row.quantity|intval}
        </span>
      </p>

      {if $row.active}
        {* Assigned. The facts are shown apart, and reassigning is offered as a
           deliberate act rather than as a list of alternatives. *}
        <table class="table">
          <tr>
            <th style="width:30%">{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
            <td>
              {if isset($row.cooperative_names[$row.active.id_ts_cooperative])}
                <strong>{$row.cooperative_names[$row.active.id_ts_cooperative]|escape:'html':'UTF-8'}</strong>
              {else}
                <code>#{$row.active.id_ts_cooperative|intval}</code>
              {/if}
            </td>
          </tr>
          <tr>
            <th>{l s='Offer' d='Modules.Twizasolidarity.Admin'}</th>
            <td><code>#{$row.active.id_ts_cooperative_product_offer|intval}</code></td>
          </tr>
          <tr>
            <th>{l s='Assigned quantity' d='Modules.Twizasolidarity.Admin'}</th>
            <td>{$row.active.assigned_quantity|intval} / {$row.quantity|intval}</td>
          </tr>
          <tr>
            <th>{l s='State' d='Modules.Twizasolidarity.Admin'}</th>
            {* The stored word was the whole cell. It stays, small, under
               the name — a support question quotes the code. *}
            <td>
              {if isset($ts_assign_status_labels[$row.active.assignment_status])}
                {$ts_assign_status_labels[$row.active.assignment_status]|escape:'html':'UTF-8'}<br>
              {/if}
              <small class="text-muted"><code>{$row.active.assignment_status|escape:'html':'UTF-8'}</code></small>
            </td>
          </tr>
          <tr>
            <th>{l s='Recorded at' d='Modules.Twizasolidarity.Admin'}</th>
            <td>{$row.active.created_at|escape:'html':'UTF-8'}</td>
          </tr>
          {if $row.history_count > 1}
          <tr>
            <th>{l s='Earlier assignments' d='Modules.Twizasolidarity.Admin'}</th>
            <td>{$row.history_count-1|intval} {l s='(kept, never overwritten)' d='Modules.Twizasolidarity.Admin'}</td>
          </tr>
          {/if}

          {* P17-D2 — what the cooperative had declared AT THIS MOMENT. Read
             from the assignment, never from the offer, so a later catalogue
             edit cannot restate it. Descriptive only: no score, no rank, no
             judgement of the cooperative. *}
          {if $row.terms}
          <tr>
            <th>{l s='Capacity when assigned' d='Modules.Twizasolidarity.Admin'}</th>
            <td>
              {if $row.terms.capacity_known}
                {$row.terms.capacity_quantity|intval}
                {l s='per' d='Modules.Twizasolidarity.Admin'}
                {$row.terms.capacity_period|escape:'html':'UTF-8'}
              {else}
                <span class="text-muted">
                  {l s='not recorded at the time of assignment' d='Modules.Twizasolidarity.Admin'}
                </span>
              {/if}
            </td>
          </tr>
          <tr>
            <th>{l s='Lead time when assigned' d='Modules.Twizasolidarity.Admin'}</th>
            <td>
              {if $row.terms.lead_known}
                {$row.terms.lead_min|intval}–{$row.terms.lead_max|intval}
                {l s='days' d='Modules.Twizasolidarity.Admin'}
              {else}
                <span class="text-muted">
                  {l s='not recorded at the time of assignment' d='Modules.Twizasolidarity.Admin'}
                </span>
              {/if}
            </td>
          </tr>
          {if !$row.terms.recorded}
          <tr>
            <td colspan="2" class="text-muted">
              <small>
                {l s='This assignment predates assignment-time evidence. The offer\'s terms today are not what it was made under, and are deliberately not shown here.' d='Modules.Twizasolidarity.Admin'}
              </small>
            </td>
          </tr>
          {/if}
          {/if}
        </table>

        {* ADR-306 — what the supplier answered, and the one button that
           applies it. The partner never writes the assignment itself. *}
        {if $row.answer}
          <div class="alert {if $row.answer.applied}alert-info{else}alert-warning{/if}">
            <strong>{l s='The supplier answered' d='Modules.Twizasolidarity.Admin'}:</strong> {$row.answer.response|escape:'html':'UTF-8'}{if $row.answer.ready_by} — {$row.answer.ready_by|escape:'html':'UTF-8'}{/if}{if $row.answer.reason} — {$row.answer.reason|escape:'html':'UTF-8'}{/if}{if $row.answer.note}: <span dir="auto">{$row.answer.note|escape:'html':'UTF-8'}</span>{/if}
            <small class="text-muted">({$row.answer.at|escape:'html':'UTF-8'})</small>
            {if !$row.answer.applied && $row.active.assignment_status == 'assigned'}
              <form method="post" action="{$ts_assign_action|escape:'html':'UTF-8'}" style="margin-top:.4rem">
                <input type="hidden" name="id_assignment" value="{$row.answer.id_assignment|intval}">
                <button type="submit" name="submitTsApplyAnswer" value="1" class="btn btn-primary btn-sm">{l s='Record this answer on the assignment' d='Modules.Twizasolidarity.Admin'}</button>
              </form>
            {/if}
          </div>
        {/if}

        <form method="post" action="{$ts_assign_action|escape:'html':'UTF-8'}"
              onsubmit="return confirm('{l s='Release this line from its cooperative?' d='Modules.Twizasolidarity.Admin'}');">
          <input type="hidden" name="id_order_detail" value="{$row.id_order_detail|intval}">
          <button type="submit" name="submitTsCancelAssignment" value="1" class="btn btn-outline-secondary btn-sm">
            {l s='Release this line' d='Modules.Twizasolidarity.Admin'}
          </button>
        </form>

      {elseif $row.candidates}
        {* Unassigned, with eligible cooperatives. No option is pre-selected. *}
        <form method="post" action="{$ts_assign_action|escape:'html':'UTF-8'}">
          <input type="hidden" name="id_order_detail" value="{$row.id_order_detail|intval}">

          <div class="form-group">
            <label>{l s='Cooperative and offer' d='Modules.Twizasolidarity.Admin'}</label>
            <select name="ts_offer" class="form-control" required>
              <option value="">{l s='Choose…' d='Modules.Twizasolidarity.Admin'}</option>
              {foreach from=$row.candidates item=c}
                <option value="{$c.id_offer|intval}">
                  {$c.cooperative|escape:'html':'UTF-8'}
                  — {l s='offer' d='Modules.Twizasolidarity.Admin'} #{$c.id_offer|intval}
                  {if $c.lead_max > 0}
                    · {l s='lead time' d='Modules.Twizasolidarity.Admin'}
                    {$c.lead_min|intval}–{$c.lead_max|intval} {l s='days' d='Modules.Twizasolidarity.Admin'}
                  {/if}
                  {if $c.capacity > 0}
                    · {l s='capacity' d='Modules.Twizasolidarity.Admin'} {$c.capacity|intval}
                  {/if}
                  {if $c.declined_on}
                    · {l s='declined this line on %date%' sprintf=['%date%' => $c.declined_on] d='Modules.Twizasolidarity.Admin'}
                  {/if}
                </option>
              {/foreach}
            </select>
            <small class="text-muted">
              {l s='Listed as the eligibility rule returned them. There is no recommended cooperative.' d='Modules.Twizasolidarity.Admin'}
            </small>
          </div>

          <div class="form-group">
            <label>{l s='Quantity' d='Modules.Twizasolidarity.Admin'}</label>
            <input type="number" name="ts_quantity" class="form-control" min="1"
                   max="{$row.quantity|intval}" value="{$row.quantity|intval}" required>
          </div>

          <button type="submit" name="submitTsAssign" value="1" class="btn btn-primary">
            {l s='Assign this line' d='Modules.Twizasolidarity.Admin'}
          </button>
        </form>

      {else}
        <p class="text-muted">
          {l s='No cooperative is currently eligible to supply this product.' d='Modules.Twizasolidarity.Admin'}
        </p>
      {/if}
    </div>
  {/foreach}
  </div>
</div>
