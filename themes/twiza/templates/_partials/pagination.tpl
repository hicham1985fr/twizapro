{**
 * TWIZA — pagination, one block deep.
 *
 * The summary « عرض 1-12 من 934 منتجات » printed its range BACKWARDS in Arabic:
 * « 12-1 ». The hyphen between the two page numbers is a bidi ES separator, and
 * ES only ever welds EUROPEAN numbers. After an Arabic letter rule W2 has already
 * retyped the digits as ARABIC numbers, so the hyphen is left over as a neutral,
 * resolves to RTL, and the halves swap around it. « / » and « , » would have been
 * safe — they are CS, which joins Arabic numbers too — but « - » is not.
 *
 * A <bdi> around the range alone is the whole repair: an isolate with no strong
 * character reads LTR, the digits are European again, and the hyphen binds. The
 * sentence around it stays Arabic and stays RTL. French renders identically —
 * the regex simply finds the same range and wraps it in an element that changes
 * nothing when the paragraph is already LTR.
 *
 * Same treatment as catalog/_partials/products-top.tpl, which carries the mobile
 * copy of this line.
 *}
{extends file='parent:_partials/pagination.tpl'}

{block name='pagination_summary'}
  {capture name='twPagerSummary'}{l s='Showing %from%-%to% of %total% item(s)' d='Shop.Theme.Catalog' sprintf=['%from%' => $pagination.items_shown_from, '%to%' => $pagination.items_shown_to, '%total%' => $pagination.total_items]}{/capture}
  {$smarty.capture.twPagerSummary|regex_replace:'/(\d+[-\x{2013}]\d+)/u':'<bdi>$1</bdi>' nofilter}
{/block}
