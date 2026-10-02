{*
 * TWIZA Solidarity — how this store's order states are being read.
 * READ-ONLY: no form, no action, no button that changes anything.
 * Settling an unsettled meaning is an owner decision that arrives as a new
 * mapping version in code, not as an edit made in a screen.
 *}

<div class="ts-admin ts-outcomes">

  <div class="panel">
    <div class="panel-heading"><i class="icon-check-square-o"></i> {l s='Order outcomes' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="ts-intro">
      {l s='An order status says what happened. It does not say who caused it. This screen shows how each of this store\'s order states is currently read, and which readings still need your decision. Nothing here can be edited: changing what a state means is a governance decision, recorded as a new mapping version.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <p>
      <code>{$ts_map_version|escape:'html':'UTF-8'}</code>
      &nbsp;·&nbsp;
      <code>{$ts_observer_version|escape:'html':'UTF-8'}</code>
    </p>
  </div>

  {* ───────────────── What the store looks like through the mapping ──── *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-bar-chart"></i> {l s='The store, read through this mapping' d='Modules.Twizasolidarity.Admin'}</div>

    <div class="row">
      <div class="col-lg-3">
        <p><strong>{$ts_analysis.orders|intval}</strong> {l s='orders' d='Modules.Twizasolidarity.Admin'}</p>
        <p><strong>{$ts_analysis.events|intval}</strong> {l s='history events read' d='Modules.Twizasolidarity.Admin'}</p>
      </div>
      <div class="col-lg-4">
        <p>
          <strong>{$ts_analysis.orders_fully_settled|intval}</strong>
          {l s='orders whose every state is settled' d='Modules.Twizasolidarity.Admin'}
        </p>
        <p class="ts-note-warn">
          <strong>{$ts_analysis.orders_awaiting_owner|intval}</strong>
          {l s='orders touching a state you have still to settle' d='Modules.Twizasolidarity.Admin'}
        </p>
      </div>
      <div class="col-lg-5">
        <p>
          <strong>{$ts_logged_rows|intval}</strong>
          {l s='facts recorded in the outcome log' d='Modules.Twizasolidarity.Admin'}
        </p>
        {if $ts_log_versions|@count > 1}
          <p class="ts-note-warn">
            {l s='The log carries more than one mapping version:' d='Modules.Twizasolidarity.Admin'}
            {foreach from=$ts_log_versions item=v}<code>{$v|escape:'html':'UTF-8'}</code> {/foreach}
          </p>
        {/if}
      </div>
    </div>

    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Outcome' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Events' d='Modules.Twizasolidarity.Admin'}</th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_by_outcome key=outcome item=n}
          <tr>
            <td>{$ts_outcome_labels[$outcome]|default:$outcome|escape:'html':'UTF-8'}</td>
            <td>{$n|intval}</td>
          </tr>
        {/foreach}
        </tbody>
      </table>
    </div>
  </div>

  {* ─────────────────────── The mapping, state by state ──────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-list"></i> {l s='Every order state and how it is read' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_states|@count}</span>
    </div>

    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='ID' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='State' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Events' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Read as' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Attributed to' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Outcome status' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Why' d='Modules.Twizasolidarity.Admin'}</th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_states item=s}
          <tr{if $s.awaits_owner} class="ts-row-warn"{/if}>
            <td><code>{$s.id|intval}</code></td>
            <td>
              {$s.live_name|escape:'html':'UTF-8'}
              {if $s.drifted}
                <br><span class="ts-badge ts-warning">{l s='renamed since mapping' d='Modules.Twizasolidarity.Admin'}</span>
                <br><small><code>{$s.mapped_name|escape:'html':'UTF-8'}</code></small>
              {/if}
            </td>
            <td>{$s.events|intval}</td>
            {* The stored word was the only thing in the column an operator
               reads first. It stays — a support question quotes it — but
               underneath the name. *}
            <td>
              {if isset($ts_outcome_labels[$s.outcome])}
                {$ts_outcome_labels[$s.outcome]|escape:'html':'UTF-8'}<br>
              {/if}
              <small class="ts-muted"><code>{$s.outcome|escape:'html':'UTF-8'}</code></small>
            </td>
            <td>
              {* Neutral by design. "Undetermined" must not read as "one of the
                 parties did it and we have not worked out which": for six of
                 the seven activated states the reason is simply not written
                 down anywhere in this shop. *}
              {if $s.asserts_nobody}
                <span class="ts-badge ts-ok">{l s='no party answerable' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $s.party_not_recorded}
                <span class="ts-badge ts-info">{l s='not recorded' d='Modules.Twizasolidarity.Admin'}</span>
              {else}
                <code>{$s.attribution|escape:'html':'UTF-8'}</code>
              {/if}
              <br><small class="ts-muted">
                {if isset($ts_evidence_labels[$s.attribution_evidence])}
                  {$ts_evidence_labels[$s.attribution_evidence]|escape:'html':'UTF-8'}
                {else}
                  {l s='evidence' d='Modules.Twizasolidarity.Admin'}: {$s.attribution_evidence|escape:'html':'UTF-8'}
                {/if}
              </small>
            </td>
            <td>
              {if $s.confidence == 'safe'}
                <span class="ts-badge ts-ok">{l s='settled' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $s.confidence == 'review_required'}
                <span class="ts-badge ts-warning">{l s='needs your decision' d='Modules.Twizasolidarity.Admin'}</span>
              {else}
                <span class="ts-badge ts-info">{l s='no usable meaning' d='Modules.Twizasolidarity.Admin'}</span>
              {/if}
            </td>
            {* The reasoning behind each mapping, which is the evidence for a
               decision and not a caption: thirty-one of them, some several
               lines long, made every row of this table a paragraph. It is
               kept in full, one click away. *}
            <td class="ts-why">
              {if $s.evidence}
                <details class="ts-details">
                  <summary>{l s='Why' d='Modules.Twizasolidarity.Admin'}</summary>
                  <small>{$s.evidence|escape:'html':'UTF-8'}</small>
                </details>
              {else}
                <span class="ts-muted">—</span>
              {/if}
            </td>
          </tr>
        {/foreach}
        </tbody>
      </table>
    </div>
  </div>

  {* ─────────────────────────── What is outstanding ──────────────────── *}
  {if $ts_awaiting|@count}
  <div class="panel">
    <div class="panel-heading"><i class="icon-warning"></i> {l s='Waiting on you' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_awaiting|@count}</span></div>
    <p>
      {l s='These states are certainly cancellations, refunds or payments, and the record does not say which party they belong to. Until you decide, every outcome derived from them is stored as undetermined — never guessed, and never counted against a seller.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <p>
      {foreach from=$ts_awaiting item=state}
        <span class="ts-badge ts-warning">
          {if $state.name}{$state.name|escape:'html':'UTF-8'}{else}{l s='state' d='Modules.Twizasolidarity.Admin'}{/if}
          <small><code>#{$state.id|intval}</code></small>
        </span>
      {/foreach}
    </p>
  </div>
  {/if}

</div>
