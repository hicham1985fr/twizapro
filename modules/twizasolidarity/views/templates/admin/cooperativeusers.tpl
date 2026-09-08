{*
 * TWIZA Solidarity — cooperative accounts (SSP-1).
 *
 * An employee grants and revokes cooperative memberships here. No cooperative
 * can reach this screen, and SSP-1 ships no screen that a cooperative can
 * reach at all.
 *
 * No business logic lives in this file. "Would this membership resolve today"
 * is decided in the controller from the same three cooperative conditions the
 * resolver applies, and arrives here as a boolean.
 *}

<div class="ts-admin ts-coop-users">

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-user"></i> {l s='Cooperative accounts' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_active_count|intval}</span>
    </div>
    {* A membership is a tenant link. Whether anybody can SIGN IN to it is a
       second question this screen never asked: 194 of 196 pointed at an
       address on a reserved domain, with the customer switched off. *}
    {if $ts_reachable_count < $ts_active_count}
      <p class="ts-note-warn">
        {l s='%1$d of these %2$d memberships can actually be signed in to. The rest point at a placeholder address nothing can deliver to. Invite them below.' sprintf=[$ts_reachable_count, $ts_active_count] d='Modules.Twizasolidarity.Admin'}
      </p>
    {/if}
    <p class="ts-intro">
      {l s='A cooperative account is an existing store customer who is allowed to act for one cooperative. It is not a Back Office account, it carries no password of its own, and it grants nothing beyond that cooperative.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <p class="ts-intro">
      {l s='Mapping is explicit. Nothing here is inferred from a matching email address, name or phone number, and no membership is ever created by an upgrade.' d='Modules.Twizasolidarity.Admin'}
    </p>
  </div>

  {* ─────────────── Invite a cooperative to sign in ─────────────── *}
  {if $ts_can_edit}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-envelope"></i> {l s='Invite a cooperative to sign in' d='Modules.Twizasolidarity.Admin'}
    </div>
    <p class="ts-intro">
      {l s='This is the step that turns a membership into an account somebody can use. The cooperative receives a link and chooses its own password — TWIZA never sets one, never sees one and never sends one.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <p class="ts-intro">
      {l s='The address is typed here because the module does not know it: no cooperative record carries one. Nothing is matched or guessed — you are naming the person who may act for this cooperative.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
      <div class="row">
        <div class="col-lg-4">
          <label>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</label>
          <select class="form-control" name="invite_id_ts_cooperative" required="required">
            <option value="">{l s='Choose…' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_cooperatives item=c}
              <option value="{$c.id_ts_cooperative|intval}">{$c.code|escape:'html':'UTF-8'} — {$c.legal_name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-4">
          <label>{l s='Email address' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="email" class="form-control" name="invite_email" required="required"
                 placeholder="contact@cooperative.ma" />
        </div>
        <div class="col-lg-2">
          <label>{l s='First name' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="invite_firstname" required="required" />
        </div>
        <div class="col-lg-2">
          <label>{l s='Last name' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="invite_lastname" required="required" />
        </div>
      </div>
      <div class="ts-actions">
        <button type="submit" name="submitTsMembershipInvite" value="1" class="btn btn-primary">
          <i class="icon-envelope"></i> {l s='Send the invitation' d='Modules.Twizasolidarity.Admin'}
        </button>
      </div>
      <p class="ts-note">
        {l s='The link expires after 24 hours. A cooperative that already has a working account is refused here — reset its password from the customer screen instead.' d='Modules.Twizasolidarity.Admin'}
      </p>
    </form>
  </div>
  {/if}

  {* ─────────────── Look up a customer before granting ─────────────── *}
  {if $ts_can_edit}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-search"></i> {l s='Check a customer first' d='Modules.Twizasolidarity.Admin'}
    </div>
    <p class="ts-intro">
      {l s='A membership is created from an id typed into a box, and a typo in that box gives a stranger the run of a cooperative. Look the id up before you grant it. This is not a search by name — the mapping must stay deliberate.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-filter-form">
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Customer ID' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" min="1" class="form-control" name="ts_lookup_customer"
                 value="{if $ts_lookup}{$ts_lookup.id|intval}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>&nbsp;</label>
          <button type="submit" class="btn btn-default form-control">{l s='Look up' d='Modules.Twizasolidarity.Admin'}</button>
        </div>
      </div>
    </form>

    {if $ts_lookup}
      {if !$ts_lookup.found}
        <p class="alert alert-warning">{l s='No such customer, or the account has been deleted.' d='Modules.Twizasolidarity.Admin'}</p>
      {else}
        <table class="table">
          <tr><th>{l s='Customer' d='Modules.Twizasolidarity.Admin'}</th>
              <td>#{$ts_lookup.id|intval} — {$ts_lookup.name|escape:'html':'UTF-8'} &lt;{$ts_lookup.email|escape:'html':'UTF-8'}&gt;</td></tr>
          <tr><th>{l s='Account state' d='Modules.Twizasolidarity.Admin'}</th>
              <td>{if $ts_lookup.active}{l s='active' d='Modules.Twizasolidarity.Admin'}{else}{l s='disabled' d='Modules.Twizasolidarity.Admin'}{/if}</td></tr>
          <tr><th>{l s='Cooperative access' d='Modules.Twizasolidarity.Admin'}</th>
              <td>
                {if $ts_lookup.has_active_membership}
                  <span class="badge badge-warning">{$ts_lookup.membership_cooperative|escape:'html':'UTF-8'} ({$ts_lookup.membership_role|escape:'html':'UTF-8'})</span>
                  <small class="text-muted">{l s='One customer may act for one cooperative. Revoke this before granting another.' d='Modules.Twizasolidarity.Admin'}</small>
                {else}
                  <span class="badge badge-success">{l s='none — free to link' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              </td></tr>
        </table>
      {/if}
    {/if}
  </div>
  {/if}

  {* ─────────────── Grant ─────────────── *}
  {if $ts_can_edit}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-plus"></i> {l s='Grant access' d='Modules.Twizasolidarity.Admin'}
    </div>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Customer ID' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" min="1" class="form-control" name="id_customer" required />
          <p class="help-block">{l s='The PrestaShop customer, by id. The customer must already exist.' d='Modules.Twizasolidarity.Admin'}</p>
        </div>
        <div class="col-lg-4">
          <label>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</label>
          <select name="id_ts_cooperative" class="form-control" required>
            <option value="">{l s='Choose…' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_cooperatives item=coop}
              <option value="{$coop.id_ts_cooperative|intval}">
                {$coop.code|escape:'html':'UTF-8'} — {$coop.legal_name|escape:'html':'UTF-8'}
              </option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-2">
          <label>{l s='Role' d='Modules.Twizasolidarity.Admin'}</label>
          <select name="role" class="form-control">
            {foreach from=$ts_roles key=roleKey item=roleLabel}
              <option value="{$roleKey|escape:'html':'UTF-8'}"{if $roleKey == $ts_default_role} selected="selected"{/if}>
                {$roleLabel|escape:'html':'UTF-8'}
              </option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='Note' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="note" maxlength="255" />
        </div>
      </div>
      <div class="panel-footer">
        <button type="submit" name="submitTsMembershipGrant" class="btn btn-default pull-right">
          <i class="process-icon-save"></i> {l s='Grant' d='Modules.Twizasolidarity.Admin'}
        </button>
      </div>
    </form>
  </div>
  {/if}

  {* ─────────────── Memberships ─────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-list"></i> {l s='Memberships' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_member_total|intval}</span>
    </div>

    <p class="ts-intro">
      {l s='"Active, but does not resolve" means the membership itself is fine and the cooperative is not yet approved, verified and active. The account cannot open its space until the cooperative is.' d='Modules.Twizasolidarity.Admin'}
    </p>

    {* Nothing narrowed this list and nothing stopped it, so handing one
       cooperative its account meant scrolling past a hundred others. The
       filter takes an exact customer id or a cooperative — never an email
       and never a person's name, because granting must stay deliberate. *}
    <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-filters">
      <input type="hidden" name="controller" value="AdminTsCooperativeUsers" />
      <input type="hidden" name="token" value="{$smarty.get.token|escape:'html':'UTF-8'}" />

      <input type="text" class="form-control" name="filter_cooperative"
             placeholder="{l s='Cooperative code or name' d='Modules.Twizasolidarity.Admin'}"
             value="{$ts_member_filters.cooperative|escape:'html':'UTF-8'}" />

      <input type="number" min="1" class="form-control" name="filter_customer"
             placeholder="{l s='Customer ID' d='Modules.Twizasolidarity.Admin'}"
             value="{if $ts_member_filters.id_customer}{$ts_member_filters.id_customer|intval}{/if}" />

      <select class="form-control" name="filter_state">
        <option value="">{l s='Any state' d='Modules.Twizasolidarity.Admin'}</option>
        <option value="active"{if $ts_member_filters.state == 'active'} selected="selected"{/if}>{l s='Active' d='Modules.Twizasolidarity.Admin'}</option>
        <option value="revoked"{if $ts_member_filters.state == 'revoked'} selected="selected"{/if}>{l s='Revoked' d='Modules.Twizasolidarity.Admin'}</option>
      </select>

      <button type="submit" class="btn btn-default">
        <i class="icon-search"></i> {l s='Filter' d='Modules.Twizasolidarity.Admin'}
      </button>

      {if $ts_member_filters.cooperative || $ts_member_filters.id_customer || $ts_member_filters.state}
        <a class="btn btn-default" href="{$ts_form_action|escape:'html':'UTF-8'}">{l s='Clear' d='Modules.Twizasolidarity.Admin'}</a>
      {/if}
    </form>

    {* Two different silences. "Nothing has been granted yet" is the
       expected state of a new install; "nothing matches" is a filter the
       reader can clear. Telling the second as the first sends somebody
       looking for a membership that is one click away. *}
    {if $ts_member_total == 0 && !$ts_member_filters.cooperative && !$ts_member_filters.id_customer && !$ts_member_filters.state}
      <p class="ts-empty">
        {l s='No cooperative account exists yet. That is the expected state until somebody is deliberately given one.' d='Modules.Twizasolidarity.Admin'}
      </p>
    {else}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Customer' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Role' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='State' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Granted' d='Modules.Twizasolidarity.Admin'}</th>
            {if $ts_can_edit}<th></th>{/if}
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_memberships item=m}
            <tr>
              <td class="ts-account">
                <span class="ts-account-id">#{$m.id_customer|intval}</span>
                {if $m.customer_name}<span class="ts-account-name">{$m.customer_name|escape:'html':'UTF-8'}</span>{/if}
                {if !$m.customer_active}<span class="badge badge-warning">{l s='Account disabled' d='Modules.Twizasolidarity.Admin'}</span>{/if}
                {if $m.customer_email}<div><code class="ts-origin">{$m.customer_email|escape:'html':'UTF-8'}</code></div>{/if}
              </td>
              <td>
                {$m.cooperative_code|escape:'html':'UTF-8'}
                <small class="text-muted">{$m.cooperative_name|escape:'html':'UTF-8'}</small>
              </td>
              <td>{$m.role_label|escape:'html':'UTF-8'}</td>
              <td>
                {if !$m.active}
                  <span class="badge badge-danger">{l s='Revoked' d='Modules.Twizasolidarity.Admin'}</span>
                  {if $m.revoked_at}<small>{$m.revoked_at|escape:'html':'UTF-8'}</small>{/if}
                  {if $m.revoke_reason}<small class="text-muted">{$m.revoke_reason|escape:'html':'UTF-8'}</small>{/if}
                {elseif !$m.resolves}
                  {* The reason was printed in full on every one of these rows,
                     and it is the same sentence each time. It is stated once,
                     above the table. *}
                  <span class="badge badge-warning">{l s='Does not resolve' d='Modules.Twizasolidarity.Admin'}</span>
                {elseif !$m.reachable}
                  {* Resolves perfectly and still cannot be signed in to. *}
                  <span class="badge badge-warning">{l s='Placeholder — cannot sign in' d='Modules.Twizasolidarity.Admin'}</span>
                {else}
                  <span class="badge badge-success">{l s='Active' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              </td>
              <td>
                {$m.granted_at|escape:'html':'UTF-8'}
                <small class="text-muted">
                  {l s='by employee' d='Modules.Twizasolidarity.Admin'}
                  {if $m.granted_by_name}{$m.granted_by_name|escape:'html':'UTF-8'}{else}#{$m.granted_by|intval}{/if}
                </small>
              </td>
              {if $ts_can_edit}
                <td class="text-right">
                  {if $m.active}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                      <input type="hidden" name="id_customer" value="{$m.id_customer|intval}" />
                      <input type="hidden" name="id_ts_cooperative" value="{$m.id_cooperative|intval}" />
                      <input type="text" name="revoke_reason" class="form-control input-sm"
                             placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" maxlength="255" />
                      <button type="submit" name="submitTsMembershipRevoke" class="btn btn-xs btn-danger">
                        {l s='Revoke' d='Modules.Twizasolidarity.Admin'}
                      </button>
                    </form>
                  {else}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                      <input type="hidden" name="id_customer" value="{$m.id_customer|intval}" />
                      <input type="hidden" name="id_ts_cooperative" value="{$m.id_cooperative|intval}" />
                      <input type="hidden" name="role" value="{$m.role|escape:'html':'UTF-8'}" />
                      <button type="submit" name="submitTsMembershipGrant" class="btn btn-xs btn-default">
                        {l s='Restore' d='Modules.Twizasolidarity.Admin'}
                      </button>
                    </form>
                  {/if}
                </td>
              {/if}
            </tr>
          {foreachelse}
            <tr><td colspan="6">{l s='No membership matches these filters.' d='Modules.Twizasolidarity.Admin'}</td></tr>
          {/foreach}
        </tbody>
      </table>

      <div class="ts-pager">
        <span class="ts-pager-state">
          {if $ts_member_total > 0}
            {l s='Memberships %first% to %last% of %total%' sprintf=['%first%' => ($ts_member_page - 1) * $ts_member_page_size + 1, '%last%' => ($ts_member_page - 1) * $ts_member_page_size + $ts_member_shown, '%total%' => $ts_member_total] d='Modules.Twizasolidarity.Admin'}
          {/if}
        </span>

        {if $ts_member_pages > 1}
          <span class="ts-pager-nav">
            {if $ts_member_page > 1}
              <a class="btn btn-default btn-sm" href="{$ts_member_page_url|escape:'html':'UTF-8'}&amp;member_page={$ts_member_page - 1}">{l s='Previous' d='Modules.Twizasolidarity.Admin'}</a>
            {else}
              <span class="btn btn-default btn-sm disabled">{l s='Previous' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}

            <span class="ts-pager-page">
              {l s='Page %page% of %pages%' sprintf=['%page%' => $ts_member_page, '%pages%' => $ts_member_pages] d='Modules.Twizasolidarity.Admin'}
            </span>

            {if $ts_member_page < $ts_member_pages}
              <a class="btn btn-default btn-sm" href="{$ts_member_page_url|escape:'html':'UTF-8'}&amp;member_page={$ts_member_page + 1}">{l s='Next' d='Modules.Twizasolidarity.Admin'}</a>
            {else}
              <span class="btn btn-default btn-sm disabled">{l s='Next' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </span>
        {/if}
      </div>
    {/if}
  </div>

  {* ─────────────── Audit ─────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-lock"></i> {l s='Access audit trail' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_audit_total|intval}</span>
    </div>
    <p class="ts-intro">
      {l s='Append-only. Nothing in the module updates or deletes one of these rows. Refusals are recorded as well as grants, because the question after an incident is what was turned away.' d='Modules.Twizasolidarity.Admin'}
      {if $ts_audit_denied > 0}
        <strong>{l s='Refusals so far:' d='Modules.Twizasolidarity.Admin'} {$ts_audit_denied|intval}</strong>
      {/if}
    </p>

    {if $ts_audit_events|@count == 0}
      <p class="ts-empty">{l s='No access event has been recorded yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {else}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='When' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Action' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Customer' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Outcome' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_audit_events item=e}
            <tr>
              <td>{$e.occurred_at|escape:'html':'UTF-8'}</td>
              <td><code>{$e.action|escape:'html':'UTF-8'}</code></td>
              <td>{if $e.id_customer}#{$e.id_customer|intval}{else}—{/if}</td>
              <td>{if $e.id_ts_cooperative}#{$e.id_ts_cooperative|intval}{else}—{/if}</td>
              <td>
                {if $e.outcome == 'denied'}
                  <span class="badge badge-danger">{$e.outcome|escape:'html':'UTF-8'}</span>
                {else}
                  <span class="badge">{$e.outcome|escape:'html':'UTF-8'}</span>
                {/if}
              </td>
              <td><small>{$e.reason|escape:'html':'UTF-8'}</small></td>
            </tr>
          {foreachelse}
            <tr><td colspan="6">{l s='No membership matches these filters.' d='Modules.Twizasolidarity.Admin'}</td></tr>
          {/foreach}
        </tbody>
      </table>

      <div class="ts-pager">
        <span class="ts-pager-state">
          {if $ts_member_total > 0}
            {l s='Memberships %first% to %last% of %total%' sprintf=['%first%' => ($ts_member_page - 1) * $ts_member_page_size + 1, '%last%' => ($ts_member_page - 1) * $ts_member_page_size + $ts_member_shown, '%total%' => $ts_member_total] d='Modules.Twizasolidarity.Admin'}
          {/if}
        </span>

        {if $ts_member_pages > 1}
          <span class="ts-pager-nav">
            {if $ts_member_page > 1}
              <a class="btn btn-default btn-sm" href="{$ts_member_page_url|escape:'html':'UTF-8'}&amp;member_page={$ts_member_page - 1}">{l s='Previous' d='Modules.Twizasolidarity.Admin'}</a>
            {else}
              <span class="btn btn-default btn-sm disabled">{l s='Previous' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}

            <span class="ts-pager-page">
              {l s='Page %page% of %pages%' sprintf=['%page%' => $ts_member_page, '%pages%' => $ts_member_pages] d='Modules.Twizasolidarity.Admin'}
            </span>

            {if $ts_member_page < $ts_member_pages}
              <a class="btn btn-default btn-sm" href="{$ts_member_page_url|escape:'html':'UTF-8'}&amp;member_page={$ts_member_page + 1}">{l s='Next' d='Modules.Twizasolidarity.Admin'}</a>
            {else}
              <span class="btn btn-default btn-sm disabled">{l s='Next' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </span>
        {/if}
      </div>
    {/if}
  </div>

</div>
