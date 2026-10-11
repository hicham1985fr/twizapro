{*
 * The conversation view shared by « Messages with TWIZA » and « Report a problem »
 * (ADR-300). One template: a report is a conversation that starts with a
 * category, and past its first message it reads like any other.
 *
 * Nothing here is sent by email or SMS. TWIZA's answer arrives in this page,
 * and the section in the navigation shows a number when one is waiting.
 *
 * TWIZA's messages are signed « TWIZA », never with an employee's name —
 * which person answered is TWIZA's internal record.
 *}
{assign var=tsT value=$ts_view.threads}
{assign var=tsIsReport value=($tsT.kind == 'report')}

{if $tsT.current}
  {assign var=cur value=$tsT.current}

  <p class="ts-space__back-inline">
    <a class="ts-space__link" href="{$tsT.list_url|escape:'html':'UTF-8'}">
      {if $tsIsReport}{l s='← All your reported problems' d='Modules.Twizasolidarity.Shop'}{else}{l s='← All your messages' d='Modules.Twizasolidarity.Shop'}{/if}
    </a>
  </p>

  <div class="ts-thread">
    <div class="ts-thread__head">
      <h3 class="ts-thread__subject" dir="auto">{$cur.subject|escape:'html':'UTF-8'}</h3>
      <p class="ts-thread__meta">
        <bdi class="ts-space__code">{$cur.code|escape:'html':'UTF-8'}</bdi>
        {if $cur.report_type}<span class="ts-thread__type">{$ts_messaging.report_types[$cur.report_type]|escape:'html':'UTF-8'}</span>{/if}
        {if !empty($cur.related_label)}<span class="ts-thread__related" dir="auto">{$cur.related_label|escape:'html':'UTF-8'}</span>{/if}
        <span class="ts-thread__status{if $cur.status == 'awaiting_partner'} is-yours{elseif $cur.status == 'closed'} is-closed{/if}">{$cur.status_label|escape:'html':'UTF-8'}</span>
      </p>
    </div>

    <ol class="ts-thread__messages">
      {foreach from=$cur.messages item=msg}
        <li class="ts-thread__message{if $msg.from_twiza} is-twiza{else} is-partner{/if}">
          <p class="ts-thread__author">
            <span class="ts-thread__who">
              <span class="ts-thread__avatar" aria-hidden="true">{if $msg.from_twiza}T{elseif $msg.author}{$msg.author|truncate:1:''|escape:'html':'UTF-8'}{else}·{/if}</span>
              {if $msg.from_twiza}TWIZA{elseif $msg.author}{$msg.author|escape:'html':'UTF-8'}{else}{l s='Your team' d='Modules.Twizasolidarity.Shop'}{/if}
            </span>
            <time class="ts-thread__time" datetime="{$msg.at|escape:'html':'UTF-8'}"><bdi dir="ltr">{$msg.at|date_format:'%Y-%m-%d %H:%M'}</bdi></time>
          </p>
          <div class="ts-thread__body" dir="auto">{$msg.body|escape:'html':'UTF-8'|nl2br nofilter}</div>
        </li>
      {/foreach}
    </ol>

    {if $cur.status != 'closed'}
      {if $cur.status == 'awaiting_partner'}
        <p class="ts-thread__turn" role="status">{l s='TWIZA is waiting for your reply.' d='Modules.Twizasolidarity.Shop'}</p>
      {/if}
      <form class="ts-space__form ts-space__form--block ts-thread__reply" method="post"
            action="{$ts_action_url|escape:'html':'UTF-8'}">
        <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
        {* The section rides with the form, so the answer is shown where it was written. *}
        <input type="hidden" name="section" value="{if $tsIsReport}reports{else}messages{/if}">
        <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
        <input type="hidden" name="ts_thread_id" value="{$cur.id_ts_partner_thread|intval}">
        <div class="ts-space__field">
          <label for="ts_reply_body">{l s='Your reply' d='Modules.Twizasolidarity.Shop'}</label>
          <textarea id="ts_reply_body" name="ts_body" rows="4" maxlength="4000" required dir="auto"></textarea>
        </div>
        <button type="submit" name="ts_revision_action" value="thread_reply" class="ts-space__button">
          {l s='Send the reply' d='Modules.Twizasolidarity.Shop'}
        </button>
      </form>
    {else}
      <p class="ts-space__footnote">{l s='This conversation is closed. Start a new one if you need to.' d='Modules.Twizasolidarity.Shop'}</p>
    {/if}
  </div>

