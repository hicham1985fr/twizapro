{*
 * TWIZA Badges — badges: the catalogue, what carries them, what is verified.
 *
 * No business logic in this file. Whether a customer sees a badge was decided
 * by BadgePublication and arrives here as a status STRING with a label beside
 * it — a template that asked `{if $row.semantics == 'claim'}` would be a fifth
 * copy of the publishing rule, and the copies drift.
 *
 * Three permissions, three answers, never collapsed into one: a shop can let
 * somebody put a badge on a product without letting them make a claim appear.
 *}

<div class="ts-admin ts-badges">

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-certificate"></i> {l s='Badges' d='Modules.Twizabadges.Admin'}
      <span class="badge">{$ts_badges|@count|intval}</span>
    </div>
    <p class="ts-intro">
      {l s='A badge is a short word shown to customers on a product, a cooperative or a category. It organises and explains; it never changes a price, a stock figure or who is paid.' d='Modules.Twizabadges.Admin'}
    </p>
    <p class="ts-intro">
      {l s='A DESCRIPTION is published as soon as you assign it. A CLAIM is not: it is something TWIZA can be asked to prove, so it stays invisible until somebody verifies it here and records what that verification rests on.' d='Modules.Twizabadges.Admin'}
    </p>
    <p class="ts-note">
      {l s='Nothing is inherited. A badge on a category says something about the category, and a badge on a cooperative says something about the cooperative — neither appears on a product. TWIZA is the seller; a cooperative is a supplier shown by name.' d='Modules.Twizabadges.Admin'}
    </p>
    {if !$ts_can_verify && $ts_can_assign}
      <p class="ts-note-warn">
        {l s='You may create and assign badges. Making a claim appear to customers needs the verification permission, which you do not have here.' d='Modules.Twizabadges.Admin'}
      </p>
    {/if}
  </div>

  {* ─────────────── 2026-10-11 · what partners asked for ─────────────── *}
  <div class="panel ts-requests" id="ts-badge-requests">
    <div class="panel-heading">
      <i class="icon-inbox"></i> {l s='Requests from partners' d='Modules.Twizabadges.Admin'}
      <span class="badge">{$ts_requests|@count|intval}</span>
    </div>
    {if $ts_requests}
      <p class="ts-note">{l s='A partner asked for these badges from its space. Granting puts the badge on the partner; for a claim it also records the verification with the reference and end date below, which you may correct after reading the certificate.' d='Modules.Twizabadges.Admin'}</p>
      {foreach from=$ts_requests item=r}
        <div class="ts-request">
          <div class="ts-request__head">
            <strong>{$r.badge_name|escape:'html':'UTF-8'}</strong> <code>{$r.code|escape:'html':'UTF-8'}</code>
            <span class="ts-muted">·</span> {$r.holder_label|escape:'html':'UTF-8'} <code>#{$r.entity_id|intval}</code>
            <span class="ts-muted">· {l s='Sent on' d='Modules.Twizabadges.Admin'} <bdi>{$r.created_at|escape:'html':'UTF-8'}</bdi> · <bdi>BRQ-{$r.id_ts_badge_request|intval}</bdi></span>
          </div>
          <dl class="ts-request__answers">
            <dt>{l s='Certificate number or reference' d='Modules.Twizabadges.Admin'}</dt><dd><bdi>{$r.evidence_reference|default:'—'|escape:'html':'UTF-8'}</bdi></dd>
            <dt>{l s='Issued by' d='Modules.Twizabadges.Admin'}</dt><dd><span dir="auto">{$r.issuer|default:'—'|escape:'html':'UTF-8'}</span></dd>
            <dt>{l s='Ends on' d='Modules.Twizabadges.Admin'}</dt><dd><bdi>{$r.expires_on|default:'—'|escape:'html':'UTF-8'}</bdi></dd>
            {foreach from=$r.answers item=ans}
              <dt dir="auto">{$ans.label|escape:'html':'UTF-8'}</dt>
              <dd>
                {if $ans.is_file}
                  <a href="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_request_file={$r.id_ts_badge_request|intval}&amp;ts_field={$ans.id_field|intval}"><i class="icon-download"></i> <bdi>{$ans.text|escape:'html':'UTF-8'}</bdi></a>
                {else}<span dir="auto">{$ans.text|escape:'html':'UTF-8'}</span>{/if}
              </dd>
            {/foreach}
            {if $r.holder_note}<dt>{l s='Note from the partner' d='Modules.Twizabadges.Admin'}</dt><dd><span dir="auto">{$r.holder_note|escape:'html':'UTF-8'|nl2br nofilter}</span></dd>{/if}
          </dl>
          {if $ts_can_verify}
            <div class="ts-request__decide">
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-request__grant">
                <input type="hidden" name="ts_action" value="approve_request" />
                <input type="hidden" name="ts_id" value="{$r.id_ts_badge_request|intval}" />
                {if $r.needs_certificate}
                  <input type="text" class="form-control input-sm" name="ts_evidence" dir="ltr" required="required" maxlength="128"
                         value="{$r.evidence_reference|escape:'html':'UTF-8'}" title="{l s='Certificate number or reference' d='Modules.Twizabadges.Admin'}" />
                  <input type="date" class="form-control input-sm" name="ts_expires_on" required="required" min="{$ts_today|escape:'html':'UTF-8'}"
                         value="{$r.expires_on|escape:'html':'UTF-8'}" title="{l s='The date the certificate expires' d='Modules.Twizabadges.Admin'}" />
                {/if}
                <input type="text" class="form-control input-sm" name="ts_note" maxlength="255"
                       placeholder="{l s='A word for the partner (optional)' d='Modules.Twizabadges.Admin'}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary btn-sm"><i class="icon-check"></i> {l s='Grant' d='Modules.Twizabadges.Admin'}</button>
              </form>
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-request__refuse">
                <input type="hidden" name="ts_action" value="refuse_request" />
                <input type="hidden" name="ts_id" value="{$r.id_ts_badge_request|intval}" />
                <input type="text" class="form-control input-sm" name="ts_reason" required="required" maxlength="255"
                       placeholder="{l s='Why is it refused? The partner reads this.' d='Modules.Twizabadges.Admin'}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm"><i class="icon-remove"></i> {l s='Refuse' d='Modules.Twizabadges.Admin'}</button>
              </form>
            </div>
          {else}
            <p class="ts-muted">{l s='Deciding a request needs the verification permission.' d='Modules.Twizabadges.Admin'}</p>
          {/if}
        </div>
      {/foreach}
    {else}
      <p class="ts-muted">{l s='No request is waiting.' d='Modules.Twizabadges.Admin'}</p>
    {/if}
    {if $ts_requests_decided}
      <details class="ts-requests__decided">
        <summary>{l s='Recently decided' d='Modules.Twizabadges.Admin'} ({$ts_requests_decided|@count|intval})</summary>
        <table class="table ts-table">
          <tbody>
          {foreach from=$ts_requests_decided item=r}
            <tr>
              <td><bdi>BRQ-{$r.id_ts_badge_request|intval}</bdi></td>
              <td>{$r.badge_name|escape:'html':'UTF-8'}</td>
              <td>{$r.holder_label|escape:'html':'UTF-8'}</td>
              <td>{$ts_request_states[$r.status]|escape:'html':'UTF-8'}</td>
              <td dir="auto">{$r.decision_note|escape:'html':'UTF-8'}</td>
              <td class="ts-muted"><bdi>{$r.updated_at|escape:'html':'UTF-8'}</bdi></td>
            </tr>
          {/foreach}
          </tbody>
        </table>
      </details>
    {/if}
  </div>

  {* ─────────────── The catalogue ─────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-list"></i> {l s='The catalogue' d='Modules.Twizabadges.Admin'}
    </div>

    {if $ts_badges}
    <table class="table ts-table">
      <thead>
        <tr>
          <th>{l s='Code' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Name' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Applies to' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Kind' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Tone' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Carried by' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Active' d='Modules.Twizabadges.Admin'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      {foreach from=$ts_badges item=b}
        <tr>
          <td><code>{$b.code|escape:'html':'UTF-8'}</code></td>
          <td>
            {if $b.name}{$b.name|escape:'html':'UTF-8'}
            {else}<em class="ts-muted">{l s='Not named in your language' d='Modules.Twizabadges.Admin'}</em>{/if}
            {if $b.missing_languages}
              <div class="ts-note-warn">
                {l s='No name in:' d='Modules.Twizabadges.Admin'}
                {foreach from=$b.missing_languages item=iso name=ml}<code>{$iso|escape:'html':'UTF-8'}</code>{if !$smarty.foreach.ml.last}, {/if}{/foreach}
                — {l s='it will not appear on those pages.' d='Modules.Twizabadges.Admin'}
              </div>
            {/if}
          </td>
          <td>
            {foreach from=$b.scope_types item=t name=st}{$ts_entity_type_labels[$t]|escape:'html':'UTF-8'}{if !$smarty.foreach.st.last} · {/if}{/foreach}
          </td>
          <td>{$ts_semantics[$b.semantics]|escape:'html':'UTF-8'}{if $b.gates_suppliers}<div class="ts-note-warn">{l s='Holders only supply it' d='Modules.Twizabadges.Admin'}</div>{/if}{if $b.allocation_preference}<div class="ts-muted">{l s='Preferred when nearly level' d='Modules.Twizabadges.Admin'}</div>{/if}{if $b.requestable}<div class="ts-muted"><i class="icon-inbox"></i> {l s='Partners may ask for it' d='Modules.Twizabadges.Admin'}</div>{/if}{if $b.institutional}<div class="ts-muted"><i class="icon-certificate"></i> {l s='Issued by %s — a medal on the product\'s photo' sprintf=[$b.institution|default:'—'|escape:'html':'UTF-8'] d='Modules.Twizabadges.Admin'}</div>{/if}</td>
          <td>
            <span class="tw-badge {$b.tone_class|escape:'html':'UTF-8'}">
              {if $b.icon_class}<span class="tw-badge__icon {$b.icon_class|escape:'html':'UTF-8'}" aria-hidden="true"></span>{/if}
              {$ts_tones[$b.display_tone]|escape:'html':'UTF-8'}
            </span>
          </td>
          <td>{$b.assignment_count|intval}</td>
          <td>
            {if $b.active}<i class="icon-check"></i>{else}<i class="icon-remove ts-muted"></i>{/if}
          </td>
          <td class="ts-row-actions">
            {if $ts_can_assign}
              <a class="btn btn-default btn-sm"
                 href="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_edit_badge={$b.id_ts_badge|intval}">
                <i class="icon-pencil"></i> {l s='Edit' d='Modules.Twizabadges.Admin'}
              </a>
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                <input type="hidden" name="ts_action" value="toggle_badge" />
                <input type="hidden" name="ts_id" value="{$b.id_ts_badge|intval}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm">
                  {if $b.active}{l s='Switch off' d='Modules.Twizabadges.Admin'}
                  {else}{l s='Switch on' d='Modules.Twizabadges.Admin'}{/if}
                </button>
              </form>
            {/if}
            {if $ts_can_remove && $b.assignment_count == 0}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                <input type="hidden" name="ts_action" value="delete_badge" />
                <input type="hidden" name="ts_id" value="{$b.id_ts_badge|intval}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm">
                  <i class="icon-trash"></i> {l s='Delete' d='Modules.Twizabadges.Admin'}
                </button>
              </form>
            {/if}
          </td>
        </tr>
      {/foreach}
      </tbody>
    </table>
    {else}
      <p class="ts-intro">
        {l s='No badge has been created. This module ships none: what TWIZA says about its own catalogue is a decision, not a default.' d='Modules.Twizabadges.Admin'}
      </p>
    {/if}
  </div>

  {* ─────────────── Create or edit ─────────────── *}
  {if $ts_can_assign}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-plus"></i>
      {if $ts_edit}{l s='Edit this badge' d='Modules.Twizabadges.Admin'}
      {else}{l s='Create a badge' d='Modules.Twizabadges.Admin'}{/if}
    </div>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
      <input type="hidden" name="ts_action" value="save_badge" />
      <input type="hidden" name="ts_id" value="{if $ts_edit}{$ts_edit.id_ts_badge|intval}{else}0{/if}" />

      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Code' d='Modules.Twizabadges.Admin'}</label>
          <input type="text" class="form-control" name="ts_code" required="required"
                 dir="ltr" placeholder="HANDMADE"
                 value="{if $ts_edit}{$ts_edit.code|escape:'html':'UTF-8'}{/if}" />
          <p class="ts-note">
            {l s='Never shown to a customer. Templates and data name the badge by this, so it keeps working when the wording is improved.' d='Modules.Twizabadges.Admin'}
          </p>
        </div>

        <div class="col-lg-3">
          <label>{l s='Applies to' d='Modules.Twizabadges.Admin'}</label>
          {foreach from=$ts_entity_types item=t}
            <div class="checkbox">
              <label>
                <input type="checkbox" name="ts_scope[]" value="{$t|escape:'html':'UTF-8'}"
                  {if $ts_edit && $t|in_array:$ts_edit.scope_types}checked="checked"{/if} />
                {$ts_entity_type_labels[$t]|escape:'html':'UTF-8'}
              </label>
            </div>
          {/foreach}
        </div>

        <div class="col-lg-3">
          <label for="ts-semantics">{l s='Kind' d='Modules.Twizabadges.Admin'}</label>
          <select class="form-control" name="ts_semantics" id="ts-semantics">
            {foreach from=$ts_semantics key=value item=label}
              <option value="{$value|escape:'html':'UTF-8'}"
                {if $ts_edit && $ts_edit.semantics == $value}selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="ts-note">
            {l s='A claim carried by something cannot be turned back into a description: every waiting assignment would publish at once, unverified.' d='Modules.Twizabadges.Admin'}
          </p>
        </div>

        <div class="col-lg-3">
          <label for="ts-tone">{l s='Tone' d='Modules.Twizabadges.Admin'}</label>
          <select class="form-control" name="ts_tone" id="ts-tone">
            {foreach from=$ts_tones key=value item=label}
              <option value="{$value|escape:'html':'UTF-8'}"
                {if $ts_edit && $ts_edit.display_tone == $value}selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="ts-note">
            {l s='Emphasis only. Every badge shows its name, so it still reads correctly in greyscale and to a screen reader.' d='Modules.Twizabadges.Admin'}
          </p>
        </div>
      </div>

      {foreach from=$ts_languages item=language}
        <div class="row ts-lang-row">
          <div class="col-lg-4">
            <label>{l s='Name' d='Modules.Twizabadges.Admin'} — <code>{$language.iso_code|escape:'html':'UTF-8'}</code></label>
            <input type="text" class="form-control" maxlength="64"
                   name="ts_name_{$language.id_lang|intval}"
                   value="{if $ts_edit && isset($ts_edit.translations[$language.id_lang])}{$ts_edit.translations[$language.id_lang].name|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-6">
            <label>{l s='Short description' d='Modules.Twizabadges.Admin'} — <code>{$language.iso_code|escape:'html':'UTF-8'}</code></label>
            <input type="text" class="form-control" maxlength="255"
                   name="ts_description_{$language.id_lang|intval}"
                   value="{if $ts_edit && isset($ts_edit.translations[$language.id_lang])}{$ts_edit.translations[$language.id_lang].short_description|escape:'html':'UTF-8'}{/if}" />
          </div>
          {* 2026-10-12 — the institution's short name, on the medal. *}
          <div class="col-lg-2">
            <label for="ts-institution-{$language.id_lang|intval}">{l s='Institution' d='Modules.Twizabadges.Admin'} — <code>{$language.iso_code|escape:'html':'UTF-8'}</code></label>
            <input type="text" class="form-control" maxlength="24" id="ts-institution-{$language.id_lang|intval}"
                   name="ts_institution_{$language.id_lang|intval}" placeholder="ONSSA"
                   value="{if $ts_edit && isset($ts_edit.translations[$language.id_lang])}{$ts_edit.translations[$language.id_lang].institution|escape:'html':'UTF-8'}{/if}" />
          </div>
        </div>
      {/foreach}

      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Position' d='Modules.Twizabadges.Admin'}</label>
          <input type="number" class="form-control" name="ts_position" min="0"
                 value="{if $ts_edit}{$ts_edit.position|intval}{else}0{/if}" />
        </div>
        <div class="col-lg-3">
          <label for="ts-icon">{l s='Icon' d='Modules.Twizabadges.Admin'}</label>
          <select class="form-control" name="ts_icon" id="ts-icon">
            {foreach from=$ts_icons key=value item=label}
              <option value="{$value|escape:'html':'UTF-8'}"
                {if $ts_edit && $ts_edit.display_icon == $value}selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="ts-note">
            {l s='A closed list. A shape must never say what the name does not, so it appears only once the badge is published.' d='Modules.Twizabadges.Admin'}
          </p>
        </div>
        <div class="col-lg-3">
          <label>{l s='Active' d='Modules.Twizabadges.Admin'}</label>
          <div class="checkbox">
            <label>
              <input type="checkbox" name="ts_active" value="1"
                {if !$ts_edit || $ts_edit.active}checked="checked"{/if} />
              {l s='Shown wherever it is assigned' d='Modules.Twizabadges.Admin'}
            </label>
          </div>
          {* 2026-10-11 — a partner may ask for it from its space. *}
          <div class="checkbox">
            <label>
              <input type="checkbox" name="ts_requestable" value="1"
                {if $ts_edit && $ts_edit.requestable}checked="checked"{/if} />
              {l s='Partners may ask for it from their space' d='Modules.Twizabadges.Admin'}
            </label>
          </div>
          {* 2026-10-12 — issued by an institution: a medal on the product's photo. *}
          <div class="checkbox">
            <label>
              <input type="checkbox" name="ts_institutional" value="1"
                {if $ts_edit && $ts_edit.institutional}checked="checked"{/if} />
              {l s='Issued by an institution — once verified on a product, it hangs on the product\'s photo as a medal, with the institution\'s short name' d='Modules.Twizabadges.Admin'}
            </label>
          </div>
          {* ADR-327 §4 — the gate. *}
          <div class="checkbox">
            <label>
              <input type="checkbox" name="ts_gates_suppliers" value="1"
                {if $ts_edit && $ts_edit.gates_suppliers}checked="checked"{/if} />
              {l s='Only a partner holding it, valid, may supply a product carrying it' d='Modules.Twizabadges.Admin'}
            </label>
          </div>
          {* ADR-327 §4 — the preference. *}
          <div class="checkbox">
            <label>
              <input type="checkbox" name="ts_allocation_preference" value="1"
                {if $ts_edit && $ts_edit.allocation_preference}checked="checked"{/if} />
              {l s='Prefer its holder when the allocation is nearly level' d='Modules.Twizabadges.Admin'}
            </label>
          </div>
          <select class="form-control input-sm" name="ts_preference_category" title="{l s='For the products of' d='Modules.Twizabadges.Admin'}">
            <option value="0">{l s='For every product' d='Modules.Twizabadges.Admin'}</option>
            {foreach from=$ts_categories item=cat}<option value="{$cat.id_category|intval}"{if $ts_edit && $ts_edit.preference_category == $cat.id_category} selected="selected"{/if}>{$cat.name|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
          <p class="ts-note">{l s='Fairness comes first: among the partners nearly as owed as the most owed one, the holder is preferred. It never wins over a partner clearly more owed.' d='Modules.Twizabadges.Admin'}</p>
          <p class="ts-note">{l s='For a certificate such as ONSSA: the certified product is a separate product, and only certified partners compete for it — in product calls, offer approval, receiving and order allocation.' d='Modules.Twizabadges.Admin'}</p>
        </div>
      </div>

      <div class="ts-actions">
        <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary">
          <i class="icon-save"></i> {l s='Save the badge' d='Modules.Twizabadges.Admin'}
        </button>
        {if $ts_edit}
          <a class="btn btn-default" href="{$ts_form_action|escape:'html':'UTF-8'}">
            {l s='Cancel' d='Modules.Twizabadges.Admin'}
          </a>
        {/if}
      </div>
    </form>
  </div>
  {/if}

  {* ─────────────── 2026-10-11 · the request form of the badge being edited ─────────────── *}
  {if $ts_can_assign && $ts_edit}
  <div class="panel ts-boxes" id="ts-badge-boxes">
    <div class="panel-heading">
      <i class="icon-list-alt"></i> {l s='What a partner fills in to ask for this badge' d='Modules.Twizabadges.Admin'}
      <span class="badge">{$ts_boxes|@count|intval}</span>
    </div>
    {if !$ts_edit.requestable}
      <p class="ts-note-warn">{l s='Partners cannot ask for this badge yet: tick « Partners may ask for it from their space » above and save.' d='Modules.Twizabadges.Admin'}</p>
    {/if}
    <p class="ts-note">{l s='Every request already carries four boxes: the certificate number or reference, who issued it, the date it ends, and a note. For a claim, the reference and the end date are required. Add below the boxes that only this badge needs.' d='Modules.Twizabadges.Admin'}</p>

    {foreach from=$ts_boxes item=box}
      <details class="ts-box">
        <summary>
          <span class="ts-box__pos">{$box.position|intval}</span>
          <span dir="auto">{$box.label|default:'—'|escape:'html':'UTF-8'}</span>
          <span class="ts-muted">· {$ts_field_types[$box.field_type]|escape:'html':'UTF-8'}</span>
          {if $box.required}<span class="ts-muted">· {l s='Required' d='Modules.Twizabadges.Admin'}</span>{/if}
        </summary>
        {include file="{$smarty.current_dir}/_box_form.tpl" ts_box=$box}
        {if $ts_can_remove}
          <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}&amp;ts_edit_badge={$ts_edit.id_ts_badge|intval}#ts-badge-boxes" class="ts-inline-form"
                onsubmit="return confirm('{l s='Remove this box from the form? Answers already sent are kept.' d='Modules.Twizabadges.Admin' js=1}');">
            <input type="hidden" name="ts_action" value="remove_field" />
            <input type="hidden" name="ts_id" value="{$box.id_ts_badge_field|intval}" />
            <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-link btn-sm"><i class="icon-trash"></i> {l s='Remove this box' d='Modules.Twizabadges.Admin'}</button>
          </form>
        {/if}
      </details>
    {/foreach}

    <details class="ts-box ts-box--new"{if !$ts_boxes} open{/if}>
      <summary class="btn btn-default"><i class="icon-plus"></i> {l s='Add a box' d='Modules.Twizabadges.Admin'}</summary>
      {include file="{$smarty.current_dir}/_box_form.tpl" ts_box=null}
    </details>
  </div>
  {/if}

  {* ─────────────── Assign ─────────────── *}
  {if $ts_can_assign && $ts_badges}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-tag"></i> {l s='Put a badge on something' d='Modules.Twizabadges.Admin'}
    </div>
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
      <input type="hidden" name="ts_action" value="assign" />
      <div class="row">
        <div class="col-lg-4">
          <label>{l s='Badge' d='Modules.Twizabadges.Admin'}</label>
          <select class="form-control" name="ts_id_badge" required="required">
            <option value="">{l s='Choose…' d='Modules.Twizabadges.Admin'}</option>
            {foreach from=$ts_badges item=b}
              <option value="{$b.id_ts_badge|intval}">{$b.code|escape:'html':'UTF-8'}{if $b.name} — {$b.name|escape:'html':'UTF-8'}{/if}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='On a' d='Modules.Twizabadges.Admin'}</label>
          <select class="form-control" name="ts_entity_type" required="required">
            {foreach from=$ts_entity_types item=t}
              <option value="{$t|escape:'html':'UTF-8'}">{$ts_entity_type_labels[$t]|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-2">
          <label>{l s='Its id' d='Modules.Twizabadges.Admin'}</label>
          <input type="number" class="form-control" name="ts_entity_id" min="1" required="required" dir="ltr" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Internal note' d='Modules.Twizabadges.Admin'}</label>
          <input type="text" class="form-control" name="ts_note" maxlength="255" />
        </div>
      </div>
      <div class="ts-actions">
        <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary">
          <i class="icon-tag"></i> {l s='Assign' d='Modules.Twizabadges.Admin'}
        </button>
      </div>
      <p class="ts-note">
        {l s='The badge is checked against what it is meant for, and against the thing actually existing. The name of what you chose appears in the list below, so a wrong id is visible immediately.' d='Modules.Twizabadges.Admin'}
      </p>
    </form>
  </div>
  {/if}

  {* ─────────────── ADR-327 §2 · certificates ending soon ─────────────── *}
  <div class="panel ts-ending">
    <div class="panel-heading">
      <i class="icon-time"></i> {l s='Certificates ending within %days% days' d='Modules.Twizabadges.Admin' sprintf=['%days%' => $ts_warning_days]}
      <span class="badge">{$ts_ending|@count|intval}</span>
    </div>
    {if $ts_ending}
    <p class="ts-note">{l s='When a certificate ends, its badge stops showing and every effect it carries stops with it. Record the renewed certificate before the date.' d='Modules.Twizabadges.Admin'}</p>
    <table class="table ts-table">
      <thead>
        <tr>
          <th>{l s='Badge' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='On' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Certificate' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Ends' d='Modules.Twizabadges.Admin'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      {foreach from=$ts_ending item=e}
        <tr>
          <td><code>{$e.code|escape:'html':'UTF-8'}</code><div>{$e.name|escape:'html':'UTF-8'}</div></td>
          <td><span class="ts-muted">{$e.entity_type_label|escape:'html':'UTF-8'}</span><div>{$e.entity_label|escape:'html':'UTF-8'}</div></td>
          <td>{$e.basis|escape:'html':'UTF-8'}{if $e.evidence_reference}<div><code><bdi>{$e.evidence_reference|escape:'html':'UTF-8'}</bdi></code></div>{/if}</td>
          <td>
            <bdi>{$e.expires_on|escape:'html':'UTF-8'}</bdi>
            {if $e.expiry_state == 'expired'}
              <div class="ts-note-warn">{l s='Ended — the badge no longer shows' d='Modules.Twizabadges.Admin'}</div>
            {else}
              <div class="ts-muted">{l s='%days% day(s) left' d='Modules.Twizabadges.Admin' sprintf=['%days%' => $e.days_left]}</div>
            {/if}
          </td>
          <td class="ts-row-actions">
            {if $ts_can_verify}
              {include file="{$smarty.current_dir}/_renew_form.tpl" ts_id_assignment=$e.id_ts_badge_assignment ts_basis=$e.basis}
            {/if}
          </td>
        </tr>
      {/foreach}
      </tbody>
    </table>
    {else}
    <p class="ts-muted">{l s='No certificate ends in the coming days.' d='Modules.Twizabadges.Admin'}</p>
    {/if}
  </div>

  {* ─────────────── What carries what ─────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-sitemap"></i> {l s='What carries what' d='Modules.Twizabadges.Admin'}
      <span class="badge">{$ts_assignments|@count|intval}</span>
    </div>

    {if $ts_assignments}
    <table class="table ts-table">
      <thead>
        <tr>
          <th>{l s='Badge' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='On' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Seen by customers' d='Modules.Twizabadges.Admin'}</th>
          <th>{l s='Verification' d='Modules.Twizabadges.Admin'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      {foreach from=$ts_assignments item=a}
        <tr>
          <td>
            <code>{$a.code|escape:'html':'UTF-8'}</code>
            {if $a.name}<div>{$a.name|escape:'html':'UTF-8'}</div>{/if}
          </td>
          <td>
            <span class="ts-muted">{$ts_entity_type_labels[$a.entity_type]|escape:'html':'UTF-8'}</span>
            <div{if !$a.entity_exists} class="ts-note-warn"{/if}>{$a.entity_label|escape:'html':'UTF-8'}</div>
            <code>#{$a.entity_id|intval}</code>
          </td>
          <td>{$a.status_label|escape:'html':'UTF-8'}</td>
          <td>
            {if !$a.is_claim}
              <span class="ts-muted">{l s='Not a claim — nothing to verify' d='Modules.Twizabadges.Admin'}</span>
            {elseif $a.has_live_attestation}
              <div>{$a.basis|escape:'html':'UTF-8'}</div>
              {if $a.evidence_reference}<div><code>{$a.evidence_reference|escape:'html':'UTF-8'}</code></div>{/if}
              <div class="ts-muted">
                {l s='Verified on' d='Modules.Twizabadges.Admin'} {$a.approved_at|escape:'html':'UTF-8'}
                {if $a.expires_at} · {l s='until' d='Modules.Twizabadges.Admin'} <bdi>{$a.expires_at|escape:'html':'UTF-8'}</bdi>{/if}
              </div>
              {if $a.expiry_state == 'expired'}<div class="ts-note-warn">{l s='Ended — the badge no longer shows' d='Modules.Twizabadges.Admin'}</div>{elseif $a.expiry_state == 'expiring'}<div class="ts-note-warn">{l s='%days% day(s) left' d='Modules.Twizabadges.Admin' sprintf=['%days%' => $a.days_left]}</div>{/if}
            {elseif $a.withdrawn_at}
              <div class="ts-note-warn">{$a.withdrawn_reason|escape:'html':'UTF-8'}</div>
              <div class="ts-muted">{l s='Withdrawn on' d='Modules.Twizabadges.Admin'} {$a.withdrawn_at|escape:'html':'UTF-8'}</div>
            {else}
              <span class="ts-muted">{l s='Nobody has verified this yet' d='Modules.Twizabadges.Admin'}</span>
            {/if}
          </td>
          <td class="ts-row-actions">
            {if $a.is_claim && $ts_can_verify && !$a.has_live_attestation}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
                <input type="hidden" name="ts_action" value="attest" />
                <input type="hidden" name="ts_id" value="{$a.id_ts_badge_assignment|intval}" />
                <input type="text" class="form-control input-sm" name="ts_basis" required="required"
                       placeholder="{l s='What does this rest on?' d='Modules.Twizabadges.Admin'}" />
                <input type="text" class="form-control input-sm" name="ts_evidence" dir="ltr" required="required"
                       placeholder="{l s='Certificate number or reference' d='Modules.Twizabadges.Admin'}" />
                <input type="date" class="form-control input-sm" name="ts_expires_at" required="required" min="{$ts_today|escape:'html':'UTF-8'}"
                       title="{l s='The date the certificate expires' d='Modules.Twizabadges.Admin'}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary btn-sm">
                  <i class="icon-check"></i> {l s='Verify' d='Modules.Twizabadges.Admin'}
                </button>
              </form>
            {/if}

            {if $a.is_claim && $ts_can_verify && $a.has_live_attestation}
              {include file="{$smarty.current_dir}/_renew_form.tpl" ts_id_assignment=$a.id_ts_badge_assignment ts_basis=$a.basis}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
                <input type="hidden" name="ts_action" value="withdraw" />
                <input type="hidden" name="ts_id" value="{$a.id_ts_badge_assignment|intval}" />
                <input type="text" class="form-control input-sm" name="ts_reason" required="required"
                       placeholder="{l s='Why is it being withdrawn?' d='Modules.Twizabadges.Admin'}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm">
                  <i class="icon-undo"></i> {l s='Withdraw' d='Modules.Twizabadges.Admin'}
                </button>
              </form>
            {/if}

            {if $ts_can_remove && $a.can_unassign}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                <input type="hidden" name="ts_action" value="unassign" />
                <input type="hidden" name="ts_id" value="{$a.id_ts_badge_assignment|intval}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm">
                  <i class="icon-trash"></i> {l s='Take it off' d='Modules.Twizabadges.Admin'}
                </button>
              </form>
            {elseif $ts_can_remove}
              <span class="ts-muted">{l s='Verified once — withdraw instead, so the record survives' d='Modules.Twizabadges.Admin'}</span>
            {/if}
          </td>
        </tr>
      {/foreach}
      </tbody>
    </table>
    {else}
      <p class="ts-intro">{l s='Nothing carries a badge yet.' d='Modules.Twizabadges.Admin'}</p>
    {/if}
  </div>

</div>
