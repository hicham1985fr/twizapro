{*
 * Twiza Content — « Pages & catégories ».
 *
 * The theme names pages and categories by role, not by id. This tab is where
 * the roles are attached to this shop's records. Every row is optional: leave
 * it alone and the theme keeps the id it shipped with, which is twiza.pro's.
 *}
<div class="panel">
  <h3><i class="icon icon-link"></i> {l s='Pages & catégories' mod='twizacontent'}</h3>
  <p class="text-muted">
    {l s='Le thème sait quelle page est « Notre modèle » et quelle catégorie est la marketplace parce que c’est écrit ici. Sur cette boutique tout est déjà en place — cette page existe pour le jour où le thème est installé ailleurs, ou pour le jour où une page est recréée et change d’identifiant.' mod='twizacontent'}
  </p>
</div>

<form class="defaultForm form-horizontal" action="{$tw_action}" method="post">

  {foreach $tw_map_groups as $g}
  <div class="panel">
    <h3>{$g.title|escape:'html':'UTF-8'}</h3>
    {if $g.intro}<p class="text-muted" style="margin:-6px 0 14px"><i class="icon icon-info-circle"></i> {$g.intro|escape:'html':'UTF-8'}</p>{/if}

    {foreach $g.rows as $f}
    <div class="form-group">
      <label class="control-label col-lg-4">{$f.label|escape:'html':'UTF-8'}</label>
      <div class="col-lg-8">
        <select class="form-control" name="tw_map[{$f.key}]">
          {foreach $f.choices as $id => $name}
            <option value="{$id}"{if $id == $f.value} selected="selected"{/if}>{$name|escape:'html':'UTF-8'}</option>
          {/foreach}
          {* The chosen record no longer exists (deleted, or disabled since).
             Carry it as its own option so simply saving the form does not
             silently repoint the link at whatever sorts first. *}
          {if $f.missing}
            <option value="{$f.value}" selected="selected">
              {l s='#%d — introuvable ou désactivée' sprintf=[$f.value] mod='twizacontent'}
            </option>
          {/if}
        </select>
        <p class="help-block" style="margin-bottom:0">
          {if $f.hint}{$f.hint|escape:'html':'UTF-8'} {/if}
          {l s='Valeur d’origine du thème : #%d.' sprintf=[$f.default] mod='twizacontent'}
        </p>
      </div>
    </div>
    {/foreach}
  </div>
  {/foreach}

  <div class="panel">
    <div class="panel-footer">
      <button type="submit" name="submitTwizaMap" class="btn btn-default pull-right">
        <i class="process-icon-save"></i> {l s='Enregistrer' mod='twizacontent'}
      </button>
    </div>
  </div>
</form>
