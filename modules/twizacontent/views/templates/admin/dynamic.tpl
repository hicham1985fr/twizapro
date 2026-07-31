{*
 * Twiza dynamic page builder — back-office UI.
 * Left: page manager (list + create). Right: the open page's section stack,
 * each section a self-contained form (submitDynSection) with add/remove rows.
 *}
<style>
.twd-bo .panel-heading .badge{ font-weight:600; }
.twd-bo .twd-pagerow{ display:flex; align-items:center; gap:8px; padding:8px 10px; border:1px solid #e0e6ed; border-radius:6px; margin-bottom:8px; }
.twd-bo .twd-pagerow.active-row{ border-color:#25b9d7; box-shadow:0 0 0 2px rgba(37,185,215,.12); }
.twd-bo .twd-pagerow .twd-pname{ flex:1; font-weight:600; }
.twd-bo .twd-pagerow .label{ font-weight:600; }
.twd-bo .twd-sec{ border:1px solid #d6dbe0; border-radius:8px; margin-bottom:16px; background:#fff; }
.twd-bo .twd-sec__head{ display:flex; align-items:center; gap:10px; padding:12px 14px; background:#f7f9fb; border-bottom:1px solid #e3e8ee; cursor:pointer; border-radius:8px 8px 0 0; }
.twd-bo .twd-sec__head .twd-sec__title{ flex:1; font-weight:700; font-size:15px; }
.twd-bo .twd-sec__head .twd-type{ color:#7d90a0; font-weight:400; font-size:12px; }
.twd-bo .twd-sec__body{ padding:16px; }
.twd-bo .twd-sec.collapsed .twd-sec__body{ display:none; }
.twd-bo .twd-row{ position:relative; border:1px solid #e6ebf0; border-radius:6px; padding:12px 12px 6px; margin-bottom:10px; background:#fbfcfd; }
.twd-bo .twd-row .twd-rowhead{ display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; }
.twd-bo .twd-row .twd-rowhead b{ color:#6c868e; }
.twd-bo .twd-lng{ display:flex; align-items:stretch; margin-bottom:6px; }
.twd-bo .twd-lng .twd-iso{ min-width:44px; display:flex; align-items:center; justify-content:center; background:#eef2f5; border:1px solid #d6dee5; border-right:0; border-radius:4px 0 0 4px; text-transform:uppercase; font-size:11px; font-weight:700; color:#5b6b78; }
.twd-bo .twd-lng .form-control{ border-radius:0 4px 4px 0; }
.twd-bo .twd-field{ margin-bottom:14px; }
.twd-bo .twd-field > label{ font-weight:700; display:block; margin-bottom:6px; }
.twd-bo .twd-imgcell{ margin-bottom:14px; }
.twd-bo .twd-imgcell img{ width:100%; height:110px; object-fit:cover; border:1px solid #ddd; border-radius:6px; background:#f6f6f6; }
.twd-bo .twd-secactions .btn{ margin-left:4px; }
.twd-bo .twd-addbar{ display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.twd-bo .twd-muted{ color:#98a6b3; }
</style>

<div class="twd-bo row">

  {* ============================ LEFT: PAGE MANAGER ============================ *}
  <div class="col-lg-4">
    <div class="panel">
      <div class="panel-heading"><i class="icon icon-files-o"></i> {l s='Pages' mod='twizacontent'}
        <span class="badge">{$dyn_pages|@count}</span>
      </div>

      {if $dyn_pages}
        {foreach $dyn_pages as $p}
          {assign var=pid value=$p.id_twiza_page}
          {assign var=isOpen value=($dyn_current && $dyn_current.id_twiza_page == $pid)}
          <div class="twd-pagerow{if $isOpen} active-row{/if}">
            <span class="twd-pname">
              <a href="{$dyn_base}&dyn_page={$pid}">{$p.titles[$dyn_ref_lang]|default:$p.slug|escape:'html':'UTF-8'}</a>
              <br><small class="twd-muted">/{$p.slug|escape:'html':'UTF-8'} · {$p.section_count} {l s='section(s)' mod='twizacontent'}</small>
            </span>
            {if $p.active}<span class="label label-success">{l s='En ligne' mod='twizacontent'}</span>
            {else}<span class="label label-default">{l s='Hors ligne' mod='twizacontent'}</span>{/if}
          </div>
        {/foreach}
      {else}
        <p class="twd-muted">{l s='Aucune page pour le moment. Créez-en une ci-dessous.' mod='twizacontent'}</p>
      {/if}
    </div>

    <div class="panel">
      <div class="panel-heading"><i class="icon icon-plus"></i> {l s='Nouvelle page' mod='twizacontent'}</div>
      <form action="{$dyn_base}" method="post">
        <div class="form-group">
          <label>{l s='Identifiant d\'URL (slug)' mod='twizacontent'}</label>
          <input type="text" name="dyn_slug" class="form-control" placeholder="ex: notre-filature" required>
          <p class="help-block twd-muted">{l s='Lettres, chiffres et tirets. Sera l\'adresse ?slug=…' mod='twizacontent'}</p>
        </div>
        <div class="form-group">
          <label>{l s='Titre' mod='twizacontent'}</label>
          {foreach $dyn_langs as $l}
            <div class="twd-lng"><span class="twd-iso">{$l.iso_code}</span>
              <input type="text" name="dyn_title[{$l.id_lang}]" class="form-control"{if $l.is_rtl} dir="rtl"{/if}>
            </div>
          {/foreach}
        </div>
        <button type="submit" name="submitDynNewPage" class="btn btn-primary">
          <i class="icon icon-plus"></i> {l s='Créer la page' mod='twizacontent'}
        </button>
      </form>
    </div>
  </div>

  {* ============================ RIGHT: OPEN PAGE ============================ *}
  <div class="col-lg-8">
    {if !$dyn_current}
      <div class="panel"><p class="twd-muted">{l s='Sélectionnez une page à gauche, ou créez-en une nouvelle.' mod='twizacontent'}</p></div>
    {else}
      {assign var=pid value=$dyn_current.id_twiza_page}

      {* ---- page settings ---- *}
      <div class="panel">
        <div class="panel-heading">
          <i class="icon icon-cog"></i> {l s='Réglages de la page' mod='twizacontent'}
          <div class="pull-right">
            <a class="btn btn-default btn-xs" href="{$dyn_front_base}{$dyn_current.slug|escape:'url'}" target="_blank" rel="noopener">
              <i class="icon icon-external-link"></i> {l s='Voir' mod='twizacontent'}</a>
            <a class="btn btn-danger btn-xs" href="{$dyn_base}&dyn_page={$pid}&dynAction=delPage"
               onclick="return confirm('{l s='Supprimer cette page et toutes ses sections ?' mod='twizacontent' js=1}');">
              <i class="icon icon-trash"></i> {l s='Supprimer' mod='twizacontent'}</a>
          </div>
        </div>
        <form action="{$dyn_base}" method="post">
          <input type="hidden" name="dyn_page" value="{$pid}">
          <div class="form-group">
            <label>{l s='Slug' mod='twizacontent'}</label>
            <input type="text" name="dyn_slug" class="form-control" value="{$dyn_current.slug|escape:'html':'UTF-8'}">
          </div>
          <div class="form-group">
            <label>{l s='Titre / Meta' mod='twizacontent'}</label>
            {foreach $dyn_langs as $l}
              {assign var=lg value=$dyn_current.lang[$l.id_lang]}
              <div style="border:1px solid #eee;border-radius:6px;padding:10px;margin-bottom:8px">
                <div class="twd-lng"><span class="twd-iso">{$l.iso_code}</span>
                  <input type="text" name="dyn_title[{$l.id_lang}]" class="form-control" placeholder="{l s='Titre' mod='twizacontent'}" value="{if $lg}{$lg.title|escape:'html':'UTF-8'}{/if}"{if $l.is_rtl} dir="rtl"{/if}>
                </div>
                <div class="twd-lng"><span class="twd-iso">{l s='SEO' mod='twizacontent'}</span>
                  <input type="text" name="dyn_meta_title[{$l.id_lang}]" class="form-control" placeholder="{l s='Meta title' mod='twizacontent'}" value="{if $lg}{$lg.meta_title|escape:'html':'UTF-8'}{/if}"{if $l.is_rtl} dir="rtl"{/if}>
                </div>
                <div class="twd-lng"><span class="twd-iso">&nbsp;</span>
                  <input type="text" name="dyn_meta_desc[{$l.id_lang}]" class="form-control" placeholder="{l s='Meta description' mod='twizacontent'}" value="{if $lg}{$lg.meta_description|escape:'html':'UTF-8'}{/if}"{if $l.is_rtl} dir="rtl"{/if}>
                </div>
              </div>
            {/foreach}
          </div>
          <div class="form-group">
            <label class="twd-muted" style="font-weight:400">
              <input type="checkbox" name="dyn_active" value="1"{if $dyn_current.active} checked{/if}> {l s='Page en ligne' mod='twizacontent'}
            </label>
          </div>
          <button type="submit" name="submitDynPageMeta" class="btn btn-primary">
            <i class="icon icon-save"></i> {l s='Enregistrer les réglages' mod='twizacontent'}
          </button>
        </form>
      </div>

      {* ---- add section ---- *}
      <div class="panel">
        <div class="panel-heading"><i class="icon icon-plus-circle"></i> {l s='Ajouter une section' mod='twizacontent'}</div>
        <form action="{$dyn_base}" method="post" class="twd-addbar">
          <input type="hidden" name="dyn_page" value="{$pid}">
          <input type="hidden" name="dynAction" value="addSection">
          <select name="dyn_type" class="form-control" style="max-width:320px">
            {foreach $dyn_catalog as $c}
              <option value="{$c.key}">{$c.label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <button type="submit" class="btn btn-primary"><i class="icon icon-plus"></i> {l s='Ajouter' mod='twizacontent'}</button>
        </form>
      </div>

      {* ---- section stack ---- *}
      {if !$dyn_sections}
        <div class="panel"><p class="twd-muted">{l s='Cette page n\'a pas encore de section. Ajoutez-en une ci-dessus.' mod='twizacontent'}</p></div>
      {/if}

      {foreach $dyn_sections as $sec}
        <div class="twd-sec" id="sec-{$sec.id}">
          <div class="twd-sec__head" onclick="twdToggle(this)">
            <span class="twd-sec__title">{$sec.label|escape:'html':'UTF-8'}
              <span class="twd-type">· {$sec.type}{if !$sec.active} · <em>{l s='masquée' mod='twizacontent'}</em>{/if}</span>
            </span>
            <span class="twd-secactions" onclick="event.stopPropagation()">
              {if !$sec.is_first}<a class="btn btn-default btn-xs" title="{l s='Monter' mod='twizacontent'}" href="{$dyn_base}&dyn_page={$pid}&dynAction=moveSection&dyn_section={$sec.id}&dir=up"><i class="icon icon-arrow-up"></i></a>{/if}
              {if !$sec.is_last}<a class="btn btn-default btn-xs" title="{l s='Descendre' mod='twizacontent'}" href="{$dyn_base}&dyn_page={$pid}&dynAction=moveSection&dyn_section={$sec.id}&dir=down"><i class="icon icon-arrow-down"></i></a>{/if}
              <a class="btn btn-default btn-xs" title="{l s='Afficher/Masquer' mod='twizacontent'}" href="{$dyn_base}&dyn_page={$pid}&dynAction=toggleSection&dyn_section={$sec.id}"><i class="icon icon-{if $sec.active}eye-slash{else}eye{/if}"></i></a>
              <a class="btn btn-danger btn-xs" title="{l s='Supprimer' mod='twizacontent'}" href="{$dyn_base}&dyn_page={$pid}&dynAction=delSection&dyn_section={$sec.id}" onclick="return confirm('{l s='Supprimer cette section ?' mod='twizacontent' js=1}');"><i class="icon icon-trash"></i></a>
            </span>
          </div>

          <div class="twd-sec__body">
            {if !$sec.known}
              <p class="text-danger">{l s='Type de section inconnu (retiré du catalogue). Supprimez cette section.' mod='twizacontent'}</p>
            {else}
              <form action="{$dyn_base}" method="post" enctype="multipart/form-data" class="twd-secform">
                <input type="hidden" name="dyn_page" value="{$pid}">
                <input type="hidden" name="dyn_section" value="{$sec.id}">

                {* scalar fields *}
                {foreach $sec.def.fields as $f}
                  {assign var=fk value=$f.key}
                  <div class="twd-field">
                    <label>{$f.label|escape:'html':'UTF-8'}</label>
                    {foreach $dyn_langs as $l}
                      {assign var=val value=$sec.payload[$l.id_lang][$fk]|default:''}
                      <div class="twd-lng"><span class="twd-iso">{$l.iso_code}</span>
                        {if $f.type == 'textarea'}
                          <textarea name="s[{$fk}][{$l.id_lang}]" class="form-control" rows="2"{if $l.is_rtl} dir="rtl"{/if}>{$val|escape:'html':'UTF-8'}</textarea>
                        {else}
                          <input type="text" name="s[{$fk}][{$l.id_lang}]" class="form-control" value="{$val|escape:'html':'UTF-8'}"{if $l.is_rtl} dir="rtl"{/if}>
                        {/if}
                      </div>
                    {/foreach}
                  </div>
                {/foreach}

                {* repeatable groups *}
                {foreach $sec.def.repeat as $rep}
                  {assign var=grp value=$rep.grp}
                  {assign var=idxlist value=$sec.rowidx[$grp]|default:[]}
                  <hr>
                  <div class="twd-repeat" data-grp="{$grp}"{if isset($rep.max)} data-max="{$rep.max}"{/if}>
                    <h4 style="margin-top:0">{$rep.label|escape:'html':'UTF-8'}</h4>
                    <div class="twd-rows">
                      {foreach $idxlist as $pos => $i}
                        <div class="twd-row" data-idx="{$i}">
                          <div class="twd-rowhead"><b>#{$pos+1}</b>
                            <button type="button" class="btn btn-default btn-xs twd-delrow" onclick="twdDelRow(this)"><i class="icon icon-trash"></i></button>
                          </div>
                          {foreach $rep.cols as $col}
                            {assign var=ck value=$col[0]}
                            {assign var=ctype value=$col[2]|default:'text'}
                            {if $ctype == 'image'}
                              {assign var=slot value="`$grp`__`$i`__`$ck`"}
                              {assign var=file value=$sec.images[$slot]|default:''}
                              <div class="twd-imgcell">
                                <label>{$col[1]|escape:'html':'UTF-8'}</label>
                                {if $file}<img src="{$dyn_upload_base}{$file|escape:'html':'UTF-8'}" alt="">{/if}
                                <input type="file" name="img_{$slot}" accept="image/*" class="form-control">
                                {if $file}<label class="twd-muted" style="font-weight:400"><input type="checkbox" name="reset_{$slot}" value="1"> {l s='Retirer' mod='twizacontent'}</label>{/if}
                              </div>
                            {else}
                              <div class="twd-field">
                                <label style="font-weight:600">{$col[1]|escape:'html':'UTF-8'}</label>
                                {foreach $dyn_langs as $l}
                                  {assign var=val value=$sec.payload[$l.id_lang][$grp][$i][$ck]|default:''}
                                  <div class="twd-lng"><span class="twd-iso">{$l.iso_code}</span>
                                    {if $ctype == 'textarea'}
                                      <textarea name="s[{$grp}][{$i}][{$ck}][{$l.id_lang}]" class="form-control" rows="2"{if $l.is_rtl} dir="rtl"{/if}>{$val|escape:'html':'UTF-8'}</textarea>
                                    {else}
                                      <input type="text" name="s[{$grp}][{$i}][{$ck}][{$l.id_lang}]" class="form-control" value="{$val|escape:'html':'UTF-8'}"{if $l.is_rtl} dir="rtl"{/if}>
                                    {/if}
                                  </div>
                                {/foreach}
                              </div>
                            {/if}
                          {/foreach}
                        </div>
                      {/foreach}
                    </div>

                    {* hidden row template for JS cloning — @IDX@ = row index, @N@ = display number.
                       Real name attributes are held in data-nametpl so the template never submits. *}
                    <template class="twd-rowtpl">
                      <div class="twd-row" data-idx="@IDX@">
                        <div class="twd-rowhead"><b>#@N@</b>
                          <button type="button" class="btn btn-default btn-xs twd-delrow" onclick="twdDelRow(this)"><i class="icon icon-trash"></i></button>
                        </div>
                        {foreach $rep.cols as $col}
                          {assign var=ck value=$col[0]}
                          {assign var=ctype value=$col[2]|default:'text'}
                          {if $ctype == 'image'}
                            <div class="twd-imgcell">
                              <label>{$col[1]|escape:'html':'UTF-8'}</label>
                              <input type="file" accept="image/*" class="form-control" data-nametpl="img_{$grp}__@IDX@__{$ck}">
                            </div>
                          {else}
                            <div class="twd-field">
                              <label style="font-weight:600">{$col[1]|escape:'html':'UTF-8'}</label>
                              {foreach $dyn_langs as $l}
                                <div class="twd-lng"><span class="twd-iso">{$l.iso_code}</span>
                                  {if $ctype == 'textarea'}
                                    <textarea class="form-control" rows="2" data-nametpl="s[{$grp}][@IDX@][{$ck}][{$l.id_lang}]"{if $l.is_rtl} dir="rtl"{/if}></textarea>
                                  {else}
                                    <input type="text" class="form-control" data-nametpl="s[{$grp}][@IDX@][{$ck}][{$l.id_lang}]"{if $l.is_rtl} dir="rtl"{/if}>
                                  {/if}
                                </div>
                              {/foreach}
                            </div>
                          {/if}
                        {/foreach}
                      </div>
                    </template>

                    <button type="button" class="btn btn-default btn-sm twd-addrow" onclick="twdAddRow(this)" data-grp="{$grp}">
                      <i class="icon icon-plus"></i> {l s='Ajouter une ligne' mod='twizacontent'}
                    </button>
                  </div>
                {/foreach}

                {* fixed image slots *}
                {if $sec.def.images}
                  <hr>
                  <div class="row">
                    {foreach $sec.def.images as $im}
                      {assign var=slot value=$im.slot}
                      {assign var=file value=$sec.images[$slot]|default:''}
                      <div class="col-md-4 twd-imgcell">
                        <label>{$im.label|escape:'html':'UTF-8'}</label>
                        {if $file}<img src="{$dyn_upload_base}{$file|escape:'html':'UTF-8'}" alt="">{/if}
                        <input type="file" name="img_{$slot}" accept="image/*" class="form-control">
                        {if $file}<label class="twd-muted" style="font-weight:400"><input type="checkbox" name="reset_{$slot}" value="1"> {l s='Réinitialiser' mod='twizacontent'}</label>{/if}
                      </div>
                    {/foreach}
                  </div>
                {/if}

                {* settings *}
                {if $sec.def.settings}
                  <hr>
                  <div class="row">
                    {foreach $sec.def.settings as $st}
                      {assign var=sk value=$st.key}
                      {assign var=cur value=$sec.settings[$sk]|default:$st.default}
                      <div class="col-md-4 form-group">
                        <label>{$st.label|escape:'html':'UTF-8'}</label>
                        <select name="opt[{$sk}]" class="form-control">
                          {foreach $st.options as $o}
                            <option value="{$o[0]}"{if $cur == $o[0]} selected{/if}>{$o[1]|escape:'html':'UTF-8'}</option>
                          {/foreach}
                        </select>
                      </div>
                    {/foreach}
                  </div>
                {/if}

                <div style="margin-top:12px">
                  <button type="submit" name="submitDynSection" class="btn btn-primary">
                    <i class="icon icon-save"></i> {l s='Enregistrer la section' mod='twizacontent'}
                  </button>
                </div>
              </form>
            {/if}
          </div>
        </div>
      {/foreach}
    {/if}
  </div>
</div>

<script>
function twdToggle(head){ head.parentNode.classList.toggle('collapsed'); }

function twdDelRow(btn){
  var row = btn.closest('.twd-row');
  if (row) row.parentNode.removeChild(row);
}

function twdAddRow(btn){
  var repeat = btn.closest('.twd-repeat');
  var rowsWrap = repeat.querySelector('.twd-rows');
  var tpl = repeat.querySelector('.twd-rowtpl');
  var max = repeat.getAttribute('data-max');
  var current = rowsWrap.querySelectorAll('.twd-row').length;
  if (max && current >= parseInt(max, 10)){
    alert('Maximum ' + max);
    return;
  }
  // next index = 1 + highest existing data-idx (keeps indices unique/stable)
  var next = 0;
  rowsWrap.querySelectorAll('.twd-row').forEach(function(r){
    var v = parseInt(r.getAttribute('data-idx'), 10);
    if (!isNaN(v) && v >= next) next = v + 1;
  });
  var html = tpl.innerHTML.replace(/@IDX@/g, next).replace(/@N@/g, next + 1);
  var wrap = document.createElement('div');
  wrap.innerHTML = html.trim();
  var node = wrap.firstElementChild;
  // activate the real name attributes (kept in data-nametpl so the template
  // itself never submits)
  node.querySelectorAll('[data-nametpl]').forEach(function(el){
    el.setAttribute('name', el.getAttribute('data-nametpl'));
    el.removeAttribute('data-nametpl');
  });
  rowsWrap.appendChild(node);
}
</script>
