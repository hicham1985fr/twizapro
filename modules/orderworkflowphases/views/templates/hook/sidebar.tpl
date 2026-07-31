
<div class="card owp-sidebar-widget">
    <div class="card-header">
        <h3 class="card-header-title">
            {l s='Workflow Phase' mod='orderworkflowphases'}
        </h3>
    </div>
    <div class="card-body">
        {if $owp_is_terminated|default:false}
            <div class="owp-terminated-notice text-center" style="padding:15px;">
                <div style="font-size:36px;color:#e74c3c;margin-bottom:8px;"><i class="icon-ban"></i></div>
                <h4 style="color:#e74c3c;margin:0 0 5px;">{l s='Lifecycle Terminated' mod='orderworkflowphases'}</h4>
                <p class="text-muted" style="font-size:12px;margin:0;">{l s='This order lifecycle has ended. No further phase transitions are allowed.' mod='orderworkflowphases'}</p>
            </div>
        {elseif $owp_current_phase}
            <div class="owp-current-phase text-center" style="margin-bottom:15px;">
                <div class="owp-phase-icon-large" style="background:{$owp_current_phase->color|escape:'html'};">
                    <i class="{$owp_current_phase->icon|escape:'html'}"></i>
                </div>
                <h4 style="color:{$owp_current_phase->color|escape:'html'};margin:10px 0 5px;">
                    {$owp_current_phase->name|escape:'html'}
                </h4>
                {if $owp_current_phase->description}
                    <p class="text-muted" style="font-size:12px;">{$owp_current_phase->description|escape:'html'}</p>
                {/if}
            </div>

            {if $owp_next_phases && count($owp_next_phases) > 0}
                <div class="owp-next-phases">
                    <small class="text-muted text-uppercase" style="font-weight:600;">
                        {l s='Allowed Next Phases' mod='orderworkflowphases'}
                    </small>
                    <div class="owp-next-list" style="margin-top:8px;">
                        {foreach from=$owp_next_phases item=next}
                            <span class="owp-next-badge" style="border-color:{$next.color|escape:'html'};color:{$next.color|escape:'html'};">
                                <i class="{$next.icon|escape:'html'}"></i> {$next.name|escape:'html'}
                            </span>
                        {/foreach}
                    </div>
                </div>
            {/if}
        {else}
            <div class="text-center text-muted" style="padding:15px;">
                <i class="icon-info-circle" style="font-size:24px;display:block;margin-bottom:8px;"></i>
                {l s='No workflow phase assigned yet.' mod='orderworkflowphases'}<br>
                <small>{l s='Change the order status to trigger a phase assignment.' mod='orderworkflowphases'}</small>
            </div>
        {/if}
    </div>
</div>
