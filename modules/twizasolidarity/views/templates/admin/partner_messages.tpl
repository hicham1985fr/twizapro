{*
 * TWIZA Solidarity — partner messages and reported problems (ADR-300).
 *
 * One queue. What waits on TWIZA first. The partner reads every answer in
 * its space; nothing is sent by email, SMS or WhatsApp.
 *}
<div class="ts-admin ts-partner-messages">

  <div class="panel">
    <div class="panel-heading"><i class="icon-comments"></i> {l s='Partner messages' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="ts-intro">
      {l s='What partners wrote from their space — messages and reported problems — and TWIZA\'s answers. The partner reads your answer in its space: nothing is sent by email, SMS or WhatsApp. A reported problem changes nothing by itself; act on it from the screens that own offers and stock.' d='Modules.Twizasolidarity.Admin'}
    </p>

    <ul class="nav nav-pills" style="margin-bottom:10px">
      {foreach from=$ts_filters key=s item=url}
        <li{if $ts_status == $s} class="active"{/if}>
          <a href="{$url|escape:'html':'UTF-8'}">
            {if $s == 'all'}{l s='All' d='Modules.Twizasolidarity.Admin'}{else}{$ts_statuses[$s]|escape:'html':'UTF-8'} <span class="badge">{$ts_counts[$s]|intval}</span>{/if}
          </a>
        </li>
      {/foreach}
    </ul>
    <ul class="nav nav-pills">
      <li{if $ts_kind == ''} class="active"{/if}><a href="{$ts_kind_links['']|escape:'html':'UTF-8'}">{l s='Messages and reports' d='Modules.Twizasolidarity.Admin'}</a></li>
      <li{if $ts_kind == 'message'} class="active"{/if}><a href="{$ts_kind_links.message|escape:'html':'UTF-8'}">{$ts_kinds.message|escape:'html':'UTF-8'}</a></li>
      <li{if $ts_kind == 'report'} class="active"{/if}><a href="{$ts_kind_links.report|escape:'html':'UTF-8'}">{$ts_kinds.report|escape:'html':'UTF-8'}</a></li>
    </ul>
  </div>

  {if $ts_current}
    <div class="panel">
      <div class="panel-heading">
        <i class="icon-comment"></i> {$ts_current.subject|escape:'html':'UTF-8'}
        <span class="badge">{$ts_statuses[$ts_current.status]|escape:'html':'UTF-8'}</span>
      </div>
      <p>
        <strong>{$ts_current.partner_name|escape:'html':'UTF-8'}</strong>
        ({$ts_current.partner_code|escape:'html':'UTF-8'} · {$ts_current.kind_label|escape:'html':'UTF-8'})
        · {$ts_current.code|escape:'html':'UTF-8'}
        · {$ts_kinds[$ts_current.thread_kind]|escape:'html':'UTF-8'}
        {if $ts_current.report_type} · <strong>{$ts_report_types[$ts_current.report_type]|escape:'html':'UTF-8'}</strong>{/if}
        {if $ts_current.related_type} · {if $ts_current.related_type == 'offer'}{l s='Offer' d='Modules.Twizasolidarity.Admin'}{else}{l s='Sales point' d='Modules.Twizasolidarity.Admin'}{/if} #{$ts_current.related_id|intval}{/if}
      </p>

      {foreach from=$ts_current.messages item=m}
        <div class="well well-sm" style="{if $m.author_side == 'twiza'}border-inline-start:3px solid #f0901c;{else}background:#fff8ee;{/if}">
          <p style="margin:0 0 6px">
            <strong>{if $m.author_side == 'twiza'}TWIZA{if $m.employee_name} — {$m.employee_name|escape:'html':'UTF-8'}{/if}{else}{$m.customer_name|default:$ts_current.partner_name|escape:'html':'UTF-8'}{/if}</strong>
            <span class="text-muted">{$m.created_at|escape:'html':'UTF-8'}</span>
          </p>
          <div dir="auto">{$m.body|escape:'html':'UTF-8'|nl2br nofilter}</div>
        </div>
      {/foreach}

      {if $ts_can_edit}
        {if $ts_current.status != 'closed'}
          <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
            <input type="hidden" name="ts_thread" value="{$ts_current.id_ts_partner_thread|intval}">
            <input type="hidden" name="ts_action" value="reply">
            <div class="form-group">
              <label for="ts_body">{l s='Your answer' d='Modules.Twizasolidarity.Admin'}</label>
              <textarea id="ts_body" name="ts_body" rows="5" maxlength="4000" class="form-control" dir="auto"></textarea>
            </div>
            <button type="submit" name="submitTsMessage" value="1" class="btn btn-primary" onclick="this.form.ts_action.value='reply'">{l s='Send the answer' d='Modules.Twizasolidarity.Admin'}</button>
            <button type="submit" name="submitTsMessage" value="1" class="btn btn-default" onclick="this.form.ts_action.value='reply_close'">{l s='Answer and close' d='Modules.Twizasolidarity.Admin'}</button>
            <button type="submit" name="submitTsMessage" value="1" class="btn btn-link" formnovalidate onclick="this.form.ts_action.value='close'">{l s='Close without answering' d='Modules.Twizasolidarity.Admin'}</button>
          </form>
        {else}
          <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
            <input type="hidden" name="ts_thread" value="{$ts_current.id_ts_partner_thread|intval}">
            <input type="hidden" name="ts_action" value="reopen">
            <button type="submit" name="submitTsMessage" value="1" class="btn btn-default">{l s='Reopen' d='Modules.Twizasolidarity.Admin'}</button>
          </form>
        {/if}
      {/if}
      <p style="margin-top:10px"><a href="{$ts_back_url|escape:'html':'UTF-8'}">{l s='Back to the list' d='Modules.Twizasolidarity.Admin'}</a></p>
    </div>
  {/if}

  <div class="panel">
    <div class="panel-heading"><i class="icon-list"></i> {l s='Conversations' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_queue|@count|intval}</span></div>
    {if $ts_queue}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Subject' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Kind' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Last message' d='Modules.Twizasolidarity.Admin'}</th>
            <th class="text-right">#</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_queue item=row}
            <tr{if $row.status == 'awaiting_twiza'} class="warning"{/if}>
              <td>{$row.partner_name|escape:'html':'UTF-8'} <span class="text-muted">{$row.partner_code|escape:'html':'UTF-8'}</span></td>
              <td dir="auto"><a href="{$row.url|escape:'html':'UTF-8'}">{$row.subject|escape:'html':'UTF-8'}</a> <span class="text-muted">{$row.code|escape:'html':'UTF-8'}</span></td>
              <td>{if $row.thread_kind == 'report'}{$ts_report_types[$row.report_type]|default:$ts_kinds.report|escape:'html':'UTF-8'}{else}{$ts_kinds.message|escape:'html':'UTF-8'}{/if}</td>
              <td>{$ts_statuses[$row.status]|escape:'html':'UTF-8'}</td>
              <td>{$row.last_message_at|escape:'html':'UTF-8'} · {if $row.last_author_side == 'twiza'}TWIZA{else}{l s='Partner' d='Modules.Twizasolidarity.Admin'}{/if}</td>
              <td class="text-right">{$row.messages|intval}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='Nothing here.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  {if $ts_can_edit}
    <div class="panel">
      <div class="panel-heading"><i class="icon-pencil"></i> {l s='Write to a partner' d='Modules.Twizasolidarity.Admin'}</div>
      {if $ts_partners}
        <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
          <input type="hidden" name="ts_action" value="open">
          <div class="form-group">
            <label for="ts_partner">{l s='Partner' d='Modules.Twizasolidarity.Admin'}</label>
            <select id="ts_partner" name="ts_partner" class="form-control">
              {foreach from=$ts_partners item=p}
                <option value="{$p.id|intval}">{$p.name|escape:'html':'UTF-8'} ({$p.members|intval})</option>
              {/foreach}
            </select>
            <p class="help-block">{l s='Only partners with at least one person who can sign in are listed: a message nobody can open would look answered-for.' d='Modules.Twizasolidarity.Admin'}</p>
          </div>
          <div class="form-group">
            <label for="ts_subject">{l s='Subject' d='Modules.Twizasolidarity.Admin'}</label>
            <input id="ts_subject" name="ts_subject" type="text" maxlength="160" class="form-control" dir="auto">
          </div>
          <div class="form-group">
            <label for="ts_new_body">{l s='Message' d='Modules.Twizasolidarity.Admin'}</label>
            <textarea id="ts_new_body" name="ts_body" rows="5" maxlength="4000" class="form-control" dir="auto"></textarea>
          </div>
          <button type="submit" name="submitTsMessage" value="1" class="btn btn-primary">{l s='Send to the partner\'s space' d='Modules.Twizasolidarity.Admin'}</button>
        </form>
      {else}
        <p class="text-muted">{l s='No partner has a person who can sign in yet.' d='Modules.Twizasolidarity.Admin'}</p>
      {/if}
    </div>
  {/if}
</div>
