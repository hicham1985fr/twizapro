<div class="owp-dashboard">
    {* Enforcement Status Bar *}
    <div class="panel owp-status-bar">
        <div class="row">
            <div class="col-lg-6">
                <h3 style="margin:5px 0"><i class="icon-dashboard"></i> {l s='Workflow Dashboard v2' mod='orderworkflowphases'}</h3>
            </div>
            <div class="col-lg-6 text-right" style="padding-top:8px">
                {if $owp_enforce_workflow}
                    <span class="label label-success" style="font-size:12px;margin-right:5px"><i class="icon-shield"></i> {l s='Workflow Enforced' mod='orderworkflowphases'}</span>
                {else}
                    <span class="label label-default" style="font-size:12px;margin-right:5px"><i class="icon-eye"></i> {l s='Passive Mode' mod='orderworkflowphases'}</span>
                {/if}
                {if $owp_enforce_permissions}
                    <span class="label label-success" style="font-size:12px"><i class="icon-lock"></i> {l s='Permissions ON' mod='orderworkflowphases'}</span>
                {else}
                    <span class="label label-default" style="font-size:12px"><i class="icon-unlock"></i> {l s='Permissions OFF' mod='orderworkflowphases'}</span>
                {/if}
            </div>
        </div>
    </div>

    {* Stats Cards *}
    <div class="row">
        <div class="col-lg-2 col-md-4">
            <div class="panel owp-stat-card text-center">
                <div class="owp-stat-icon" style="color:#3498db"><i class="icon-tasks"></i></div>
                <div class="owp-stat-value">{$owp_phase_count|intval}</div>
                <div class="owp-stat-label">{l s='Active Phases' mod='orderworkflowphases'}</div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4">
            <div class="panel owp-stat-card text-center">
                <div class="owp-stat-icon" style="color:#f39c12"><i class="icon-exchange"></i></div>
                <div class="owp-stat-value">{$owp_mapping_count|intval}</div>
                <div class="owp-stat-label">{l s='Status Mappings' mod='orderworkflowphases'}</div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4">
            <div class="panel owp-stat-card text-center">
                <div class="owp-stat-icon" style="color:#2ecc71"><i class="icon-shopping-cart"></i></div>
                <div class="owp-stat-value">{$owp_total_tracked_orders|intval}</div>
                <div class="owp-stat-label">{l s='Tracked Orders' mod='orderworkflowphases'}</div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4">
            <div class="panel owp-stat-card text-center">
                <div class="owp-stat-icon" style="color:#9b59b6"><i class="icon-list-alt"></i></div>
                <div class="owp-stat-value">{$owp_total_transitions|intval}</div>
                <div class="owp-stat-label">{l s='Total Events' mod='orderworkflowphases'}</div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4">
            <div class="panel owp-stat-card text-center">
                <div class="owp-stat-icon" style="color:#e74c3c"><i class="icon-ban"></i></div>
                <div class="owp-stat-value">{$owp_denied_count|intval}</div>
                <div class="owp-stat-label">{l s='Denied' mod='orderworkflowphases'}</div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4">
            <div class="panel owp-stat-card text-center">
                <div class="owp-stat-icon" style="color:#c0392b"><i class="icon-stop"></i></div>
                <div class="owp-stat-value">{$owp_terminated_orders|intval}</div>
                <div class="owp-stat-label">{l s='Terminated' mod='orderworkflowphases'}</div>
            </div>
        </div>
    </div>

    {* Phase Distribution *}
    {if $owp_phase_distribution && count($owp_phase_distribution) > 0}
    <div class="panel">
        <h3><i class="icon-bar-chart"></i> {l s='Current Phase Distribution' mod='orderworkflowphases'}</h3>
        {assign var=maxCount value=1}
        {foreach from=$owp_phase_distribution item=pd}
            {if $pd.order_count > $maxCount}{assign var=maxCount value=$pd.order_count}{/if}
        {/foreach}
        {foreach from=$owp_phase_distribution item=pd}
            {assign var=pct value=0}
            {if $maxCount > 0}{math equation="round(x/y*100)" x=$pd.order_count y=$maxCount assign=pct}{/if}
            <div class="owp-dist-row" style="margin-bottom:8px;">
                <div class="row">
                    <div class="col-lg-3">
                        <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:{$pd.color|escape:'html'};margin-right:5px;vertical-align:middle;"></span>
                        <i class="{$pd.icon|escape:'html'}" style="margin-right:3px"></i>
                        {$pd.name|escape:'html'}
                    </div>
                    <div class="col-lg-7">
                        <div class="progress" style="margin:4px 0;height:20px;">
                            <div class="progress-bar" style="width:{$pct}%;background-color:{$pd.color|escape:'html'};" role="progressbar">
                                {$pd.order_count|intval}
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-2 text-right"><strong>{$pd.order_count|intval}</strong> {l s='orders' mod='orderworkflowphases'}</div>
                </div>
            </div>
        {/foreach}
    </div>
    {/if}

    {* Avg Phase Time *}
    {if $owp_avg_phase_time && count($owp_avg_phase_time) > 0}
    <div class="panel">
        <h3><i class="icon-clock-o"></i> {l s='Average Time in Phase' mod='orderworkflowphases'}</h3>
        <table class="table table-striped">
            <thead><tr><th>{l s='Phase' mod='orderworkflowphases'}</th><th class="text-right">{l s='Avg Time' mod='orderworkflowphases'}</th></tr></thead>
            <tbody>
            {foreach from=$owp_avg_phase_time item=at}
                <tr>
                    <td>
                        <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:{$at.color|escape:'html'};margin-right:5px"></span>
                        {$at.name|escape:'html'}
                    </td>
                    <td class="text-right">
                        {if $at.avg_hours !== null}
                            {if $at.avg_hours < 1}{math equation="round(x*60)" x=$at.avg_hours}m
                            {elseif $at.avg_hours < 24}{$at.avg_hours|string_format:"%.1f"}h
                            {else}{math equation="round(x/24,1)" x=$at.avg_hours}d{/if}
                        {else}-{/if}
                    </td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    </div>
    {/if}

    {* Recent Activity *}
    {if $owp_recent_activity && count($owp_recent_activity) > 0}
    <div class="panel">
        <h3><i class="icon-clock-o"></i> {l s='Recent Activity' mod='orderworkflowphases'}</h3>
        <div class="table-responsive">
            <table class="table table-striped table-condensed">
                <thead><tr>
                    <th>{l s='Date' mod='orderworkflowphases'}</th>
                    <th>{l s='Order' mod='orderworkflowphases'}</th>
                    <th>{l s='Action' mod='orderworkflowphases'}</th>
                    <th>{l s='Phase' mod='orderworkflowphases'}</th>
                    <th>{l s='Employee' mod='orderworkflowphases'}</th>
                </tr></thead>
                <tbody>
                {foreach from=$owp_recent_activity item=act}
                    <tr>
                        <td>{$act.date_add|date_format:"%m/%d %H:%M"}</td>
                        <td><a href="#">#{$act.id_order}</a> {if $act.order_reference}({$act.order_reference|escape:'html'}){/if}</td>
                        <td>
                            {if isset($act.action_type) && $act.action_type == 'denied'}<span class="label label-danger">DENIED</span>
                            {elseif isset($act.action_type) && $act.action_type == 'terminal'}<span class="label label-danger">TERMINAL</span>
                            {elseif isset($act.action_type) && $act.action_type == 'start'}<span class="label label-success">START</span>
                            {else}<span class="label label-primary">TRANSITION</span>{/if}
                        </td>
                        <td>
                            {if $act.phase_from_name}<span class="text-muted">{$act.phase_from_name|escape:'html'}</span> → {/if}
                            <span style="color:{$act.color|escape:'html'};font-weight:600">
                                <i class="{$act.icon|escape:'html'}"></i> {$act.phase_name|escape:'html'}
                            </span>
                        </td>
                        <td>{$act.employee_name|escape:'html'|default:'-'}</td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        </div>
    </div>
    {/if}

    {* Quick Actions *}
    <div class="panel">
        <h3><i class="icon-cog"></i> {l s='Quick Actions' mod='orderworkflowphases'}</h3>
        <div class="row">
            <div class="col-lg-3"><a href="{$owp_link_phases}" class="btn btn-default btn-block"><i class="icon-list"></i> {l s='Manage Phases' mod='orderworkflowphases'}</a></div>
            <div class="col-lg-3"><a href="{$owp_link_mappings}" class="btn btn-default btn-block"><i class="icon-exchange"></i> {l s='Status Mappings' mod='orderworkflowphases'}</a></div>
            <div class="col-lg-3"><a href="{$owp_link_permissions}" class="btn btn-default btn-block"><i class="icon-lock"></i> {l s='Permissions' mod='orderworkflowphases'}</a></div>
            <div class="col-lg-3"><a href="{$owp_link_logs}" class="btn btn-default btn-block"><i class="icon-file-text"></i> {l s='Full Logs' mod='orderworkflowphases'}</a></div>
        </div>
    </div>
</div>
