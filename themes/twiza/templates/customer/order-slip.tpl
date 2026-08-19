{**
 * TWIZA Clair — « Mes avoirs ».
 *
 * Brief « Modifications UX Compte Client » (13 août 2026) §5. The page keeps
 * its redirection (the brief says conserver) and changes what it says when it
 * is empty, which on this shop is almost always: classic printed
 * « Vous n'avez reçu aucun avoir. » in a grey alert box and stopped there.
 *
 * The list itself is classic's table, kept verbatim — its strings are core's
 * and already exist in both catalogues, so an avoir that does arrive renders
 * in French and in Arabic without this file inventing anything. Only the
 * title, the introduction and the empty state are the theme's own, and those
 * three are written inline in FR and AR like the rest of the theme.
 *}
{extends file='customer/page.tpl'}

{assign var=twSlipRTL value=($language.iso_code == 'ar')}

{block name='page_title'}
  {if $twSlipRTL}أرصدتي{else}Mes avoirs{/if}
{/block}

{block name='page_content'}
  <p class="tw-acctpage__intro">
    {if $twSlipRTL}
      تجد هنا أرصدتك المتاحة الناتجة عن عمليات الإلغاء أو الاسترجاع.
    {else}
      Retrouvez ici vos avoirs disponibles issus d'annulations ou de remboursements.
    {/if}
  </p>

  {if $credit_slips}
    <table class="table table-striped table-bordered hidden-sm-down">
      <thead class="thead-default">
        <tr>
          <th>{l s='Order' d='Shop.Theme.Customeraccount'}</th>
          <th>{l s='Credit slip' d='Shop.Theme.Customeraccount'}</th>
          <th>{l s='Date issued' d='Shop.Theme.Customeraccount'}</th>
          <th>{l s='View credit slip' d='Shop.Theme.Customeraccount'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$credit_slips item=slip}
          <tr>
            <td><a href="{$slip.order_url_details}" data-link-action="view-order-details">{$slip.order_reference}</a></td>
            <td scope="row">{$slip.credit_slip_number}</td>
            <td>{$slip.credit_slip_date}</td>
            <td class="text-sm-center">
              <a href="{$slip.url}"><i class="material-icons">&#xE415;</i></a>
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
    <div class="credit-slips hidden-md-up">
      {foreach from=$credit_slips item=slip}
        <div class="credit-slip">
          <ul>
            <li>
              <strong>{l s='Order' d='Shop.Theme.Customeraccount'}</strong>
              <a href="{$slip.order_url_details}" data-link-action="view-order-details">{$slip.order_reference}</a>
            </li>
            <li>
              <strong>{l s='Credit slip' d='Shop.Theme.Customeraccount'}</strong>
              {$slip.credit_slip_number}
            </li>
            <li>
              <strong>{l s='Date issued' d='Shop.Theme.Customeraccount'}</strong>
              {$slip.credit_slip_date}
            </li>
            <li>
              <a href="{$slip.url}">{l s='View credit slip' d='Shop.Theme.Customeraccount'}</a>
            </li>
          </ul>
        </div>
      {/foreach}
    </div>
  {else}
    {if $twSlipRTL}
      {assign var=twSlipTitle value='ليس لديك أي رصيد متاح'}
      {assign var=twSlipText value='ستظهر هنا أرصدتك الناتجة عن عمليات الإلغاء أو الاسترجاع.'}
    {else}
      {assign var=twSlipTitle value='Vous n\'avez aucun avoir disponible'}
      {assign var=twSlipText value='Vos avoirs issus d\'annulations ou de remboursements apparaîtront ici.'}
    {/if}

    {include file='customer/_partials/tw-empty.tpl'
      twIcon='slip'
      twRTL=$twSlipRTL
      twTitle=$twSlipTitle
      twText=$twSlipText
    }
  {/if}
{/block}
