{*
 * Twiza Content — « Cartes produit ».
 *
 * One switch, kept for the owner's way back (2026-10-12, Marketplace step 1:
 * « نحذفها، ومع إمكانية العودة لإظهارها إذا لم يعجبني الأمر »). The card is
 * drawn as on Etsy — photo, name, price, one badge, the heart — and the
 * « Ajouter au panier » / « Commander » buttons only return when this says so.
 *}
<form class="defaultForm form-horizontal" action="{$tw_action}" method="post">
  <div class="panel">
    <h3><i class="icon icon-th"></i> {l s='Cartes produit' mod='twizacontent'}</h3>
    <p class="text-muted">
      {l s='Les listes de produits (Marketplace, catégories, recherche, accueil) montrent des cartes à la manière d’Etsy : la photo, le nom, le prix, un badge et le cœur des favoris. L’achat se fait sur la fiche produit.' mod='twizacontent'}
    </p>
    <div class="form-group">
      <label class="control-label col-lg-4">{l s='Boutons « Ajouter au panier » et « Commander » sur les cartes' mod='twizacontent'}</label>
      <div class="col-lg-8">
        <span class="switch prestashop-switch fixed-width-lg">
          <input type="radio" name="tw_card_buttons" id="tw_card_buttons_on" value="1"{if $tw_card_buttons} checked="checked"{/if}>
          <label for="tw_card_buttons_on">{l s='Oui' mod='twizacontent'}</label>
          <input type="radio" name="tw_card_buttons" id="tw_card_buttons_off" value="0"{if !$tw_card_buttons} checked="checked"{/if}>
          <label for="tw_card_buttons_off">{l s='Non' mod='twizacontent'}</label>
          <a class="slide-button btn"></a>
        </span>
        <p class="help-block">{l s='« Non » est la présentation Etsy. « Oui » remet les deux boutons sous le prix, comme avant.' mod='twizacontent'}</p>
      </div>
    </div>
    <div class="panel-footer">
      <button type="submit" name="submitTwizaCards" class="btn btn-default pull-right">
        <i class="process-icon-save"></i> {l s='Enregistrer' mod='twizacontent'}
      </button>
    </div>
  </div>
</form>
