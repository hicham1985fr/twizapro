<div class="panel">
    <h3><i class="icon-lock"></i> {l s='Role Permissions' mod='orderworkflowphases'}</h3>

    {if $owp_enforce}
        <div class="alert alert-success">
            <i class="icon-shield"></i>
            {l s='Permission control is ACTIVE. Each role can only modify statuses linked to their assigned phases.' mod='orderworkflowphases'}
        </div>
    {else}
        <div class="alert alert-warning">
            <i class="icon-exclamation-triangle"></i>
            {l s='Permission control is INACTIVE. All employees can change all statuses. Enable it in module settings.' mod='orderworkflowphases'}
        </div>
    {/if}

    <div class="alert alert-info" style="font-size:13px;">
        <i class="icon-info-circle"></i>
        {l s='Check the phases each role can manage. An employee with this role will only be able to change order status to states associated with checked phases.' mod='orderworkflowphases'}
        <br>
        <strong>SuperAdmin</strong> {l s='has full access to all phases automatically.' mod='orderworkflowphases'}
    </div>

    {if $owp_profiles|count > 0 && $owp_phases|count > 0}
    <form method="post" action="{$owp_link|escape:'html'}">
        <div class="table-responsive">
            <table class="table table-bordered table-hover owp-perm-matrix">
                <thead>
                    <tr>
                        <th style="min-width:180px; vertical-align:middle;">
                            <i class="icon-users"></i> {l s='Role' mod='orderworkflowphases'}
                        </th>
                        {foreach from=$owp_phases item=ph}
                            <th class="text-center" style="min-width:130px; vertical-align:top;">
                                <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:{$ph.color|escape:'html'};margin-right:4px"></span>
                                <strong>{$ph.name|escape:'html'}</strong>
                                {if isset($owp_states_per_phase[$ph.id_phase])}
                                    <br>
                                    <small class="text-muted" style="font-size:10px; line-height:1.3; display:block; margin-top:4px;">
                                        {foreach from=$owp_states_per_phase[$ph.id_phase] item=sname name=stloop}
                                            {$sname|escape:'html'}{if !$smarty.foreach.stloop.last}, {/if}
                                        {/foreach}
                                    </small>
                                {/if}
                            </th>
                        {/foreach}
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$owp_profiles item=profile}
                    {assign var=isSA value=($profile.id_profile == 1)}
                    <tr class="{if $isSA}owp-superadmin-row{/if}">
                        <td style="vertical-align:middle;">
                            <strong>{$profile.name|escape:'html'}</strong>
                            {if $isSA}
                                <span class="label label-warning" style="font-size:9px; margin-left:5px;">SUPERADMIN</span>
                            {/if}
                        </td>
                        {foreach from=$owp_phases item=ph}
                            {assign var=key value="{$profile.id_profile}_{$ph.id_phase}"}
                            {assign var=perm value=null}
                            {if isset($owp_matrix[$key])}{assign var=perm value=$owp_matrix[$key]}{/if}
                            <td class="text-center" style="vertical-align:middle;">
                                {if $isSA}
                                    <span class="text-success" style="font-size:18px;" title="SuperAdmin: full access">
                                        <i class="icon-check-circle"></i>
                                    </span>
                                {else}
                                    <label style="cursor:pointer; margin:0; padding:5px 10px;">
                                        <input type="checkbox"
                                               name="role_perms[{$key}]"
                                               value="1"
                                               {if $perm && $perm.can_change_state}checked{/if}
                                               style="width:18px; height:18px; cursor:pointer;">
                                    </label>
                                {/if}
                            </td>
                        {/foreach}
                    </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>
        <div class="panel-footer" style="margin-top:15px;">
            <button type="submit" name="submitRolePermissions" class="btn btn-primary pull-right">
                <i class="icon-save"></i> {l s='Save permissions' mod='orderworkflowphases'}
            </button>
            <div class="clearfix"></div>
        </div>
    </form>
    {else}
        <div class="alert alert-info">{l s='No roles or phases found.' mod='orderworkflowphases'}</div>
    {/if}
</div>
