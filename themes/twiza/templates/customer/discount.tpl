{**
 * TWIZA Clair — « Mes bons de réduction ».
 *
 * Brief « Modifications UX Compte Client » (13 août 2026) §5 asked for a
 * clearer empty state on « Mes avoirs ». This page had the same dead end and
 * was outside the brief's letter: classic printed
 * « Vous n'avez pas de bons de réduction. » in a grey alert box and stopped,
 * with no way onward. It takes the same treatment, from the same partial —
 * `tw-empty.tpl` already ships the `voucher` glyph for exactly this page.
 *
 * Built as the sibling of `order-slip.tpl`, deliberately: the two pages are
 * the same page with a different noun, and the day one of them changes the
 * other should be one file away. The list itself is classic's table, kept
 * verbatim — its strings are core's and already exist in both catalogues, so
 * a voucher that does arrive renders in French and in Arabic without this
 * file inventing anything. Only the title, the introduction and the empty
 * state are the theme's own, and those three are written inline in FR and AR
 * like the rest of the theme.
 *}
{extends file='customer/page.tpl'}

{assign var=twDiscRTL value=($language.iso_code == 'ar')}

{block name='page_title'}
  {if $twDiscRTL}قسائم التخفيض{else}Mes bons de réduction{/if}
{/block}

{block name='page_content'}
  <p class="tw-acctpage__intro">
    {if $twDiscRTL}
      تجد هنا قسائم التخفيض المتاحة لك، وقيمة كل واحدة منها وتاريخ انتهاء صلاحيتها.
    {else}
      Retrouvez ici les bons de réduction dont vous disposez, leur valeur et leur date de validité.
    {/if}
  </p>

  {if $cart_rules}
    <table class="table table-striped table-bordered hidden-sm-down">
      <thead class="thead-default">
        <tr>
          <th>{l s='Code' d='Shop.Theme.Checkout'}</th>
          <th>{l s='Name' d='Shop.Theme.Checkout'}</th>
          <th>{l s='Quantity' d='Shop.Theme.Checkout'}</th>
          <th>{l s='Value' d='Shop.Theme.Checkout'}</th>
          <th>{l s='Minimum' d='Shop.Theme.Checkout'}</th>
          <th>{l s='Cumulative' d='Shop.Theme.Checkout'}</th>
          <th>{l s='Expiration date' d='Shop.Theme.Checkout'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$cart_rules item=cart_rule}
          <tr>
            <th scope="row">{$cart_rule.code}</th>
            <td>{$cart_rule.name}</td>
            <td class="text-xs-right">{$cart_rule.quantity_for_user}</td>
            <td>{$cart_rule.value}</td>
            <td>{$cart_rule.voucher_minimal}</td>
            <td>{$cart_rule.voucher_cumulable}</td>
            <td>{$cart_rule.voucher_date}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
    <div class="cart-rules hidden-md-up">
      {foreach from=$cart_rules item=cart_rule}
        <div class="cart-rule">
          <ul>
            <li>
              <strong>{l s='Code' d='Shop.Theme.Checkout'}</strong>
              {$cart_rule.code}
            </li>
            <li>
              <strong>{l s='Description' d='Shop.Theme.Checkout'}</strong>
              {$cart_rule.name}
            </li>
            <li>
              <strong>{l s='Quantity' d='Shop.Theme.Checkout'}</strong>
              {$cart_rule.quantity_for_user}
            </li>
            <li>
              <strong>{l s='Value' d='Shop.Theme.Checkout'}</strong>
              {$cart_rule.value}
            </li>
            <li>
              <strong>{l s='Minimum' d='Shop.Theme.Checkout'}</strong>
              {$cart_rule.voucher_minimal}
            </li>
            <li>
              <strong>{l s='Cumulative' d='Shop.Theme.Checkout'}</strong>
              {$cart_rule.voucher_cumulable}
            </li>
            <li>
              <strong>{l s='Expiration date' d='Shop.Theme.Checkout'}</strong>
              {$cart_rule.voucher_date}
            </li>
          </ul>
        </div>
      {/foreach}
    </div>
  {else}
    {if $twDiscRTL}
      {assign var=twDiscTitle value='ليس لديك أي قسيمة تخفيض'}
      {assign var=twDiscText value='ستظهر هنا قسائم التخفيض التي تحصل عليها، مع قيمتها وتاريخ انتهاء صلاحيتها.'}
    {else}
      {assign var=twDiscTitle value='Vous n\'avez aucun bon de réduction'}
      {assign var=twDiscText value='Les bons de réduction qui vous seront attribués apparaîtront ici, avec leur valeur et leur validité.'}
    {/if}

    {include file='customer/_partials/tw-empty.tpl'
      twIcon='voucher'
      twRTL=$twDiscRTL
      twTitle=$twDiscTitle
      twText=$twDiscText
    }
  {/if}
{/block}
