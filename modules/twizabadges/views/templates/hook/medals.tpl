{**
 * TWIZA Badges — the medals hanging on a product's photo (ADR-339).
 *
 * A badge issued by an institution (ONSSA, a bio label…) and verified by
 * TWIZA hangs from the top of the photo like a medal on its ribbon: the
 * badge's own symbol and the institution's short name on the disc. Two at
 * most — `BadgeDisplayService::medals()` already chose them, in the
 * catalogue's order; this file decides nothing.
 *
 * ONE FILE for the product page and the cards (step 4), as badges.tpl is
 * one file for every pill: a medal drawn twice is a medal fixed once.
 *
 * Read aloud, each medal is a sentence: « Agréé ONSSA — vérifié par TWIZA ».
 * The disc's short name is decoration for the eye (`aria-hidden`); the
 * sentence is the medal's name, and it also appears on hover and on focus
 * (a tap focuses it), for whoever wants the words rather than the shape.
 *
 * Parameters
 *   medals    the list, as the presenter hands it ($product.ts_medals)
 *   label     what a screen reader is told the group IS (« Certifications… »)
 *   verified  the words after the name (« vérifié par TWIZA »)
 *   size      'page' (default) or 'card'
 *   uid       a prefix for the tooltip ids (a page-wide counter is added)
 *}
{if !empty($medals)}
  {* A page-wide counter beside the prefix: the same product can sit in two
     rows of one page, and two tooltips must never share an id. *}
  {counter name='twMedalGroup' assign='twMedalSeq' print=false}
  {assign var=twMedalPrefix value=$uid|default:'m'}
  {assign var=twMedalUid value="`$twMedalPrefix`-`$twMedalSeq`"}
  <ul class="tw-medals tw-medals--{$size|default:'page'|escape:'html':'UTF-8'}" aria-label="{$label|escape:'html':'UTF-8'}">
    {foreach from=$medals item=tsMedal name=twMedal}
      {assign var=twMedalId value="tw-medal-`$twMedalUid`-`$smarty.foreach.twMedal.iteration`"}
      <li class="tw-medal" tabindex="0" aria-labelledby="{$twMedalId|escape:'html':'UTF-8'}">
        <span class="tw-medal__ribbon" aria-hidden="true"></span>
        <span class="tw-medal__disc" aria-hidden="true">
          {if $tsMedal.icon_class}<span class="tw-medal__icon tw-badge__icon {$tsMedal.icon_class|escape:'html':'UTF-8'}"></span>{/if}
          <span class="tw-medal__name">{$tsMedal.institution|escape:'html':'UTF-8'}</span>
        </span>
        <span class="tw-medal__tip" role="tooltip" id="{$twMedalId|escape:'html':'UTF-8'}">{$tsMedal.name|escape:'html':'UTF-8'} — {$verified|escape:'html':'UTF-8'}</span>
      </li>
    {/foreach}
  </ul>
{/if}
