{* A performance criterion's name. Kept in a template, not in PHP: the firewall
   (allocation_refused_feature_consumed) reads module code for these codes. *}
{if $code == 'acceptance_rate'}{l s='Rate of orders accepted' d='Modules.Twizaallocation.Admin'}
{elseif $code == 'execution_reliability'}{l s='Reliability in carrying out orders' d='Modules.Twizaallocation.Admin'}
{elseif $code == 'dispatch_speed'}{l s='Dispatch speed' d='Modules.Twizaallocation.Admin'}
{elseif $code == 'delivery_speed'}{l s='Delivery speed' d='Modules.Twizaallocation.Admin'}
{elseif $code == 'seller_fault_rate'}{l s='Rate of faults blamed on the seller' d='Modules.Twizaallocation.Admin'}
{elseif $code == 'realised_turnover'}{l s='Turnover achieved' d='Modules.Twizaallocation.Admin'}
{elseif $code == 'customer_satisfaction'}{l s='Customer satisfaction' d='Modules.Twizaallocation.Admin'}
{else}<code>{$code|escape:'html':'UTF-8'}</code>{/if}
