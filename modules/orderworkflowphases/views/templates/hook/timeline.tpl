
{if $owp_timeline && count($owp_timeline) > 0}
<div class="owp-timeline-wrapper {if $owp_is_front}owp-front{else}owp-admin{/if}">
    <div class="panel{if $owp_is_front} card{/if}">
        {if !$owp_is_front}
            <h3><i class="icon-tasks"></i> {l s='Order Workflow Timeline' mod='orderworkflowphases'}</h3>
        {else}
            <div class="card-header" style="padding:15px 20px;">
                <h3 style="margin:0;font-size:16px;font-weight:600;">
                    <i class="material-icons" style="font-size:18px;vertical-align:middle;">timeline</i>
                    {l s='Order Progress' mod='orderworkflowphases'}
                </h3>
            </div>
        {/if}

        {* Horizontal Timeline *}
        {if $owp_style == 'horizontal' || $owp_style == 'compact'}
            <div class="owp-timeline-horizontal {if $owp_style == 'compact'}owp-compact{/if}">
                <div class="owp-timeline-track">
                    {foreach from=$owp_timeline item=step name=steps}
                        <div class="owp-step owp-step-{$step.status}" style="--phase-color:{$step.color};">
                            <div class="owp-step-connector {if $smarty.foreach.steps.first}owp-first{/if} {if $smarty.foreach.steps.last}owp-last{/if}">
                                <div class="owp-connector-line owp-line-left"></div>
                                <div class="owp-step-dot">
                                    {if $step.status == 'completed'}
                                        <i class="icon-check"></i>
                                    {elseif $step.status == 'current'}
                                        <i class="{$step.icon|escape:'html'}"></i>
                                    {elseif $step.status == 'error'}
                                        <i class="icon-times"></i>
                                    {else}
                                        <span class="owp-dot-inner"></span>
                                    {/if}
                                </div>
                                <div class="owp-connector-line owp-line-right"></div>
                            </div>
                            <div class="owp-step-label">
                                <span class="owp-step-name">{$step.name|escape:'html'}</span>
                                {if $step.entered_at && $owp_style != 'compact'}
                                    <span class="owp-step-date">{$step.entered_at|date_format:"%b %d, %H:%M"}</span>
                                {/if}
                                {if $step.duration && $step.status != 'pending'}
                                    <span class="owp-step-duration">{$step.duration}</span>
                                {/if}
                            </div>
                        </div>
                    {/foreach}
                </div>
            </div>
        {/if}

        {* Vertical Timeline *}
        {if $owp_style == 'vertical'}
            <div class="owp-timeline-vertical">
                {foreach from=$owp_timeline item=step name=steps}
                    <div class="owp-vstep owp-vstep-{$step.status}" style="--phase-color:{$step.color};">
                        <div class="owp-vstep-indicator">
                            <div class="owp-vline {if $smarty.foreach.steps.first}owp-vfirst{/if}"></div>
                            <div class="owp-vdot">
                                {if $step.status == 'completed'}
                                    <i class="icon-check"></i>
                                {elseif $step.status == 'current'}
                                    <i class="{$step.icon|escape:'html'}"></i>
                                {elseif $step.status == 'error'}
                                    <i class="icon-times"></i>
                                {else}
                                    <span class="owp-vdot-inner"></span>
                                {/if}
                            </div>
                            <div class="owp-vline owp-vline-bottom {if $smarty.foreach.steps.last}owp-vlast{/if}"></div>
                        </div>
                        <div class="owp-vstep-content">
                            <div class="owp-vstep-header">
                                <strong>{$step.name|escape:'html'}</strong>
                                {if $step.duration && $step.status != 'pending'}
                                    <span class="owp-badge">{$step.duration}</span>
                                {/if}
                            </div>
                            {if $step.description && $step.status == 'current'}
                                <p class="owp-vstep-desc">{$step.description|escape:'html'}</p>
                            {/if}
                            {if $step.entered_at}
                                <small class="text-muted">
                                    {$step.entered_at|date_format:"%b %d, %Y %H:%M"}
                                    {if $step.employee && !$owp_is_front}
                                        &middot; {$step.employee|escape:'html'}
                                    {/if}
                                </small>
                            {/if}
                        </div>
                    </div>
                {/foreach}
            </div>
        {/if}

        {* Admin: Log Details Table *}
        {if !$owp_is_front && $owp_logs && count($owp_logs) > 0}
            <div class="owp-log-details" style="margin-top:15px;">
                <h4 style="cursor:pointer;" onclick="document.getElementById('owp-log-table').style.display = document.getElementById('owp-log-table').style.display === 'none' ? '' : 'none';">
                    <i class="icon-list-alt"></i> {l s='Phase Change History' mod='orderworkflowphases'}
                    <small class="text-muted">({$owp_logs|count} {l s='entries' mod='orderworkflowphases'})</small>
                    <i class="icon-chevron-down pull-right" style="font-size:12px;margin-top:4px;"></i>
                </h4>
                <table class="table table-striped table-condensed" id="owp-log-table" style="display:none;">
                    <thead>
                        <tr>
                            <th>{l s='Date' mod='orderworkflowphases'}</th>
                            <th>{l s='From' mod='orderworkflowphases'}</th>
                            <th></th>
                            <th>{l s='To' mod='orderworkflowphases'}</th>
                            <th>{l s='Status Trigger' mod='orderworkflowphases'}</th>
                            <th>{l s='Employee' mod='orderworkflowphases'}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$owp_logs item=log}
                            <tr>
                                <td>{$log.date_add|date_format:"%Y-%m-%d %H:%M"}</td>
                                <td>
                                    {if $log.phase_from_name}
                                        {$log.phase_from_name|escape:'html'}
                                    {else}
                                        <span class="text-muted">-</span>
                                    {/if}
                                </td>
                                <td><i class="icon-arrow-right" style="color:#999;"></i></td>
                                <td>
                                    <span style="color:{$log.color|escape:'html'};font-weight:600;">
                                        <i class="{$log.icon|escape:'html'}"></i>
                                        {$log.phase_name|escape:'html'}
                                    </span>
                                </td>
                                <td>
                                    {if $log.order_state_name}{$log.order_state_name|escape:'html'}{else}-{/if}
                                </td>
                                <td>
                                    {if $log.employee_name}{$log.employee_name|escape:'html'}{else}-{/if}
                                </td>
                            </tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
        {/if}
    </div>
</div>
{/if}
