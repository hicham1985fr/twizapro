<div class="tab-pane" id="owpAuditPanel" role="tabpanel">
    <div class="card">
        <div class="card-header">
            <h3 class="card-header-title">{l s='Status History' mod='orderworkflowphases'}</h3>
        </div>
        <div class="card-body" style="padding:20px 25px;">
            {if $owp_audit_log && count($owp_audit_log) > 0}
                <div class="owp-history-timeline">
                    {foreach from=$owp_audit_log item=evt name=evts}
                        <div class="owp-history-entry">
                            <div class="owp-history-dot-wrap">
                                <div class="owp-history-dot"></div>
                                {if !$smarty.foreach.evts.last}
                                    <div class="owp-history-line"></div>
                                {/if}
                            </div>
                            <div class="owp-history-content">
                                <div class="owp-history-meta">
                                    {$evt.date_add|date_format:"%Y-%m-%d %H:%M"}
                                    &bull;
                                    {if $evt.employee_name}
                                        {$evt.employee_name|escape:'html'}
                                        {if $evt.employee_profile} ({$evt.employee_profile|escape:'html'}){/if}
                                    {else}
                                        System
                                    {/if}
                                </div>
                                <div class="owp-history-card">
                                    {if $evt.state_from_name}
                                        {l s='changed status from' mod='orderworkflowphases'}
                                        {$evt.id_state_from|intval} - {$evt.state_from_name|escape:'html'}
                                        {l s='to' mod='orderworkflowphases'}
                                        {$evt.id_state_to|intval} - {$evt.state_to_name|escape:'html'}
                                    {elseif $evt.state_to_name}
                                        {l s='changed status to' mod='orderworkflowphases'}
                                        {$evt.id_state_to|intval} - {$evt.state_to_name|escape:'html'}
                                    {else}
                                        {l s='Workflow event' mod='orderworkflowphases'}
                                    {/if}
                                </div>
                            </div>
                        </div>
                    {/foreach}
                </div>
            {else}
                <div class="alert alert-info">
                    {l s='No events recorded for this order.' mod='orderworkflowphases'}
                </div>
            {/if}
        </div>
    </div>
</div>
