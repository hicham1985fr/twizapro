{*
 * TWIZA Solidarity — health and configuration page.
 * Read-only. Offers exactly one action, and that action mutates nothing.
 *}

<div class="ts-health">

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-heartbeat"></i> {l s='TWIZA Solidarity — Health' d='Modules.Twizasolidarity.Admin'}
    </div>

    <p class="ts-intro">
      {l s='This module currently provides technical infrastructure only: lifecycle, schema versioning, this page and diagnostics. No cooperative, sales point, stock or order behaviour is implemented yet.' d='Modules.Twizasolidarity.Admin'}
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
              <td class="ts-value"><span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span></td>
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
              <td class="ts-value"><span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span></td>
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
          <td class="ts-value"><span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span></td>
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
          <td class="ts-value"><span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span></td>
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
        {foreach from=$ts_integrity item=check}
          <tr>
            <td class="ts-label">{$check.label|escape:'html':'UTF-8'}</td>
            <td><span class="ts-badge ts-{$check.severity|escape:'html':'UTF-8'}">{$check.count|intval}</span></td>
            <td>{if $check.sample}<code>{$check.sample|escape:'html':'UTF-8'}</code>{else}<span class="ts-muted">—</span>{/if}</td>
            <td>
              {if $check.count > 0}
                <a href="{$link->getAdminLink($check.target)|escape:'html':'UTF-8'}">{$check.target|escape:'html':'UTF-8'}</a>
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

  <div class="alert alert-warning">
    <strong>{l s='TWIZA does not write PrestaShop stock quantities.' d='Modules.Twizasolidarity.Admin'}</strong>
    {$ts_coexistence.write_reason|escape:'html':'UTF-8'}
  </div>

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
      {l s='Only the observe mode is built. The others are declared so the contract is reviewable, and every one of them is refused.' d='Modules.Twizasolidarity.Admin'}
    </p>
  </form>
</div>
</div>
