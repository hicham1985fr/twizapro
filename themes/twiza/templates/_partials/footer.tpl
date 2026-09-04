{**
 * TWIZA Clair — Footer (light)
 * Newsletter + social are real modules; link columns are bilingual (FR default, AR).
 * Translation uses an inline dict (same pattern as the Twiza custom pages) so the
 * footer adapts to Arabic without depending on the deferred XLF milestone.
 *}
{assign var=isRTL value=($language.iso_code == 'ar')}
{if $isRTL}
  {assign var=F value=[
    'tagline'    => 'المتجر التضامني الذي يهيكل ويواكب ويسوّق منتجات تعاونيات الصناعة التقليدية المغربية.',
    'discover'   => 'اكتشف',
    'marketplace'=> 'السوق',
    'univers'    => 'العوالم',
    'creations'  => 'إبداعات تويزا',
    'selection'  => 'مختارات تويزا',
    'regions'    => 'المناطق',
    'coops'      => 'التعاونيات',
    'modele'     => 'نموذجنا',
    'our_coops'  => 'تعاونياتنا',
    'partner'    => 'كن شريكًا',
    'label'      => 'علامة تويزا',
    'newsletter' => 'النشرة البريدية',
    'news_desc'  => 'مجموعات جديدة، صور من حياة الحرفيين وكواليس التعاونيات — مرة واحدة في الشهر.',
    'rights'     => 'جميع الحقوق محفوظة.',
    'legal_1'    => 'الإشعارات القانونية',
    'legal_2'    => 'سياسة الخصوصية',
    'legal_3'    => 'الشروط العامة',
    'legal_4'    => 'سياسة الإرجاع'
  ]}
{else}
  {assign var=F value=[
    'tagline'    => 'La marketplace solidaire qui structure, accompagne et commercialise l\'artisanat des coopératives marocaines.',
    'discover'   => 'Découvrir',
    'marketplace'=> 'Marketplace',
    'univers'    => 'Univers',
    'creations'  => 'Les créations TWIZA',
    'selection'  => 'Sélection TWIZA',
    'regions'    => 'Régions',
    'coops'      => 'Coopératives',
    'modele'     => 'Notre modèle',
    'our_coops'  => 'Nos coopératives',
    'partner'    => 'Devenir partenaire',
    'label'      => 'Labellisation TWIZA',
    'newsletter' => 'Newsletter',
    'news_desc'  => 'Nouvelles collections, portraits d\'artisans et coulisses des coopératives — une fois par mois.',
    'rights'     => 'Tous droits réservés.',
    'legal_1'    => 'Mentions légales',
    'legal_2'    => 'Politique de confidentialité',
    'legal_3'    => 'Conditions générales',
    'legal_4'    => 'Politique de retour'
  ]}
{/if}
{* BO overlay (Twiza — Contenu ▸ Pied de page). MERGE, never assign: a wholesale
   {assign var=F value=$twiza_content.footer} blanks any key added here but not
   yet in the module's schema — the failure that took out « Notre modèle ». The
   dict above stays the fallback, so the footer survives the module being off. *}
{if isset($twiza_content.footer)}
  {assign var=F value=$F|array_merge:$twiza_content.footer}
{/if}
<div class="tw-footer"{if $isRTL} dir="rtl"{/if}>
  <div class="tw-footer__wrap">
    <div class="tw-footer__grid">

      <div class="tw-footer__brand">
        {if $shop.logo_details}{renderLogo}{else}<span class="tw-footer__name">{$shop.name}</span>{/if}
        <p>{$F.tagline}</p>
        <div class="tw-footer__social">
          {widget name='ps_socialfollow'}
        </div>
      </div>

      <div class="tw-footer__col">
        <h4>{$F.discover}</h4>
        <ul>
          <li><a href="{$link->getCategoryLink($twiza_map.marketplace|default:2)}">{$F.marketplace}</a></li>
          <li><a href="{$urls.base_url}#univers">{$F.univers}</a></li>
          {* « Les créations TWIZA » (CMS 16) — the pre-territorial catalogue. It is
             not in the top menu, so this and the Nos univers grid card are the
             only ways in. *}
          <li><a href="{$link->getCMSLink($twiza_map.creations|default:16)}">{$F.creations}</a></li>
          <li><a href="{$urls.base_url}#selection">{$F.selection}</a></li>
          <li><a href="{$urls.base_url}#territoires">{$F.regions}</a></li>
        </ul>
      </div>

      <div class="tw-footer__col">
        <h4>{$F.coops}</h4>
        <ul>
          <li><a href="{$urls.base_url}#modele">{$F.modele}</a></li>
          {* CooperativeMaker: keep manufacturer pages intact; only this cooperative footer link points to the module. *}
          <li><a href="{$link->getModuleLink('twizasolidarity','cooperatives')}">{$F.our_coops}</a></li>
          {* « Devenir partenaire » → the dedicated partnership page (/devenir-partenaire).
             The brief TWIZA_Formulaire_Devenir_Partenaire_Redirection is explicit that
             this CTA must NOT land on the customer-support contact form: it opens the
             partnership form itself. Same module-link pattern as « Nos coopératives ». *}
          <li><a href="{$link->getModuleLink('twizacontent','partner')}">{$F.partner}</a></li>
          {* « Labellisation TWIZA » → Notre modèle page (CMS 10), where labellisation is step 4 of the value chain. *}
          <li><a href="{$link->getCMSLink($twiza_map.modele|default:10)}">{$F.label}</a></li>
        </ul>
      </div>

      <div class="tw-footer__col tw-footer__news">
        <h4>{$F.newsletter}</h4>
        <p class="tw-news-desc">{$F.news_desc}</p>
        {widget name='ps_emailsubscription' hookName='displayFooterBefore'}
      </div>

    </div>

    <div class="tw-footer__bottom">
      <span>© {'Y'|date} {$shop.name} — {$F.rights}</span>
      <div class="tw-footer__legal">
      {* The four legal links are the ones worth checking after a clone. Their
         ids are low, so on another shop they almost always EXIST — pointing at
         some other document. A dead link is visible; a link to the wrong CGV is
         not. They are named in BO ▸ Twiza — Contenu ▸ « Pages & catégories ». *}
        <a href="{$link->getCMSLink($twiza_map.legal1|default:2)}">{$F.legal_1}</a>
        <a href="{$link->getCMSLink($twiza_map.legal2|default:6)}">{$F.legal_2}</a>
        <a href="{$link->getCMSLink($twiza_map.legal3|default:7)}">{$F.legal_3}</a>
        <a href="{$link->getCMSLink($twiza_map.legal4|default:9)}">{$F.legal_4}</a>
      </div>
    </div>
  </div>
</div>
