{*
 * One product's words: each with its sources, and whether it is carried yet;
 * then the words it carries that no source hands down. Shared by the product
 * page (read-only) and the keywords screen.
 *}
{if $tk_explained === null}
  <div class="alert alert-warning">{l s='A module that hands down words did not answer, so these words cannot be shown right now.' d='Modules.Twizakeywords.Admin'}</div>
{else}
  {if !$tk_explained.expected}
    <p class="tk-note">{l s='No source hands a word down to this product.' d='Modules.Twizakeywords.Admin'}</p>
  {else}
    <table class="table">
      <thead><tr>
        <th>{l s='Inherited word' d='Modules.Twizakeywords.Admin'}</th>
        <th>{l s='From' d='Modules.Twizakeywords.Admin'}</th>
        <th>{l s='In the search' d='Modules.Twizakeywords.Admin'}</th>
      </tr></thead>
      <tbody>
        {foreach from=$tk_explained.expected item=e}
          <tr>
            <td><strong>{$e.word|escape:'html':'UTF-8'}</strong></td>
            <td>
              {foreach from=$e.sources item=k}
                {if isset($tk_labels[$k])}{$tk_labels[$k].name|escape:'html':'UTF-8'}{else}{$k|escape:'html':'UTF-8'}{/if}{if !$k@last}<br />{/if}
              {/foreach}
            </td>
            <td>{if $e.carried}<span class="badge badge-success">{l s='yes' d='Modules.Twizakeywords.Admin'}</span>{else}<span class="badge badge-warning">{l s='waiting' d='Modules.Twizakeywords.Admin'}</span>{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {/if}
  {if $tk_explained.other}
    <p><strong>{l s='Carried, but from no source:' d='Modules.Twizakeywords.Admin'}</strong></p>
    <p>
      {foreach from=$tk_explained.other item=o}
        <span class="tk-chip">{$o.word|escape:'html':'UTF-8'}
          <small>{if $o.managed}{l s='to be taken out' d='Modules.Twizakeywords.Admin'}{else}{l s='typed by a person' d='Modules.Twizakeywords.Admin'}{/if}</small></span>
      {/foreach}
    </p>
  {/if}
{/if}
