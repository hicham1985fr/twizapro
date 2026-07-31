{if $owp_progress && $owp_progress.steps|count > 0}
{* ── Determine current position and name ── *}
{assign var=currentPos value=0}
{assign var=currentName value=''}
{foreach from=$owp_progress.steps item=s}
    {if $s.status == 'current' || $s.status == 'terminated'}
        {assign var=currentPos value=$s.position}
        {assign var=currentName value=$s.name}
    {/if}
{/foreach}

<div class="owp-chevron-bar"
     data-order-id="{$owp_order_id|intval}"
     data-current-stage-name="{$currentName|escape:'html'}">
    {if $owp_progress.is_terminated}
        <div class="owp-chevron-terminated">
            <i class="icon-ban"></i> {l s='LIFECYCLE TERMINATED' mod='orderworkflowphases'}
        </div>
    {/if}
    <div class="owp-chevron-track">
        {foreach from=$owp_progress.steps item=step name=psteps}
            {assign var=isFirst value=$smarty.foreach.psteps.first}
            {assign var=isLast value=$smarty.foreach.psteps.last}
            {assign var=isActive value=false}
            {if $step.status == 'completed' || $step.status == 'current' || $step.status == 'terminated'}
                {assign var=isActive value=true}
            {/if}

            {* ── Interactive state ── *}
            {assign var=interactiveClass value='owp-chevron-disabled'}
            {if $currentPos > 0 && $step.position == $currentPos + 1 && !$owp_progress.is_terminated}
                {assign var=interactiveClass value='owp-chevron-next'}
            {/if}
            {if $step.status == 'current'}
                {assign var=interactiveClass value='owp-chevron-is-current'}
            {/if}

            <div class="owp-chevron-step {if $isActive}owp-chevron-active{else}owp-chevron-pending{/if} {if $step.status == 'current'}owp-chevron-current{/if} {$interactiveClass} {if $isFirst}owp-chevron-first{/if} {if $isLast}owp-chevron-last{/if}"
                 data-stage-id="{$step.id_phase|intval}"
                 data-stage-position="{$step.position|intval}"
                 data-stage-status="{$step.status|escape:'html'}"
                 data-stage-name="{$step.name|escape:'html'}">
                <div class="owp-chevron-body">
                    <span class="owp-chevron-text">{$step.name|escape:'html'}</span>
                </div>
                {if !$isLast}
                    <div class="owp-chevron-arrow {if $isActive}owp-arrow-active{/if}"></div>
                {/if}
            </div>
        {/foreach}
    </div>
</div>

{* ═══════════════════════════════════════════════════════════
   CONFIRMATION MODAL (Bootstrap 5 — no backend wired yet)
   ═══════════════════════════════════════════════════════════ *}
<div class="modal fade" id="owpTransitionModal" tabindex="-1" aria-labelledby="owpTransitionModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header owp-modal-header">
        <h5 class="modal-title" id="owpTransitionModalLabel">
          <i class="icon-exchange" style="margin-right:6px;"></i>
          {l s='Confirm transition' mod='orderworkflowphases'}
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        {* Visual: FROM → TO *}
        <div class="owp-transition-visual">
            <div class="owp-transition-stage owp-transition-from">
                <span class="owp-transition-label">{l s='Current Phase' mod='orderworkflowphases'}</span>
                <span class="owp-transition-name" id="owpFromName">—</span>
            </div>
            <div class="owp-transition-arrow-icon">
                <i class="icon-arrow-right"></i>
            </div>
            <div class="owp-transition-stage owp-transition-to">
                <span class="owp-transition-label">{l s='Next Phase' mod='orderworkflowphases'}</span>
                <span class="owp-transition-name" id="owpToName">—</span>
            </div>
        </div>

        {* Warning *}
        <div class="alert alert-warning owp-transition-warning" style="margin-top:16px;">
            <i class="icon-exclamation-triangle"></i>
            {l s='This action will advance the order to the next phase. This operation will be recorded in the log.' mod='orderworkflowphases'}
        </div>

        {* Error container (hidden by default) *}
        <div class="alert alert-danger owp-transition-error" id="owpTransitionError" style="display:none;">
            <i class="icon-warning-sign"></i>
            <span id="owpTransitionErrorMsg"></span>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
            {l s='Cancel' mod='orderworkflowphases'}
        </button>
        <button type="button" class="btn btn-primary" id="owpConfirmTransition">
            <i class="icon-check" style="margin-right:4px;"></i>
            <span id="owpConfirmBtnText">{l s='Confirm transition' mod='orderworkflowphases'}</span>
            <span id="owpConfirmBtnSpinner" class="spinner-border spinner-border-sm" role="status" style="display:none; margin-left:6px;"></span>
        </button>
      </div>

    </div>
  </div>
</div>
{/if}
