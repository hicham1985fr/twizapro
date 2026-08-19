{*
 * Cooperative Maker — Back Office editor for the "Artisans & Coopératives" list page.
 * Renders the schema groups (tw_groups) with one input per active language.
 * Fixed-count repeatables (icons/photos are positional in the template).
 *}
<div class="panel">
  <h3><i class="icon icon-edit"></i> {$tw_panel_title|escape:'html':'UTF-8'} — {l s='contenu de la page' mod='cooperativemaker'}</h3>
  <p class="text-muted">
    {l s='Modifiez les textes et les photos de la page, puis enregistrez. Les champs vides reprennent le texte par défaut.' mod='cooperativemaker'}
    {if $tw_page_url}&nbsp;<a href="{$tw_page_url}" target="_blank" rel="noopener">{l s='Voir la page' mod='cooperativemaker'} <i class="icon icon-external-link"></i></a>{/if}
  </p>
</div>

<form id="coop-landing-form" class="defaultForm form-horizontal" action="{$tw_action}" method="post" enctype="multipart/form-data">

  {foreach $tw_groups as $g}
  <div class="panel">
    <h3>{$g.title}</h3>
    {if isset($g.note) && $g.note}<p class="text-muted" style="margin:-6px 0 14px"><i class="icon icon-info-circle"></i> {$g.note}</p>{/if}

    {* ---- scalar fields ---- *}
    {foreach $g.scalars as $f}
      {assign var=key value=$f[0]}
      <div class="form-group">
        <label class="control-label col-lg-3">{$f[1]}</label>
        <div class="col-lg-9">
          {foreach $tw_langs as $l}
            <div class="input-group" style="margin-bottom:6px">
              <span class="input-group-addon" style="min-width:46px;text-transform:uppercase">{$l.iso_code}</span>
              {if $f[2] == 'textarea'}
                <textarea class="form-control" name="m[{$key}][{$l.id_lang}]" rows="2"{if $l.is_rtl} dir="rtl"{/if}>{$tw_values[$l.id_lang][$key]|escape:'html':'UTF-8'}</textarea>
              {else}
                <input type="text" class="form-control" name="m[{$key}][{$l.id_lang}]"{if $l.is_rtl} dir="rtl"{/if} value="{$tw_values[$l.id_lang][$key]|escape:'html':'UTF-8'}">
              {/if}
            </div>
          {/foreach}
        </div>
      </div>
    {/foreach}

    {* ---- repeatable rows ---- *}
    {foreach $g.repeat as $rep}
      <hr>
      <h4 style="margin-left:15px">{$rep.label}</h4>
      {assign var=rows value=$tw_values[$tw_ref_lang][$rep.grp]}
      {foreach $rows as $i => $row}
        <div class="well" style="margin:0 15px 12px">
          <div style="font-weight:700;margin-bottom:8px;color:#6c868e">#{$i+1}</div>
          {foreach $rep.cols as $col}
            {assign var=ck value=$col[0]}
            <div class="form-group">
              <label class="control-label col-lg-3">{$col[1]}</label>
              <div class="col-lg-9">
                {foreach $tw_langs as $l}
                  <div class="input-group" style="margin-bottom:6px">
                    <span class="input-group-addon" style="min-width:46px;text-transform:uppercase">{$l.iso_code}</span>
                    {if $col[2] == 'textarea'}
                      <textarea class="form-control" name="m[{$rep.grp}][{$i}][{$ck}][{$l.id_lang}]" rows="2"{if $l.is_rtl} dir="rtl"{/if}>{$tw_values[$l.id_lang][$rep.grp][$i][$ck]|escape:'html':'UTF-8'}</textarea>
                    {else}
                      <input type="text" class="form-control" name="m[{$rep.grp}][{$i}][{$ck}][{$l.id_lang}]"{if $l.is_rtl} dir="rtl"{/if} value="{$tw_values[$l.id_lang][$rep.grp][$i][$ck]|escape:'html':'UTF-8'}">
                    {/if}
                  </div>
                {/foreach}
              </div>
            </div>
          {/foreach}
        </div>
      {/foreach}
    {/foreach}

    {* ---- images ---- *}
    {if $g.images|@count}
      <hr>
      <div class="row" style="padding:0 15px">
        {foreach $g.images as $im}
          <div class="col-lg-3 col-md-4 col-sm-6" style="margin-bottom:18px">
            <label style="display:block;font-weight:700;margin-bottom:6px">{$im.label}</label>
            {if $im.url}
              <img src="{$im.url}" alt="" style="width:100%;height:120px;object-fit:cover;border:1px solid #ddd;border-radius:6px;background:#f6f6f6">
            {/if}
            <input type="file" name="img_{$im.slot}" accept="image/*" class="form-control" style="margin-top:6px">
            <label class="text-muted" style="font-weight:400;margin-top:4px">
              <input type="checkbox" name="reset_{$im.slot}" value="1"> {l s='Réinitialiser (photo par défaut)' mod='cooperativemaker'}
            </label>
            {* A photograph is the same in every language; artwork whose labels are
               painted into the pixels is not, and only that case needs the rows
               below. They stay folded so the usual slot still reads as one field. *}
            {if isset($im.variants) && $im.variants|@count}
              <details style="margin-top:2px"{if $im.has_variant} open{/if}>
                <summary style="cursor:pointer;font-size:12px;color:#777">{l s='Variante par langue (image avec du texte dedans)' mod='cooperativemaker'}</summary>
                {foreach $im.variants as $v}
                  <div style="margin-top:8px;padding-top:8px;border-top:1px dashed #ddd">
                    <div style="font-size:12px;font-weight:700;margin-bottom:4px">{$v.name}</div>
                    {if $v.url}
                      <img src="{$v.url}" alt="" style="width:100%;height:80px;object-fit:cover;border:1px solid #ddd;border-radius:5px;background:#f6f6f6">
                    {/if}
                    <input type="file" name="img_{$v.key}" accept="image/*" class="form-control input-sm" style="margin-top:4px">
                    {if $v.url}
                      <label class="text-muted" style="font-weight:400;margin-top:2px">
                        <input type="checkbox" name="reset_{$v.key}" value="1"> {l s='Retirer cette variante' mod='cooperativemaker'}
                      </label>
                    {/if}
                  </div>
                {/foreach}
              </details>
            {/if}
          </div>
        {/foreach}
      </div>
    {/if}

  </div>
  {/foreach}

  <div class="panel">
    <button type="submit" name="{$tw_submit_name}" class="btn btn-primary btn-lg">
      <i class="icon icon-save"></i> {l s='Enregistrer' mod='cooperativemaker'}
    </button>
  </div>
</form>
