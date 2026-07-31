{*
 * WhatsApp Alarm — Admin Configuration Template
 * PrestaShop 8 / Bootstrap 3 back-office layout
 *}

{* ── Alerts (errors / confirmations from postProcess) ─────────────────── *}
{if isset($alarm_errors) && $alarm_errors|@count > 0}
  <div class="alert alert-danger">
    {foreach $alarm_errors as $err}<p>{$err|escape:'htmlall'}</p>{/foreach}
  </div>
{/if}
{if isset($alarm_confirms) && $alarm_confirms|@count > 0}
  <div class="alert alert-success">
    {foreach $alarm_confirms as $msg}<p>{$msg|escape:'htmlall'}</p>{/foreach}
  </div>
{/if}

{* ── Wasender credentials warning ──────────────────────────────────────── *}
{if !$wasender_ok}
  <div class="alert alert-warning">
    <strong>{l s='API not configured!' mod='whatsappalarm'}</strong>
    {l s='Please enter the Wasender API token for the team sender number below and save.' mod='whatsappalarm'}
  </div>
{/if}

{* ══════════════════════════════════════════════════════════════════════════
   MAIN SETTINGS FORM
   ══════════════════════════════════════════════════════════════════════════ *}
<form method="post" action="{$form_action|escape:'htmlall':'UTF-8'}">
  <input type="hidden" name="submitAlarmConfig" value="1">
  <input type="hidden" name="token" value="{$token|escape:'htmlall':'UTF-8'}">

  {* ── 0. API credentials ─────────────────────────────────────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-key"></i> {l s='API Credentials (Sender Number)' mod='whatsappalarm'}
    </div>
    <div class="panel-body">
      <p class="help-block">
        {l s='Enter the Wasender API token linked to the WhatsApp number you want to use for team alerts (+212666947851). This is separate from the customer-facing number in WhatsApp Notifier.' mod='whatsappalarm'}
      </p>
      <div class="form-group">
        <label class="control-label col-lg-3">{l s='Wasender API Token' mod='whatsappalarm'}</label>
        <div class="col-lg-9">
          <input type="text" name="api_token" class="form-control"
            placeholder="xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
            value="{$cfg.api_token|escape:'htmlall':'UTF-8'}">
          <p class="help-block">{l s='Bearer token from your Wasender dashboard for the team sender account.' mod='whatsappalarm'}</p>
        </div>
      </div>
      <div class="form-group">
        <label class="control-label col-lg-3">{l s='API Endpoint URL' mod='whatsappalarm'}</label>
        <div class="col-lg-9">
          <input type="text" name="api_url" class="form-control"
            value="{$cfg.api_url|escape:'htmlall':'UTF-8'}">
          <p class="help-block">{l s='Leave as-is unless your Wasender plan uses a different endpoint.' mod='whatsappalarm'}</p>
        </div>
      </div>
    </div>
  </div>

  {* ── 1. Feature toggles ───────────────────────────────────────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-toggle-on"></i> {l s='Feature Toggles' mod='whatsappalarm'}
    </div>
    <div class="panel-body">
      <div class="form-group">
        <div class="checkbox">
          <label>
            <input type="checkbox" name="enabled_new_order" value="1"
              {if $cfg.enabled_new_order}checked="checked"{/if}>
            <strong>{l s='Instant new-order alert' mod='whatsappalarm'}</strong>
            &nbsp;<span class="label label-success">{l s='Recommended' mod='whatsappalarm'}</span>
          </label>
          <p class="help-block">{l s='Sends a WhatsApp immediately when a customer places an order.' mod='whatsappalarm'}</p>
        </div>
        <div class="checkbox">
          <label>
            <input type="checkbox" name="enabled_stale" value="1"
              {if $cfg.enabled_stale}checked="checked"{/if}>
            <strong>{l s='Stale-order cron alerts (Warning &amp; Escalation)' mod='whatsappalarm'}</strong>
          </label>
          <p class="help-block">{l s='Sends alerts when an order has not been actioned within the configured time thresholds. Requires cron job (see below).' mod='whatsappalarm'}</p>
        </div>
        <div class="checkbox">
          <label>
            <input type="checkbox" name="enabled_summary" value="1"
              {if $cfg.enabled_summary}checked="checked"{/if}>
            <strong>{l s='Periodic pending-orders summary' mod='whatsappalarm'}</strong>
          </label>
          <p class="help-block">{l s='Sends a count of all pending orders every N minutes. Requires cron job (see below).' mod='whatsappalarm'}</p>
        </div>
      </div>
    </div>
  </div>

  {* ── 2. Team phones ───────────────────────────────────────────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-phone"></i> {l s='Team Phone Numbers' mod='whatsappalarm'}
    </div>
    <div class="panel-body">
      <div class="form-group">
        <label class="control-label">
          {l s='One phone number per line — international format required' mod='whatsappalarm'}
        </label>
        <textarea name="team_phones" class="form-control" rows="6"
          placeholder="+212612345678&#10;+212698765432">{$cfg.team_phones|escape:'htmlall':'UTF-8'}</textarea>
        <p class="help-block">
          {l s='Example: +212612345678 — Include the country code with the + prefix. All listed numbers will receive every alert.' mod='whatsappalarm'}
        </p>
      </div>
    </div>
  </div>

  {* ── 3. Order states to monitor ───────────────────────────────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-list-alt"></i> {l s='Order States to Monitor for Stale Alerts' mod='whatsappalarm'}
    </div>
    <div class="panel-body">
      <p class="help-block">
        {l s='Orders in the checked states will trigger stale-order alerts if not actioned within the thresholds below.' mod='whatsappalarm'}
      </p>
      <div class="row">
        {foreach $order_states as $state}
          <div class="col-sm-4 col-md-3" style="margin-bottom:6px;">
            <label>
              <input type="checkbox" name="stale_states[]"
                value="{$state.id_order_state|intval}"
                {if in_array($state.id_order_state|intval, $cfg.stale_states)}checked="checked"{/if}>
              <span class="badge" style="background-color:{$state.color|escape:'htmlall'}; color:#fff; margin-left:4px;">
                {$state.name|escape:'htmlall':'UTF-8'}
              </span>
            </label>
          </div>
        {/foreach}
      </div>
    </div>
  </div>

  {* ── 4. Thresholds ────────────────────────────────────────────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-time"></i> {l s='Stale-Order Thresholds &amp; Summary Interval' mod='whatsappalarm'}
    </div>
    <div class="panel-body">
      <div class="row">
        <div class="col-sm-4">
          <div class="form-group">
            <label class="control-label">
              {l s='Level 1 — Warning (minutes)' mod='whatsappalarm'}
            </label>
            <input type="number" name="threshold_l1" class="form-control"
              min="1" max="1440" value="{$cfg.threshold_l1|intval}">
            <p class="help-block">{l s='First "heads-up" alert. Default: 20 min.' mod='whatsappalarm'}</p>
          </div>
        </div>
        <div class="col-sm-4">
          <div class="form-group">
            <label class="control-label">
              {l s='Level 2 — Escalation (minutes)' mod='whatsappalarm'}
            </label>
            <input type="number" name="threshold_l2" class="form-control"
              min="2" max="1440" value="{$cfg.threshold_l2|intval}">
            <p class="help-block">{l s='Urgent escalation alert. Must be > Level 1. Default: 45 min.' mod='whatsappalarm'}</p>
          </div>
        </div>
        <div class="col-sm-4">
          <div class="form-group">
            <label class="control-label">
              {l s='Summary interval (minutes)' mod='whatsappalarm'}
            </label>
            <input type="number" name="summary_interval" class="form-control"
              min="5" max="1440" value="{$cfg.summary_interval|intval}">
            <p class="help-block">{l s='How often to send the pending-orders count. Default: 30 min.' mod='whatsappalarm'}</p>
          </div>
        </div>
      </div>
    </div>
  </div>

  {* ── 5. Message templates ──────────────────────────────────────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-envelope"></i> {l s='Message Templates' mod='whatsappalarm'}
    </div>
    <div class="panel-body">

      <div class="alert alert-info">
        <strong>{l s='Available variables:' mod='whatsappalarm'}</strong>
        {foreach $template_vars as $var}
          <code style="margin:0 3px;">{$var|escape:'htmlall'}</code>
        {/foreach}
        <br>
        <small>
          {l s='Note: {minutes} is only relevant in stale templates. {count} is only relevant in the summary. {product_name}, {order_link}, {order_id}, {order_reference} are available in all templates.' mod='whatsappalarm'}
        </small>
      </div>

      <div class="form-group">
        <label class="control-label">
          {l s='New Order Alert' mod='whatsappalarm'}
          <span class="label label-success">{l s='hook-based' mod='whatsappalarm'}</span>
        </label>
        <textarea name="msg_new_order" class="form-control" rows="5">{$cfg.msg_new_order|escape:'htmlall':'UTF-8'}</textarea>
      </div>

      <div class="form-group">
        <label class="control-label">
          {l s='Level 1 — Stale Warning' mod='whatsappalarm'}
          <span class="label label-warning">{l s='cron-based' mod='whatsappalarm'}</span>
        </label>
        <textarea name="msg_stale_l1" class="form-control" rows="4">{$cfg.msg_stale_l1|escape:'htmlall':'UTF-8'}</textarea>
      </div>

      <div class="form-group">
        <label class="control-label">
          {l s='Level 2 — Stale Escalation' mod='whatsappalarm'}
          <span class="label label-danger">{l s='cron-based' mod='whatsappalarm'}</span>
        </label>
        <textarea name="msg_stale_l2" class="form-control" rows="4">{$cfg.msg_stale_l2|escape:'htmlall':'UTF-8'}</textarea>
      </div>

      <div class="form-group">
        <label class="control-label">
          {l s='Periodic Summary' mod='whatsappalarm'}
          <span class="label label-info">{l s='cron-based' mod='whatsappalarm'}</span>
        </label>
        <textarea name="msg_summary" class="form-control" rows="3">{$cfg.msg_summary|escape:'htmlall':'UTF-8'}</textarea>
      </div>

    </div>
  </div>

  {* ── Save button ──────────────────────────────────────────────────────── *}
  <div class="panel-footer" style="padding:10px 0;">
    <button type="submit" class="btn btn-primary btn-lg">
      <i class="icon-save"></i> {l s='Save Settings' mod='whatsappalarm'}
    </button>
  </div>

</form>

{* ══════════════════════════════════════════════════════════════════════════
   CRON JOB SETUP PANEL (read-only info)
   ══════════════════════════════════════════════════════════════════════════ *}
<div class="panel" style="margin-top:20px;">
  <div class="panel-heading">
    <i class="icon-cog"></i> {l s='Cron Job Setup' mod='whatsappalarm'}
  </div>
  <div class="panel-body">

    <p>
      {l s='The stale-order alerts and periodic summary require a cron job that calls the script below every 5 minutes.' mod='whatsappalarm'}
    </p>

    <div class="form-group">
      <label class="control-label">{l s='Cron Script URL' mod='whatsappalarm'}</label>
      <div class="input-group">
        <input type="text" class="form-control" id="cronUrl" readonly
          value="{$cron_url|escape:'htmlall':'UTF-8'}">
        <span class="input-group-btn">
          <button class="btn btn-default" type="button" onclick="copyCronUrl()">
            <i class="icon-copy"></i> {l s='Copy' mod='whatsappalarm'}
          </button>
        </span>
      </div>
    </div>

    <div class="alert alert-info">
      <strong>{l s='cPanel / Plesk cron entry (every 5 minutes):' mod='whatsappalarm'}</strong><br>
      <code>*/5 * * * * curl -s "{$cron_url|escape:'htmlall':'UTF-8'}" &gt; /dev/null 2&gt;&amp;1</code>
    </div>

    <p class="help-block">
      {l s='Tip: Call the URL directly in your browser to test it. You should see "OK" with a summary of actions taken.' mod='whatsappalarm'}
    </p>

  </div>
</div>

<script type="text/javascript">
function copyCronUrl() {
    var el = document.getElementById('cronUrl');
    el.select();
    el.setSelectionRange(0, 99999);
    document.execCommand('copy');
    alert('{l s="Cron URL copied to clipboard!" mod="whatsappalarm" js=1}');
}
</script>