{else}

  {* ─────────── Write ─────────── *}
  <details class="ts-thread-new"{if !$tsT.list} open{/if}>
    <summary class="ts-space__button ts-thread-new__toggle">
      {if $tsIsReport}{l s='Report a new problem' d='Modules.Twizasolidarity.Shop'}{else}{l s='Write to TWIZA' d='Modules.Twizasolidarity.Shop'}{/if}
    </summary>

    <form class="ts-space__form ts-space__form--block" method="post"
          action="{$ts_action_url|escape:'html':'UTF-8'}">
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
      <input type="hidden" name="section" value="{if $tsIsReport}reports{else}messages{/if}">
      <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
      <input type="hidden" name="ts_thread_kind" value="{$tsT.kind|escape:'html':'UTF-8'}">

      {if $tsIsReport}
        <div class="ts-space__field">
          <label for="ts_report_type">{l s='What kind of problem?' d='Modules.Twizasolidarity.Shop'}</label>
          <select id="ts_report_type" name="ts_report_type" required>
            {foreach from=$tsT.report_types item=type}
              <option value="{$type|escape:'html':'UTF-8'}">{$ts_messaging.report_types[$type]|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>

        {if $tsT.related_options}
          <div class="ts-space__field">
            <label for="ts_related">
              {if $tsT.related_type == 'offer'}{l s='Which product? (optional)' d='Modules.Twizasolidarity.Shop'}{else}{l s='Which sales point? (optional)' d='Modules.Twizasolidarity.Shop'}{/if}
            </label>
            <select id="ts_related" name="ts_related">
              <option value="0">—</option>
              {foreach from=$tsT.related_options item=opt}
                <option value="{$opt.id|intval}">{$opt.label|escape:'html':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
        {/if}
      {/if}

      <div class="ts-space__field">
        <label for="ts_subject">{l s='Subject' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_subject" name="ts_subject" type="text" minlength="3" maxlength="160" required dir="auto">
      </div>

      <div class="ts-space__field">
        <label for="ts_body">{l s='Message' d='Modules.Twizasolidarity.Shop'}</label>
        <textarea id="ts_body" name="ts_body" rows="5" maxlength="4000" required dir="auto"></textarea>
      </div>

      <button type="submit" name="ts_revision_action" value="thread_open" class="ts-space__button">
        {l s='Send to TWIZA' d='Modules.Twizasolidarity.Shop'}
      </button>
    </form>

    {if $tsIsReport}
      <p class="ts-space__footnote">
        {l s='A report informs TWIZA; it does not change anything by itself. An offer stays as it is until TWIZA acts on what you reported.' d='Modules.Twizasolidarity.Shop'}
      </p>
    {/if}
  </details>

  {* ─────────── Read ─────────── *}
  {if $tsT.list}
    <div class="ts-space__tablewrap">
      <table class="ts-space__table">
        <thead>
          <tr>
            <th scope="col">{l s='Subject' d='Modules.Twizasolidarity.Shop'}</th>
            {if $tsIsReport}<th scope="col">{l s='Kind of problem' d='Modules.Twizasolidarity.Shop'}</th>{/if}
            <th scope="col">{l s='Status' d='Modules.Twizasolidarity.Shop'}</th>
            <th scope="col">{l s='Last message' d='Modules.Twizasolidarity.Shop'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$tsT.list item=row}
            <tr class="ts-thread-row{if $row.status == 'awaiting_partner'} is-attention{/if}">
              <td class="ts-space__cell-title" data-label="{l s='Subject' d='Modules.Twizasolidarity.Shop'}"><a class="ts-thread-row__link" href="{$row.url|escape:'html':'UTF-8'}" dir="auto">{$row.subject|escape:'html':'UTF-8'}</a>
                <bdi class="ts-space__code">{$row.code|escape:'html':'UTF-8'}</bdi></td>
              {if $tsIsReport}<td data-label="{l s='Kind of problem' d='Modules.Twizasolidarity.Shop'}">{$ts_messaging.report_types[$row.report_type]|default:''|escape:'html':'UTF-8'}</td>{/if}
              <td data-label="{l s='Status' d='Modules.Twizasolidarity.Shop'}"><span class="ts-space__state{if $row.status == 'awaiting_partner'} ts-space__state--open{elseif $row.status == 'closed'} ts-space__state--muted{/if}">{$row.status_label|escape:'html':'UTF-8'}</span></td>
              <td data-label="{l s='Last message' d='Modules.Twizasolidarity.Shop'}"><bdi dir="ltr">{$row.last_message_at|date_format:'%Y-%m-%d %H:%M'}</bdi> · {if $row.messages == 1}{l s='1 message' d='Modules.Twizasolidarity.Shop'}{else}{l s='%count% messages' d='Modules.Twizasolidarity.Shop' sprintf=['%count%' => $row.messages|intval]}{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {else}
    <p class="ts-space__empty">
      {if $tsIsReport}{l s='You have not reported any problem yet.' d='Modules.Twizasolidarity.Shop'}{else}{l s='No conversation with TWIZA yet.' d='Modules.Twizasolidarity.Shop'}{/if}
    </p>
  {/if}

{/if}
