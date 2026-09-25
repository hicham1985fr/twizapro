{*
 * TWIZA Solidarity — badges: the catalogue, what carries them, what is verified.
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
      <i class="icon-certificate"></i> {l s='Badges' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_badges|@count|intval}</span>
    </div>
    <p class="ts-intro">
      {l s='A badge is a short word shown to customers on a product, a cooperative or a category. It organises and explains; it never changes a price, a stock figure or who is paid.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <p class="ts-intro">
      {l s='A DESCRIPTION is published as soon as you assign it. A CLAIM is not: it is something TWIZA can be asked to prove, so it stays invisible until somebody verifies it here and records what that verification rests on.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <p class="ts-note">
      {l s='Nothing is inherited. A badge on a category says something about the category, and a badge on a cooperative says something about the cooperative — neither appears on a product. TWIZA is the seller; a cooperative is a supplier shown by name.' d='Modules.Twizasolidarity.Admin'}
    </p>
    {if !$ts_can_verify && $ts_can_assign}
      <p class="ts-note-warn">
        {l s='You may create and assign badges. Making a claim appear to customers needs the verification permission, which you do not have here.' d='Modules.Twizasolidarity.Admin'}
      </p>
    {/if}
  </div>

  {* ─────────────── The catalogue ─────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-list"></i> {l s='The catalogue' d='Modules.Twizasolidarity.Admin'}
    </div>

    {if $ts_badges}
    <table class="table ts-table">
      <thead>
        <tr>
          <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Name' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Applies to' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Kind' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Tone' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Carried by' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Active' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      {foreach from=$ts_badges item=b}
        <tr>
          <td><code>{$b.code|escape:'html':'UTF-8'}</code></td>
          <td>
            {if $b.name}{$b.name|escape:'html':'UTF-8'}
            {else}<em class="ts-muted">{l s='Not named in your language' d='Modules.Twizasolidarity.Admin'}</em>{/if}
            {if $b.missing_languages}
              <div class="ts-note-warn">
                {l s='No name in:' d='Modules.Twizasolidarity.Admin'}
                {foreach from=$b.missing_languages item=iso name=ml}<code>{$iso|escape:'html':'UTF-8'}</code>{if !$smarty.foreach.ml.last}, {/if}{/foreach}
                — {l s='it will not appear on those pages.' d='Modules.Twizasolidarity.Admin'}
              </div>
            {/if}
          </td>
          <td>
            {foreach from=$b.scope_types item=t name=st}{$ts_entity_type_labels[$t]|escape:'html':'UTF-8'}{if !$smarty.foreach.st.last} · {/if}{/foreach}
          </td>
          <td>{$ts_semantics[$b.semantics]|escape:'html':'UTF-8'}</td>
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
                <i class="icon-pencil"></i> {l s='Edit' d='Modules.Twizasolidarity.Admin'}
              </a>
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                <input type="hidden" name="ts_action" value="toggle_badge" />
                <input type="hidden" name="ts_id" value="{$b.id_ts_badge|intval}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm">
                  {if $b.active}{l s='Switch off' d='Modules.Twizasolidarity.Admin'}
                  {else}{l s='Switch on' d='Modules.Twizasolidarity.Admin'}{/if}
                </button>
              </form>
            {/if}
            {if $ts_can_remove && $b.assignment_count == 0}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                <input type="hidden" name="ts_action" value="delete_badge" />
                <input type="hidden" name="ts_id" value="{$b.id_ts_badge|intval}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm">
                  <i class="icon-trash"></i> {l s='Delete' d='Modules.Twizasolidarity.Admin'}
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
        {l s='No badge has been created. This module ships none: what TWIZA says about its own catalogue is a decision, not a default.' d='Modules.Twizasolidarity.Admin'}
      </p>
    {/if}
  </div>

  {* ─────────────── Create or edit ─────────────── *}
  {if $ts_can_assign}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-plus"></i>
      {if $ts_edit}{l s='Edit this badge' d='Modules.Twizasolidarity.Admin'}
      {else}{l s='Create a badge' d='Modules.Twizasolidarity.Admin'}{/if}
    </div>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
      <input type="hidden" name="ts_action" value="save_badge" />
      <input type="hidden" name="ts_id" value="{if $ts_edit}{$ts_edit.id_ts_badge|intval}{else}0{/if}" />

      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Code' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="ts_code" required="required"
                 dir="ltr" placeholder="HANDMADE"
                 value="{if $ts_edit}{$ts_edit.code|escape:'html':'UTF-8'}{/if}" />
          <p class="ts-note">
            {l s='Never shown to a customer. Templates and data name the badge by this, so it keeps working when the wording is improved.' d='Modules.Twizasolidarity.Admin'}
          </p>
        </div>

        <div class="col-lg-3">
          <label>{l s='Applies to' d='Modules.Twizasolidarity.Admin'}</label>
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
          <label>{l s='Kind' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="ts_semantics">
            {foreach from=$ts_semantics key=value item=label}
              <option value="{$value|escape:'html':'UTF-8'}"
                {if $ts_edit && $ts_edit.semantics == $value}selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="ts-note">
            {l s='A claim carried by something cannot be turned back into a description: every waiting assignment would publish at once, unverified.' d='Modules.Twizasolidarity.Admin'}
          </p>
        </div>

        <div class="col-lg-3">
          <label>{l s='Tone' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="ts_tone">
            {foreach from=$ts_tones key=value item=label}
              <option value="{$value|escape:'html':'UTF-8'}"
                {if $ts_edit && $ts_edit.display_tone == $value}selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="ts-note">
            {l s='Emphasis only. Every badge shows its name, so it still reads correctly in greyscale and to a screen reader.' d='Modules.Twizasolidarity.Admin'}
          </p>
        </div>
      </div>

      {foreach from=$ts_languages item=language}
        <div class="row ts-lang-row">
          <div class="col-lg-4">
            <label>{l s='Name' d='Modules.Twizasolidarity.Admin'} — <code>{$language.iso_code|escape:'html':'UTF-8'}</code></label>
            <input type="text" class="form-control" maxlength="64"
                   name="ts_name_{$language.id_lang|intval}"
                   value="{if $ts_edit && isset($ts_edit.translations[$language.id_lang])}{$ts_edit.translations[$language.id_lang].name|escape:'html':'UTF-8'}{/if}" />
          </div>
          <div class="col-lg-8">
            <label>{l s='Short description' d='Modules.Twizasolidarity.Admin'} — <code>{$language.iso_code|escape:'html':'UTF-8'}</code></label>
            <input type="text" class="form-control" maxlength="255"
                   name="ts_description_{$language.id_lang|intval}"
                   value="{if $ts_edit && isset($ts_edit.translations[$language.id_lang])}{$ts_edit.translations[$language.id_lang].short_description|escape:'html':'UTF-8'}{/if}" />
          </div>
        </div>
      {/foreach}

      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Position' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" class="form-control" name="ts_position" min="0"
                 value="{if $ts_edit}{$ts_edit.position|intval}{else}0{/if}" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Icon' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="ts_icon">
            {foreach from=$ts_icons key=value item=label}
              <option value="{$value|escape:'html':'UTF-8'}"
                {if $ts_edit && $ts_edit.display_icon == $value}selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="ts-note">
            {l s='A closed list. A shape must never say what the name does not, so it appears only once the badge is published.' d='Modules.Twizasolidarity.Admin'}
          </p>
        </div>
        <div class="col-lg-3">
          <label>{l s='Active' d='Modules.Twizasolidarity.Admin'}</label>
          <div class="checkbox">
            <label>
              <input type="checkbox" name="ts_active" value="1"
                {if !$ts_edit || $ts_edit.active}checked="checked"{/if} />
              {l s='Shown wherever it is assigned' d='Modules.Twizasolidarity.Admin'}
            </label>
          </div>
        </div>
      </div>

      <div class="ts-actions">
        <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary">
          <i class="icon-save"></i> {l s='Save the badge' d='Modules.Twizasolidarity.Admin'}
        </button>
        {if $ts_edit}
          <a class="btn btn-default" href="{$ts_form_action|escape:'html':'UTF-8'}">
            {l s='Cancel' d='Modules.Twizasolidarity.Admin'}
          </a>
        {/if}
      </div>
    </form>
  </div>
  {/if}

  {* ─────────────── Assign ─────────────── *}
  {if $ts_can_assign && $ts_badges}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-tag"></i> {l s='Put a badge on something' d='Modules.Twizasolidarity.Admin'}
    </div>
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
      <input type="hidden" name="ts_action" value="assign" />
      <div class="row">
        <div class="col-lg-4">
          <label>{l s='Badge' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="ts_id_badge" required="required">
            <option value="">{l s='Choose…' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_badges item=b}
              <option value="{$b.id_ts_badge|intval}">{$b.code|escape:'html':'UTF-8'}{if $b.name} — {$b.name|escape:'html':'UTF-8'}{/if}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='On a' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="ts_entity_type" required="required">
            {foreach from=$ts_entity_types item=t}
              <option value="{$t|escape:'html':'UTF-8'}">{$ts_entity_type_labels[$t]|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-2">
          <label>{l s='Its id' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" class="form-control" name="ts_entity_id" min="1" required="required" dir="ltr" />
        </div>
        <div class="col-lg-3">
          <label>{l s='Internal note' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="ts_note" maxlength="255" />
        </div>
      </div>
      <div class="ts-actions">
        <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary">
          <i class="icon-tag"></i> {l s='Assign' d='Modules.Twizasolidarity.Admin'}
        </button>
      </div>
      <p class="ts-note">
        {l s='The badge is checked against what it is meant for, and against the thing actually existing. The name of what you chose appears in the list below, so a wrong id is visible immediately.' d='Modules.Twizasolidarity.Admin'}
      </p>
    </form>
  </div>
  {/if}

  {* ─────────────── What carries what ─────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-sitemap"></i> {l s='What carries what' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_assignments|@count|intval}</span>
    </div>

    {if $ts_assignments}
    <table class="table ts-table">
      <thead>
        <tr>
          <th>{l s='Badge' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='On' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Seen by customers' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Verification' d='Modules.Twizasolidarity.Admin'}</th>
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
              <span class="ts-muted">{l s='Not a claim — nothing to verify' d='Modules.Twizasolidarity.Admin'}</span>
            {elseif $a.has_live_attestation}
              <div>{$a.basis|escape:'html':'UTF-8'}</div>
              {if $a.evidence_reference}<div><code>{$a.evidence_reference|escape:'html':'UTF-8'}</code></div>{/if}
              <div class="ts-muted">
                {l s='Verified on' d='Modules.Twizasolidarity.Admin'} {$a.approved_at|escape:'html':'UTF-8'}
                {if $a.expires_at} · {l s='until' d='Modules.Twizasolidarity.Admin'} {$a.expires_at|escape:'html':'UTF-8'}{/if}
              </div>
            {elseif $a.withdrawn_at}
              <div class="ts-note-warn">{$a.withdrawn_reason|escape:'html':'UTF-8'}</div>
              <div class="ts-muted">{l s='Withdrawn on' d='Modules.Twizasolidarity.Admin'} {$a.withdrawn_at|escape:'html':'UTF-8'}</div>
            {else}
              <span class="ts-muted">{l s='Nobody has verified this yet' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </td>
          <td class="ts-row-actions">
            {if $a.is_claim && $ts_can_verify && !$a.has_live_attestation}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
                <input type="hidden" name="ts_action" value="attest" />
                <input type="hidden" name="ts_id" value="{$a.id_ts_badge_assignment|intval}" />
                <input type="text" class="form-control input-sm" name="ts_basis" required="required"
                       placeholder="{l s='What does this rest on?' d='Modules.Twizasolidarity.Admin'}" />
                <input type="text" class="form-control input-sm" name="ts_evidence" dir="ltr"
                       placeholder="{l s='Where the document is' d='Modules.Twizasolidarity.Admin'}" />
                <input type="date" class="form-control input-sm" name="ts_expires_at" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary btn-sm">
                  <i class="icon-check"></i> {l s='Verify' d='Modules.Twizasolidarity.Admin'}
                </button>
              </form>
            {/if}

            {if $a.is_claim && $ts_can_verify && $a.has_live_attestation}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
                <input type="hidden" name="ts_action" value="withdraw" />
                <input type="hidden" name="ts_id" value="{$a.id_ts_badge_assignment|intval}" />
                <input type="text" class="form-control input-sm" name="ts_reason" required="required"
                       placeholder="{l s='Why is it being withdrawn?' d='Modules.Twizasolidarity.Admin'}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm">
                  <i class="icon-undo"></i> {l s='Withdraw' d='Modules.Twizasolidarity.Admin'}
                </button>
              </form>
            {/if}

            {if $ts_can_remove && $a.can_unassign}
              <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                <input type="hidden" name="ts_action" value="unassign" />
                <input type="hidden" name="ts_id" value="{$a.id_ts_badge_assignment|intval}" />
                <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-default btn-sm">
                  <i class="icon-trash"></i> {l s='Take it off' d='Modules.Twizasolidarity.Admin'}
                </button>
              </form>
            {elseif $ts_can_remove}
              <span class="ts-muted">{l s='Verified once — withdraw instead, so the record survives' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </td>
        </tr>
      {/foreach}
      </tbody>
    </table>
    {else}
      <p class="ts-intro">{l s='Nothing carries a badge yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

</div>
