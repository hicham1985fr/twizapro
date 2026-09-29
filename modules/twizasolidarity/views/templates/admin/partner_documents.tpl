{*
 * TWIZA Solidarity — documents for partners (ADR-301). Stored where the web
 * server cannot serve them; a partner gets one through its space only.
 *}
<div class="ts-admin ts-partner-documents">
  {if $ts_can_edit}
    <div class="panel">
      <div class="panel-heading"><i class="icon-upload"></i> {l s='Publish a document' d='Modules.Twizasolidarity.Admin'}</div>
      <p class="ts-intro">{l s='A charter, criteria, a procedure or a partner\'s contract. Partners download it from their space; the file is never at a public address. Accepted:' d='Modules.Twizasolidarity.Admin'} {$ts_types|escape:'html':'UTF-8'} · {$ts_max_mb|intval} MB</p>
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" enctype="multipart/form-data">
        <input type="hidden" name="ts_action" value="publish">
        <div class="row">
          <div class="col-md-6 form-group">
            <label for="ts_title">{l s='Title' d='Modules.Twizasolidarity.Admin'}</label>
            <input id="ts_title" name="ts_title" type="text" maxlength="160" class="form-control" dir="auto" required>
          </div>
          <div class="col-md-6 form-group">
            <label for="ts_category">{l s='Kind of document' d='Modules.Twizasolidarity.Admin'}</label>
            <select id="ts_category" name="ts_category" class="form-control">
              {foreach from=$ts_categories key=k item=label}<option value="{$k|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
        </div>
        <div class="form-group">
          <label for="ts_description">{l s='Description (optional)' d='Modules.Twizasolidarity.Admin'}</label>
          <input id="ts_description" name="ts_description" type="text" maxlength="500" class="form-control" dir="auto">
        </div>
        <div class="row">
          <div class="col-md-4 form-group">
            <label for="ts_audience">{l s='For whom' d='Modules.Twizasolidarity.Admin'}</label>
            <select id="ts_audience" name="ts_audience" class="form-control">
              <option value="all">{l s='Every partner' d='Modules.Twizasolidarity.Admin'}</option>
              <option value="kind">{l s='One role' d='Modules.Twizasolidarity.Admin'}</option>
              <option value="partner">{l s='One partner (its owners only)' d='Modules.Twizasolidarity.Admin'}</option>
            </select>
          </div>
          <div class="col-md-4 form-group">
            <label for="ts_audience_kind">{l s='Role' d='Modules.Twizasolidarity.Admin'}</label>
            <select id="ts_audience_kind" name="ts_audience_kind" class="form-control">
              {foreach from=$ts_kinds key=k item=label}<option value="{$k|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
          <div class="col-md-4 form-group">
            <label for="ts_partner">{l s='Partner' d='Modules.Twizasolidarity.Admin'}</label>
            <select id="ts_partner" name="ts_partner" class="form-control">
              <option value="0">—</option>
              {foreach from=$ts_partners item=p}<option value="{$p.id|intval}">{$p.name|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
        </div>
        <div class="form-group">
          <label for="ts_file">{l s='File' d='Modules.Twizasolidarity.Admin'}</label>
          <input id="ts_file" name="ts_file" type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" required>
        </div>
        <button type="submit" name="submitTsDocument" value="1" class="btn btn-primary">{l s='Publish' d='Modules.Twizasolidarity.Admin'}</button>
      </form>
    </div>
  {/if}

  <div class="panel">
    <div class="panel-heading"><i class="icon-folder-open"></i> {l s='Published documents' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_documents|@count|intval}</span></div>
    {if $ts_documents}
      <table class="table">
        <thead><tr>
          <th>{l s='Title' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Kind of document' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='For whom' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='File' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Published' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_documents item=doc}
            <tr{if !$doc.active} class="text-muted"{/if}>
              <td dir="auto"><strong>{$doc.title|escape:'html':'UTF-8'}</strong> <span class="text-muted">{$doc.code|escape:'html':'UTF-8'}</span></td>
              <td>{$ts_categories[$doc.category]|default:''|escape:'html':'UTF-8'}</td>
              <td>
                {if $doc.audience == 'all'}{l s='Every partner' d='Modules.Twizasolidarity.Admin'}
                {elseif $doc.audience == 'kind'}{$ts_kinds[$doc.audience_kind]|default:''|escape:'html':'UTF-8'}
                {else}{$doc.partner_name|escape:'html':'UTF-8'}{/if}
              </td>
              <td dir="auto">{$doc.original_name|escape:'html':'UTF-8'} · {$doc.size_kb|intval} KB</td>
              <td>{$doc.created_at|escape:'html':'UTF-8'}</td>
              <td>
                {if $ts_can_edit}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
                    <input type="hidden" name="ts_document" value="{$doc.id_ts_partner_document|intval}">
                    {if $doc.active}
                      <input type="hidden" name="ts_action" value="withdraw">
                      <button type="submit" name="submitTsDocument" value="1" class="btn btn-default btn-sm">{l s='Withdraw' d='Modules.Twizasolidarity.Admin'}</button>
                    {else}
                      <input type="hidden" name="ts_action" value="restore">
                      <button type="submit" name="submitTsDocument" value="1" class="btn btn-default btn-sm">{l s='Make visible again' d='Modules.Twizasolidarity.Admin'}</button>
                    {/if}
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='Nothing published yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
</div>
