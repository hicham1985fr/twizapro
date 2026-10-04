{* ADR-327 §2 — the renewed certificate: its number and its new end date are
   required; the verification it replaces is withdrawn by the same act. *}
<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
  <input type="hidden" name="ts_action" value="renew" />
  <input type="hidden" name="ts_id" value="{$ts_id_assignment|intval}" />
  <input type="text" class="form-control input-sm" name="ts_basis" required="required" value="{$ts_basis|escape:'html':'UTF-8'}"
         placeholder="{l s='What does this rest on?' d='Modules.Twizabadges.Admin'}" />
  <input type="text" class="form-control input-sm" name="ts_evidence" dir="ltr" required="required"
         placeholder="{l s='New certificate number' d='Modules.Twizabadges.Admin'}" />
  <input type="date" class="form-control input-sm" name="ts_expires_at" required="required" min="{$ts_today|escape:'html':'UTF-8'}" />
  <button type="submit" name="submitTsBadgeAction" value="1" class="btn btn-primary btn-sm">
    <i class="icon-refresh"></i> {l s='Renew' d='Modules.Twizabadges.Admin'}
  </button>
</form>
