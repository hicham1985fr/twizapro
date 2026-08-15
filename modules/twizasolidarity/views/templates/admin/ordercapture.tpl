{*
 * TWIZA Solidarity — recording why an order ended, on the order page.
 *
 * The operator is recording FACTS, not penalising anybody. There is no scoring
 * language here, no seller selector, and the responsible party is shown as
 * derived rather than offered as a choice.
 *}

<div class="card mt-2 ts-capture">
  <div class="card-header">
    <h3 class="card-header-title">
      {l s='Cancellation evidence' d='Modules.Twizasolidarity.Admin'}
    </h3>
  </div>

  <div class="card-body">
  {foreach from=$ts_capture_events item=e}
    <div class="ts-capture-event mb-3">

      <p>
        <strong>{if isset($ts_capture_state_names[$e.id_order_state])}{$ts_capture_state_names[$e.id_order_state]|escape:'html':'UTF-8'}{else}{$e.id_order_state|intval}{/if}</strong>
        <span class="text-muted">— {$e.date_add|escape:'html':'UTF-8'}</span>
      </p>

      {if $e.decision}
        {* Already explained. The three facts are shown APART, never merged
           into a sentence like "seller cancelled because unavailable". *}
        <table class="table">
          <tr>
            <th style="width:30%">{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
            <td><code>{$e.decision.reason_code|escape:'html':'UTF-8'}</code></td>
          </tr>
          <tr>
            <th>{l s='Responsible party' d='Modules.Twizasolidarity.Admin'}</th>
            <td>
              {if $e.decision.responsible_party == 'not_applicable'}
                <span class="badge badge-success">{l s='no party answerable' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $e.decision.responsible_party == 'undetermined'}
                <span class="badge badge-info">{l s='not recorded' d='Modules.Twizasolidarity.Admin'}</span>
              {else}
                <code>{$e.decision.responsible_party|escape:'html':'UTF-8'}</code>
              {/if}
              <small class="text-muted">({l s='derived' d='Modules.Twizasolidarity.Admin'})</small>
            </td>
          </tr>
          <tr>
            <th>{l s='Evidence' d='Modules.Twizasolidarity.Admin'}</th>
            <td>{$e.decision.evidence_kind|escape:'html':'UTF-8'}</td>
          </tr>
          {if $e.decision.note}
          <tr>
            <th>{l s='Note' d='Modules.Twizasolidarity.Admin'}</th>
            <td>{$e.decision.note|escape:'html':'UTF-8'}</td>
          </tr>
          {/if}
          <tr>
            <th>{l s='Recorded at' d='Modules.Twizasolidarity.Admin'}</th>
            <td>{$e.decision.recorded_at|escape:'html':'UTF-8'}</td>
          </tr>
        </table>

      {elseif $e.needs_evidence}
        {* The one write this module offers. No id_employee field exists: the
           actor comes from the session, and a posted one would be an
           assertion rather than an identity. *}
        <p>{l s='This transition needs a structured reason.' d='Modules.Twizasolidarity.Admin'}</p>

        <form method="post" action="{$ts_capture_action|escape:'html':'UTF-8'}">
          <input type="hidden" name="id_order_history" value="{$e.id_order_history|intval}">

          <div class="form-group">
            <label>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</label>
            <select name="ts_reason" class="form-control" required>
              <option value="">{l s='Choose…' d='Modules.Twizasolidarity.Admin'}</option>
              {foreach from=$ts_capture_reasons item=r}
                <option value="{$r.code|escape:'html':'UTF-8'}">{$r.label|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>

          <div class="form-group">
            <label>{l s='How was this established?' d='Modules.Twizasolidarity.Admin'}</label>
            <select name="ts_evidence_kind" class="form-control" required>
              <option value="">{l s='Choose…' d='Modules.Twizasolidarity.Admin'}</option>
              {foreach from=$ts_capture_kinds item=k}
                <option value="{$k.code|escape:'html':'UTF-8'}">{$k.label|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>

          <div class="form-group">
            <label>{l s='Note' d='Modules.Twizasolidarity.Admin'}</label>
            <textarea name="ts_note" class="form-control" rows="2"></textarea>
            <small class="text-muted">
              {l s='Required only when the reason is "Autre". A note never decides who is responsible.' d='Modules.Twizasolidarity.Admin'}
            </small>
          </div>

          <p class="text-muted">
            {l s='The responsible party is derived from the evidence, not chosen here.' d='Modules.Twizasolidarity.Admin'}
          </p>

          <button type="submit" name="submitTsCaptureEvidence" value="1" class="btn btn-primary">
            {l s='Record evidence' d='Modules.Twizasolidarity.Admin'}
          </button>
        </form>

      {else}
        {* Governed state, but before capture was switched on. Grandfathered on
           purpose: nobody could have recorded a reason at the time, and asking
           now would produce a recollection rather than evidence. *}
        <p class="text-muted">
          {l s='This cancellation predates structured evidence capture; no reason is expected.' d='Modules.Twizasolidarity.Admin'}
        </p>
      {/if}
    </div>
  {/foreach}
  </div>
</div>
