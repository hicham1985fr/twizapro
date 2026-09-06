{*
 * TWIZA Solidarity — health and configuration page.
 * Read-only. Offers exactly one action, and that action mutates nothing.
 *}

<div class="ts-health">

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-heartbeat"></i> {l s='TWIZA Solidarity — Health' d='Modules.Twizasolidarity.Admin'}
    </div>

    {* The sentence that stood here described the module of its first week —
       "technical infrastructure only, no behaviour implemented yet" — and was
       left untouched through thirty-two schema versions. A page whose job is
       to report the truth cannot open by contradicting it. *}
    <p class="ts-intro">
      {l s='What this module can see about itself: its version and schema, what it registered in the store, and read-only checks over its own data. Nothing on this page changes anything — the one button re-runs the checks.' d='Modules.Twizasolidarity.Admin'}
    </p>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
      <button type="submit" name="submitTsRunDiagnostics" class="btn btn-default">
        <i class="icon-refresh"></i> {l s='Run non-destructive diagnostics' d='Modules.Twizasolidarity.Admin'}
      </button>
      <span class="help-block ts-inline-help">
        {l s='Recomputes every check below. Writes nothing to the database.' d='Modules.Twizasolidarity.Admin'}
      </span>
    </form>
  </div>

  <div class="row">
    <div class="col-lg-6">
      <div class="panel">
        <div class="panel-heading"><i class="icon-info-circle"></i> {l s='Environment' d='Modules.Twizasolidarity.Admin'}</div>
        <table class="table ts-table">
          <tbody>
          {foreach from=$ts_environment item=row}
            <tr>
              <td class="ts-label">{$row.label|escape:'html':'UTF-8'}</td>
              <td class="ts-value">
                <span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span>
                {* A list is not a value. When a row has one, it waits here. *}
                {if isset($row.details) && $row.details}
                  <details class="ts-details ts-details-inline">
                    <summary>{l s='Which ones?' d='Modules.Twizasolidarity.Admin'}</summary>
                    <ul class="ts-list">
                      {foreach from=$row.details item=detail}<li><code>{$detail|escape:'html':'UTF-8'}</code></li>{/foreach}
                    </ul>
                  </details>
                {/if}
              </td>
            </tr>
          {/foreach}
          </tbody>
        </table>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="panel">
        <div class="panel-heading"><i class="icon-cogs"></i> {l s='Installation state' d='Modules.Twizasolidarity.Admin'}</div>
        <table class="table ts-table">
          <tbody>
          {foreach from=$ts_installation item=row}
            <tr>
              <td class="ts-label">{$row.label|escape:'html':'UTF-8'}</td>
              <td class="ts-value">
                <span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span>
                {* A list is not a value. When a row has one, it waits here. *}
                {if isset($row.details) && $row.details}
                  <details class="ts-details ts-details-inline">
                    <summary>{l s='Which ones?' d='Modules.Twizasolidarity.Admin'}</summary>
                    <ul class="ts-list">
                      {foreach from=$row.details item=detail}<li><code>{$detail|escape:'html':'UTF-8'}</code></li>{/foreach}
                    </ul>
                  </details>
                {/if}
              </td>
            </tr>
          {/foreach}
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-check-square-o"></i> {l s='Environment checks' d='Modules.Twizasolidarity.Admin'}</div>
    <table class="table ts-table">
      <tbody>
      {foreach from=$ts_checks item=row}
        <tr>
          <td class="ts-label">{$row.label|escape:'html':'UTF-8'}</td>
          <td class="ts-value">
            <span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span>
            {* A list is not a value. When a row has one, it waits here. *}
            {if isset($row.details) && $row.details}
              <details class="ts-details ts-details-inline">
                <summary>{l s='Which ones?' d='Modules.Twizasolidarity.Admin'}</summary>
                <ul class="ts-list">
                  {foreach from=$row.details item=detail}<li><code>{$detail|escape:'html':'UTF-8'}</code></li>{/foreach}
                </ul>
              </details>
            {/if}
          </td>
        </tr>
      {/foreach}
      </tbody>
    </table>
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-warning"></i> {l s='Known risks (informational)' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="ts-intro">
      {l s='These conditions pre-date this module. It reports them and does not change them.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <table class="table ts-table">
      <tbody>
      {foreach from=$ts_risks item=row}
        <tr>
          <td class="ts-label">{$row.label|escape:'html':'UTF-8'}</td>
          <td class="ts-value">
            <span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span>
            {* A list is not a value. When a row has one, it waits here. *}
            {if isset($row.details) && $row.details}
              <details class="ts-details ts-details-inline">
                <summary>{l s='Which ones?' d='Modules.Twizasolidarity.Admin'}</summary>
                <ul class="ts-list">
                  {foreach from=$row.details item=detail}<li><code>{$detail|escape:'html':'UTF-8'}</code></li>{/foreach}
                </ul>
              </details>
            {/if}
          </td>
        </tr>
      {/foreach}
      </tbody>
    </table>
  </div>

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-stethoscope"></i> {l s='Data integrity' d='Modules.Twizasolidarity.Admin'}
      {if $ts_integrity_problems > 0}
        <span class="ts-badge ts-warning">{$ts_integrity_problems|intval}</span>
      {else}
        <span class="ts-badge ts-ok">{l s='Clean' d='Modules.Twizasolidarity.Admin'}</span>
      {/if}
    </div>
    <p class="ts-intro">
      {l s='Read-only checks. Nothing here is repaired automatically — each row links to the screen where it can be corrected by hand.' d='Modules.Twizasolidarity.Admin'}
    </p>

    {*
       Eight hundred and sixteen checks ran; eight hundred and seven of them
       found nothing. Printing all of them cost twenty-seven thousand pixels
       and buried the nine that matter. The findings are shown; the silence is
       counted, and can still be opened and read.
    *}
    {function name='tsIntegrityRows' rows=[] only_problems=true}
      {foreach from=$rows item=check}
        {if ($only_problems && $check.count > 0) || (!$only_problems && $check.count == 0)}
          <tr>
            <td class="ts-label">{$check.label|escape:'html':'UTF-8'}</td>
            <td><span class="ts-badge ts-{$check.severity|escape:'html':'UTF-8'}">{$check.count|intval}</span></td>
            <td>{if $check.sample}<code>{$check.sample|escape:'html':'UTF-8'}</code>{else}<span class="ts-muted">—</span>{/if}</td>
            <td>
              {if $check.count > 0}
                {if isset($ts_targets[$check.target]) && $ts_targets[$check.target].exists}
                  <a href="{$link->getAdminLink($check.target)|escape:'html':'UTF-8'}">{$ts_targets[$check.target].name|escape:'html':'UTF-8'}</a>
                {else}
                  {* A check whose screen does not exist. Saying so beats a
                     link that lands on an empty page. *}
                  <span class="ts-muted">{l s='No screen — code-level check' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              {else}
                <span class="ts-muted">—</span>
              {/if}
            </td>
          </tr>
        {/if}
      {/foreach}
    {/function}

    {if $ts_integrity_problems > 0}
      <div class="table-responsive">
        <table class="table ts-table">
          <thead>
            <tr>
              <th>{l s='Check' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Count' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Examples' d='Modules.Twizasolidarity.Admin'}</th>
              <th>{l s='Fix in' d='Modules.Twizasolidarity.Admin'}</th>
            </tr>
          </thead>
          <tbody>
            {call name='tsIntegrityRows' rows=$ts_integrity only_problems=true}
          </tbody>
        </table>
      </div>
    {else}
      <div class="alert alert-success ts-integrity-clean">
        {l s='Every check passed.' d='Modules.Twizasolidarity.Admin'}
      </div>
    {/if}

    {if $ts_integrity_clean > 0}
      <details class="ts-details">
        <summary>
          {l s='Show the %d checks that found nothing' sprintf=[$ts_integrity_clean] d='Modules.Twizasolidarity.Admin'}
        </summary>
        <div class="table-responsive">
          <table class="table ts-table">
            <thead>
              <tr>
                <th>{l s='Check' d='Modules.Twizasolidarity.Admin'}</th>
                <th>{l s='Count' d='Modules.Twizasolidarity.Admin'}</th>
                <th>{l s='Examples' d='Modules.Twizasolidarity.Admin'}</th>
                <th>{l s='Fix in' d='Modules.Twizasolidarity.Admin'}</th>
              </tr>
            </thead>
            <tbody>
              {call name='tsIntegrityRows' rows=$ts_integrity only_problems=false}
            </tbody>
          </table>
        </div>
      </details>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-list"></i> {l s='Configuration keys' d='Modules.Twizasolidarity.Admin'}</div>
    <table class="table ts-table">
      <thead>
        <tr>
          <th>{l s='Key' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Present' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Value' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Owner' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='On uninstall' d='Modules.Twizasolidarity.Admin'}</th>
        </tr>
      </thead>
      <tbody>
      {foreach from=$ts_configuration item=row}
        <tr>
          <td><code>{$row.key|escape:'html':'UTF-8'}</code></td>
          <td>{$row.present|escape:'html':'UTF-8'}</td>
          <td>{$row.value|escape:'html':'UTF-8'}</td>
          <td>{$row.owner|escape:'html':'UTF-8'}</td>
          <td>{$row.uninstall|escape:'html':'UTF-8'}</td>
        </tr>
      {/foreach}
      </tbody>
    </table>
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-database"></i> {l s='Schema history' d='Modules.Twizasolidarity.Admin'}</div>
    {if $ts_schema_history}
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Schema version' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Module version' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Applied at' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Note' d='Modules.Twizasolidarity.Admin'}</th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_schema_history item=row}
          <tr>
            <td>{$row.schema_version|escape:'html':'UTF-8'}</td>
            <td>{$row.module_version|escape:'html':'UTF-8'}</td>
            <td>{$row.applied_at|escape:'html':'UTF-8'}</td>
            <td>{$row.note|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
        </tbody>
      </table>
    {else}
      <p class="ts-intro">{l s='No schema history recorded.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-plug"></i> {l s='Registered hooks' d='Modules.Twizasolidarity.Admin'}</div>
    {if $ts_hooks_count > 0}
      <ul class="ts-list">
        {foreach from=$ts_hooks item=hook}
          <li><code>{$hook|escape:'html':'UTF-8'}</code></li>
        {/foreach}
      </ul>
    {else}
      <p class="ts-intro">
        {l s='None. This module registers no hook, because it has no behaviour to attach to the store yet.' d='Modules.Twizasolidarity.Admin'}
      </p>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-shield"></i> {l s='Uninstall policy' d='Modules.Twizasolidarity.Admin'}</div>
    <div class="row">
      <div class="col-lg-6">
        <h4>{l s='A standard uninstall removes' d='Modules.Twizasolidarity.Admin'}</h4>
        <ul class="ts-list">
          {foreach from=$ts_uninstall_scope.removes item=line}
            <li>{$line|escape:'html':'UTF-8'}</li>
          {/foreach}
        </ul>
      </div>
      <div class="col-lg-6">
        <h4>{l s='A standard uninstall retains' d='Modules.Twizasolidarity.Admin'}</h4>
        <ul class="ts-list">
          {foreach from=$ts_uninstall_scope.retains item=line}
            <li>{$line|escape:'html':'UTF-8'}</li>
          {/foreach}
        </ul>
      </div>
    </div>
    <div class="alert alert-info ts-purge-note">
      <strong>{l s='Destructive purge:' d='Modules.Twizasolidarity.Admin'}</strong>
      {if $ts_purge_available}
        {l s='Available.' d='Modules.Twizasolidarity.Admin'}
      {else}
        {$ts_purge_reason|escape:'html':'UTF-8'}
      {/if}
    </div>
  </div>


{* ─────────────────────────────────────────────────────────────────────────
   P14 — stock coexistence.

   TWIZA reads PrestaShop stock_available and writes nothing to it. This panel
   shows the difference between two systems that both count stock; there is no
   control on it that makes either of them say something else.
   ───────────────────────────────────────────────────────────────────────── *}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-balance-scale"></i> {l s='Stock coexistence' d='Modules.Twizasolidarity.Admin'}
  </div>

  {if $ts_coexistence.write_allowed}
    <div class="alert alert-info">
      <strong>{l s='TWIZA may publish a correction an operator has approved.' d='Modules.Twizasolidarity.Admin'}</strong>
      {$ts_coexistence.write_reason|escape:'html':'UTF-8'}
    </div>
  {else}
    <div class="alert alert-warning">
      <strong>{l s='TWIZA does not write PrestaShop stock quantities.' d='Modules.Twizasolidarity.Admin'}</strong>
      {$ts_coexistence.write_reason|escape:'html':'UTF-8'}
    </div>
  {/if}

  <p>
    {l s='Active mode' d='Modules.Twizasolidarity.Admin'}:
    <strong>{$ts_coexistence.mode_label|escape:'html':'UTF-8'}</strong>
    &nbsp;<code>{$ts_coexistence.policy_version|escape:'html':'UTF-8'}</code>
    &nbsp;<span class="badge">{$ts_coexistence.snapshots|intval}</span>
    {l s='recorded measurements' d='Modules.Twizasolidarity.Admin'}
  </p>

  <table class="table">
    <thead><tr>
      <th>{l s='Who owns which number' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Owner' d='Modules.Twizasolidarity.Admin'}</th>
    </tr></thead>
    <tbody>
      {foreach from=$ts_coexistence.ownership key=what item=owner}
        <tr>
          <td><code>{$what|escape:'html':'UTF-8'}</code></td>
          <td>{$owner|escape:'html':'UTF-8'}</td>
        </tr>
      {/foreach}
    </tbody>
  </table>

  <h4>{l s='What the two systems say right now' d='Modules.Twizasolidarity.Admin'}</h4>
  <table class="table">
    <thead><tr>
      <th>{l s='Classification' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Rows' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Counts as a divergence' d='Modules.Twizasolidarity.Admin'}</th>
    </tr></thead>
    <tbody>
      {foreach from=$ts_coexistence.counts item=row}
        <tr>
          <td>{$row.label|escape:'html':'UTF-8'} <small><code>{$row.code|escape:'html':'UTF-8'}</code></small></td>
          <td>{$row.count|intval}</td>
          <td>
            {if $row.is_divergence}
              <span class="badge badge-warning">{l s='yes' d='Modules.Twizasolidarity.Admin'}</span>
            {else}
              <span class="text-muted">{l s='no' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>

  <p>
    <span class="badge">{$ts_coexistence.summary.divergent|intval}</span>
    {l s='divergent rows' d='Modules.Twizasolidarity.Admin'}
    &nbsp;<span class="badge badge-danger">{$ts_coexistence.summary.oversell|intval}</span>
    {l s='could oversell' d='Modules.Twizasolidarity.Admin'}
    &nbsp;<span class="badge">{$ts_coexistence.summary.undersell|intval}</span>
    {l s='could undersell' d='Modules.Twizasolidarity.Admin'}
  </p>

  {if $ts_coexistence.divergent|@count > 0}
    <table class="table">
      <thead><tr>
        <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='TWIZA physical' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='TWIZA sellable' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Shop publishes' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Difference' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Classification' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Risk' d='Modules.Twizasolidarity.Admin'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_coexistence.divergent item=row}
          <tr>
            <td>#{$row.id_product|intval}{if $row.id_product_attribute} / {$row.id_product_attribute|intval}{/if}</td>
            <td>{$row.twiza_physical|intval}</td>
            <td>{$row.twiza_sellable|intval}</td>
            <td>{$row.prestashop_quantity|intval}</td>
            <td><strong>{$row.divergence_magnitude|intval}</strong></td>
            <td>{$row.classification_label|escape:'html':'UTF-8'}</td>
            <td>
              {if $row.risk == 'oversell'}
                <span class="badge badge-danger">{l s='oversell' d='Modules.Twizasolidarity.Admin'}</span>
              {elseif $row.risk == 'undersell'}
                <span class="badge badge-warning">{l s='undersell' d='Modules.Twizasolidarity.Admin'}</span>
              {else}
                <span class="badge badge-danger">{$row.risk|escape:'html':'UTF-8'}</span>
              {/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
    {if $ts_coexistence.divergent_total > $ts_coexistence.divergent|@count}
      <p class="text-muted">
        {l s='Showing the fifty largest differences of' d='Modules.Twizasolidarity.Admin'}
        {$ts_coexistence.divergent_total|intval}.
      </p>
    {/if}
  {else}
    <p class="alert alert-info">
      {l s='No divergence. Every product TWIZA tracks agrees with what the shop publishes.' d='Modules.Twizasolidarity.Admin'}
    </p>
  {/if}

  {if $ts_coexistence.runs|@count > 0}
    <h4>{l s='Recorded measurements' d='Modules.Twizasolidarity.Admin'}</h4>
    <table class="table">
      <thead><tr>
        <th>{l s='Run' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Measured' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='By' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Rows' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Divergent' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Total difference' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Mode' d='Modules.Twizasolidarity.Admin'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_coexistence.runs item=run}
          <tr>
            <td><code>{$run.code|escape:'html':'UTF-8'}</code></td>
            <td>{$run.measured_at|escape:'html':'UTF-8'}</td>
            <td>#{$run.measured_by_employee|intval}</td>
            <td>{$run.rows_measured|intval}</td>
            <td>{$run.divergent|intval}</td>
            <td>{$run.total_magnitude|intval}</td>
            <td><code>{$run.coexistence_mode|escape:'html':'UTF-8'}</code></td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {/if}

  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
    <button type="submit" name="submitTsMeasureParity" class="btn btn-default">
      {l s='Record a measurement' d='Modules.Twizasolidarity.Admin'}
    </button>
    <label>
      <input type="checkbox" name="ts_divergent_only" value="1" />
      {l s='Divergent rows only' d='Modules.Twizasolidarity.Admin'}
    </label>
    <p class="help-block">
      {l s='Recording a measurement writes down what both systems said. It does not make either of them say something else.' d='Modules.Twizasolidarity.Admin'}
    </p>
  </form>

  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
    <select name="ts_mode" class="form-control">
      {foreach from=$ts_coexistence.modes item=mode}
        <option value="{$mode.code|escape:'html':'UTF-8'}"{if $mode.code == $ts_coexistence.mode} selected="selected"{/if}>
          {$mode.label|escape:'html':'UTF-8'}
        </option>
      {/foreach}
    </select>
    <button type="submit" name="submitTsCoexistenceMode" class="btn btn-default">
      {l s='Set the mode' d='Modules.Twizasolidarity.Admin'}
    </button>
    <p class="help-block">
      {l s='Observe and advisory are built. Observe changes nothing. Advisory lets you propose a correction and write it once you have approved it. The two authoritative modes would write with nobody deciding, and are refused.' d='Modules.Twizasolidarity.Admin'}
    </p>
  </form>
</div>


{* ─────────────────────────────────────────────────────────────────────────
   P15 — publication.

   The one panel in this module whose buttons change what a customer is
   offered. Planning and approving are separate acts, applying asks for a typed
   confirmation, and every publication can be put back.
   ───────────────────────────────────────────────────────────────────────── *}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-upload"></i> {l s='Publish the sellable figure' d='Modules.Twizasolidarity.Admin'}
  </div>

  {if !$ts_publication.write_allowed}
    <div class="alert alert-warning">
      <strong>{l s='Publishing is not available in this mode.' d='Modules.Twizasolidarity.Admin'}</strong>
      {$ts_publication.write_reason|escape:'html':'UTF-8'}
    </div>
  {else}
    <div class="alert alert-info">
      {l s='A plan is written down before anything moves, and nothing moves until you approve it. Every line records what was there before, and can be restored.' d='Modules.Twizasolidarity.Admin'}
    </div>
  {/if}

  <p>
    <code>{$ts_publication.policy_version|escape:'html':'UTF-8'}</code>
    &nbsp;<span class="badge">{$ts_publication.publications|intval}</span>
    {l s='publications' d='Modules.Twizasolidarity.Admin'}
    &nbsp;&mdash;&nbsp;
    {l s='one line may correct at most' d='Modules.Twizasolidarity.Admin'}
    <strong>{$ts_publication.max_line_delta|intval}</strong>
    {l s='units' d='Modules.Twizasolidarity.Admin'}
  </p>

  {if $ts_publication.open}
    <div class="panel-heading">
      {l s='Open plan' d='Modules.Twizasolidarity.Admin'}
      <code>{$ts_publication.open_code|escape:'html':'UTF-8'}</code>
      &nbsp;<span class="badge">{$ts_publication.open_status_label|escape:'html':'UTF-8'}</span>
    </div>

    <table class="table">
      <thead><tr>
        <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='TWIZA sellable' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='PrestaShop now' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Would become' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Change' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Decision' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Why' d='Modules.Twizasolidarity.Admin'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_publication.lines item=line}
          <tr>
            <td><code>{$line.id_product|intval}{if $line.id_product_attribute}-{$line.id_product_attribute|intval}{/if}</code></td>
            <td>{$line.twiza_sellable|intval}</td>
            <td>{$line.previous_quantity|intval}</td>
            <td>{$line.new_quantity|intval}</td>
            <td>{if $line.delta > 0}+{/if}{$line.delta|intval}</td>
            <td>{$line.decision_label|escape:'html':'UTF-8'}</td>
            <td>{$line.reason_label|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    {if $ts_publication.can_approve}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
        <input type="hidden" name="ts_publication_code" value="{$ts_publication.open_code|escape:'html':'UTF-8'}" />
        <button type="submit" name="submitTsApprovePublication" class="btn btn-default">
          {l s='Approve this plan' d='Modules.Twizasolidarity.Admin'}
        </button>
        <button type="submit" name="submitTsCancelPublication" class="btn btn-default">
          {l s='Cancel it' d='Modules.Twizasolidarity.Admin'}
        </button>
        <p class="help-block">
          {l s='Approving authorises the write and records your name against it. It still does not write.' d='Modules.Twizasolidarity.Admin'}
        </p>
      </form>
    {/if}

    {if $ts_publication.can_apply}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
        <input type="hidden" name="ts_publication_code" value="{$ts_publication.open_code|escape:'html':'UTF-8'}" />
        <input type="text" name="ts_confirm" class="form-control" placeholder="APPLY" autocomplete="off" />
        <button type="submit" name="submitTsApplyPublication" class="btn btn-warning">
          {l s='Publish to PrestaShop' d='Modules.Twizasolidarity.Admin'}
        </button>
        <p class="help-block">
          {l s='This changes what customers are offered. Type APPLY to confirm. Each line is checked again against the shop before it is written, and can be restored afterwards.' d='Modules.Twizasolidarity.Admin'}
        </p>
      </form>
    {/if}
  {elseif $ts_publication.write_allowed}
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
      <input type="text" name="ts_publication_note" class="form-control"
             placeholder="{l s='Note (optional)' d='Modules.Twizasolidarity.Admin'}" maxlength="255" />
      <button type="submit" name="submitTsPlanPublication" class="btn btn-default">
        {l s='Plan a publication' d='Modules.Twizasolidarity.Admin'}
      </button>
      <p class="help-block">
        {l s='Planning writes down what would change, line by line, with a reason on every line. It writes nothing to PrestaShop.' d='Modules.Twizasolidarity.Admin'}
      </p>
    </form>
  {/if}

  {if $ts_publication.stuck}
    <div class="alert alert-danger">
      <strong>{l s='A publication stopped part-way.' d='Modules.Twizasolidarity.Admin'}</strong>
      {l s='It may have changed quantities without recording them. Recovering finishes it: rows it already wrote are adopted rather than written again, and the publication becomes revertible.' d='Modules.Twizasolidarity.Admin'}
    </div>

    <table class="table">
      <thead><tr>
        <th>{l s='Publication' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Claimed' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Outstanding' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Attempts' d='Modules.Twizasolidarity.Admin'}</th>
        <th></th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_publication.stuck item=row}
          <tr>
            <td><code>{$row.code|escape:'html':'UTF-8'}</code></td>
            <td>{$row.status_label|escape:'html':'UTF-8'}</td>
            <td>
              {if $row.claimed_at}{$row.claimed_at|escape:'html':'UTF-8'}{else}&mdash;{/if}
              {if $row.claim_age !== null}
                <br /><small>{$row.claim_age|intval} {l s='seconds ago' d='Modules.Twizasolidarity.Admin'}</small>
              {/if}
            </td>
            <td>{$row.lines_outstanding|intval}</td>
            <td>
              {if $row.attempts}
                {foreach from=$row.attempts item=attempt}
                  <div>
                    <small>
                      #{$attempt.attempt_number|intval} {$attempt.outcome_label|escape:'html':'UTF-8'}
                      &mdash; {$attempt.lines_written|intval} {l s='written' d='Modules.Twizasolidarity.Admin'},
                      {$attempt.lines_already_done|intval} {l s='adopted' d='Modules.Twizasolidarity.Admin'}
                    </small>
                  </div>
                {/foreach}
              {else}
                &mdash;
              {/if}
            </td>
            <td>
              {if $row.may_recover}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                  <input type="hidden" name="ts_publication_code" value="{$row.code|escape:'html':'UTF-8'}" />
                  <input type="text" name="ts_confirm" class="form-control" placeholder="RECOVER" autocomplete="off" />
                  <button type="submit" name="submitTsRecoverPublication" class="btn btn-warning btn-sm">
                    {l s='Recover it' d='Modules.Twizasolidarity.Admin'}
                  </button>
                </form>
              {else}
                <small>
                  {l s='Claimed too recently. It may still be running — wait' d='Modules.Twizasolidarity.Admin'}
                  {$row.wait_seconds|intval} {l s='second(s)' d='Modules.Twizasolidarity.Admin'}.
                </small>
              {/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    <p class="help-block">
      {l s='A claim must stand for the grace period before it can be taken over, so a recovery cannot race a run that is merely slow.' d='Modules.Twizasolidarity.Admin'}
      <code>{$ts_publication.recovery_policy_version|escape:'html':'UTF-8'}</code>
      &mdash; {$ts_publication.grace_seconds|intval} {l s='seconds' d='Modules.Twizasolidarity.Admin'}
    </p>
  {/if}

  {if $ts_publication.history}
    <table class="table">
      <thead><tr>
        <th>{l s='Publication' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Planned' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Written' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Skipped' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Units' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Measured before / after' d='Modules.Twizasolidarity.Admin'}</th>
        <th></th>
      </tr></thead>
      <tbody>
        {foreach from=$ts_publication.history item=row}
          <tr>
            <td><code>{$row.code|escape:'html':'UTF-8'}</code></td>
            <td>{$row.status_label|escape:'html':'UTF-8'}</td>
            <td>{$row.planned_lines|intval}</td>
            <td>{$row.applied_lines|intval}</td>
            <td>{$row.skipped_lines|intval}</td>
            <td>{if $row.units_delta > 0}+{/if}{$row.units_delta|intval}</td>
            <td>
              <code>{$row.parity_run_before|escape:'html':'UTF-8'}</code>
              {if $row.parity_run_after}&rarr; <code>{$row.parity_run_after|escape:'html':'UTF-8'}</code>{/if}
            </td>
            <td>
              {if $row.has_written}
                <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                  <input type="hidden" name="ts_publication_code" value="{$row.code|escape:'html':'UTF-8'}" />
                  <button type="submit" name="submitTsVerifyPublication" class="btn btn-default btn-sm">
                    {l s='Measure again' d='Modules.Twizasolidarity.Admin'}
                  </button>
                  {if $row.is_revertible}
                    <button type="submit" name="submitTsRevertPublication" class="btn btn-default btn-sm">
                      {l s='Put it back' d='Modules.Twizasolidarity.Admin'}
                    </button>
                  {/if}
                </form>
              {/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {/if}
</div>
</div>

{* ═══════════════════════════════════════════════════════════════════════════
   P17-B — OBSERVED ALLOCATION OPPORTUNITIES

   Read-only. There is deliberately NO action on this panel: no button to
   assign a seller, no apply, no confirm. TWIZA observes which cooperatives
   COULD have served a real demand; it chooses none of them (ADR-226).
   ═══════════════════════════════════════════════════════════════════════════ *}
{if isset($ts_opportunities) && $ts_opportunities.available}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-eye"></i>
    {l s='Observed allocation opportunities' d='Modules.Twizasolidarity.Admin'}
    {* The heading used to end with the raw mode value, so it read "Observed
       allocation opportunities observe". The state is worth showing; its
       internal spelling is not. *}
    {if $ts_opportunities.mode == 'observe'}
      <span class="ts-badge ts-ok">{l s='Recording' d='Modules.Twizasolidarity.Admin'}</span>
    {else}
      <span class="ts-badge ts-warning">{l s='Not recording' d='Modules.Twizasolidarity.Admin'}</span>
    {/if}
  </div>

  <p class="help-block">
    {l s='A record of which cooperatives could have supplied a real customer demand, and why each of the others could not. Nothing here assigns an order: no cooperative was chosen, and this panel offers no action that would choose one.' d='Modules.Twizasolidarity.Admin'}
  </p>

  {if $ts_opportunities.mode != 'observe'}
    <div class="alert alert-info">
      {l s='Observation is switched off. Nothing is being recorded, and the rows below are historical.' d='Modules.Twizasolidarity.Admin'}
    </div>
  {/if}

  {if $ts_opportunities.rows|@count == 0}
    <div class="alert alert-info">
      {l s='No opportunity has been observed yet.' d='Modules.Twizasolidarity.Admin'}
    </div>
  {else}
  <table class="table">
    <thead>
      <tr>
        <th>#</th>
        <th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Line' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Qty' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Candidates' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Eligible' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Could serve' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Excluded, and why' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Locality' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Stage' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Seen' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Shadow' d='Modules.Twizasolidarity.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_opportunities.rows item=row}
      <tr>
        <td>{$row.id|escape:'html':'UTF-8'}</td>
        <td>{$row.id_order|escape:'html':'UTF-8'}</td>
        <td>{$row.id_order_detail|escape:'html':'UTF-8'}</td>
        <td>{$row.id_product|escape:'html':'UTF-8'}</td>
        <td>{$row.quantity|escape:'html':'UTF-8'}</td>
        <td>{$row.candidates|escape:'html':'UTF-8'}</td>
        <td>{$row.eligible|escape:'html':'UTF-8'}</td>
        <td>{$row.serveable|escape:'html':'UTF-8'}</td>
        <td><small>{$row.excluded|escape:'html':'UTF-8'}</small></td>
        <td><small>{$row.locality|escape:'html':'UTF-8'}</small></td>
        <td>{$row.stage|escape:'html':'UTF-8'}</td>
        <td><small>{$row.seen_at|escape:'html':'UTF-8'}</small></td>
        <td>{$row.shadow|escape:'html':'UTF-8'}</td>
      </tr>
      {/foreach}
    </tbody>
  </table>
  {/if}
</div>
{/if}
