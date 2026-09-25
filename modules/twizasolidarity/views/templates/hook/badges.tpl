{**
 * TWIZA Solidarity — one badge list, drawn one way, on four surfaces.
 *
 * The product card, the product page, the category header and the
 * cooperative page all include THIS file. Four copies of a pill is how the
 * same badge ends up with four paddings, and how a fix to the RTL rule
 * reaches three of them.
 *
 * IT DECIDES NOTHING. Everything arrives already answered: the name in the
 * visitor's language, the class the stylesheet defines, and a description
 * that is a description. No `{if $badge.semantics …}` is possible here,
 * because `semantics` was never handed over — `BadgePublication` made that
 * call, once, server-side.
 *
 * Parameters
 *   badges    the list to draw; nothing renders when it is empty
 *   label     what a screen reader is told the list IS — required, because
 *             a bare row of pills announces as a row of unexplained words
 *   heading   optional visible text introducing the list
 *
 * Every badge prints its NAME. The tone is emphasis on a sentence that
 * already reads correctly in greyscale, and `title` carries the longer
 * explanation for anyone who wants it.
 *}
{if !empty($badges)}
  <div class="tw-badges">
    {if !empty($heading)}<span class="tw-badges__heading">{$heading|escape:'html':'UTF-8'}</span>{/if}
    <ul class="tw-badges__list" aria-label="{$label|escape:'html':'UTF-8'}">
      {foreach from=$badges item="tsBadge"}
        <li class="tw-badge {$tsBadge.tone_class|escape:'html':'UTF-8'}"
            {if !empty($tsBadge.description)}title="{$tsBadge.description|escape:'html':'UTF-8'}"{/if}>
          {* Decorative, and only when the badge is published — the service
             hands over '' otherwise, so this template needs no opinion about
             it. `aria-hidden` because the NAME beside it is the message: the
             pill reads correctly with no stylesheet, in greyscale, and to a
             screen reader. *}
          {if $tsBadge.icon_class}<span class="tw-badge__icon {$tsBadge.icon_class|escape:'html':'UTF-8'}" aria-hidden="true"></span>{/if}
          <span class="tw-badge__name">{$tsBadge.name|escape:'html':'UTF-8'}</span>
        </li>
      {/foreach}
    </ul>
  </div>
{/if}
