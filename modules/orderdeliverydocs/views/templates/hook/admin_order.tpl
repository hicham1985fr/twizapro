<div class="card mt-2" id="orderDeliveryDocsCard">
    <div class="card-header">
        <h3 class="card-header-title">
            <i class="material-icons">local_shipping</i>
            {l s='Delivery Documents (External Carrier)' mod='orderdeliverydocs'}
        </h3>
    </div>
    <div class="card-body">
        {* Upload Form *}
        <form method="post" enctype="multipart/form-data" action="{$upload_url|escape:'html':'UTF-8'}" class="mb-3">
            <input type="hidden" name="delivery_doc_order_id" value="{$order_id|intval}" />

            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label class="form-control-label">{l s='Carrier Name' mod='orderdeliverydocs'}</label>
                        <input type="text" name="delivery_doc_carrier" class="form-control form-control-sm"
                               placeholder="{l s='e.g. Amana, DHL, Aramex...' mod='orderdeliverydocs'}" />
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label class="form-control-label">{l s='Reference / Tracking' mod='orderdeliverydocs'}</label>
                        <input type="text" name="delivery_doc_reference" class="form-control form-control-sm"
                               placeholder="{l s='Tracking number or reference' mod='orderdeliverydocs'}" />
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label class="form-control-label">{l s='PDF File' mod='orderdeliverydocs'} <span class="text-danger">*</span></label>
                        <div class="custom-file">
                            <input type="file" name="delivery_doc_file" class="custom-file-input" id="deliveryDocFile_{$order_id|intval}"
                                   accept="application/pdf,.pdf" required />
                            <label class="custom-file-label" for="deliveryDocFile_{$order_id|intval}" data-browse="{l s='Browse' mod='orderdeliverydocs'}">
                                {l s='Choose PDF file...' mod='orderdeliverydocs'}
                            </label>
                        </div>
                        <small class="form-text text-muted">{l s='Max size:' mod='orderdeliverydocs'} {$max_upload_size|intval} MB - {l s='PDF only' mod='orderdeliverydocs'}</small>
                    </div>
                </div>
            </div>

            <div class="text-right">
                <button type="submit" name="submitDeliveryDoc" class="btn btn-primary btn-sm">
                    <i class="material-icons">cloud_upload</i>
                    {l s='Upload Document' mod='orderdeliverydocs'}
                </button>
            </div>
        </form>

        <hr />

        {* Documents List *}
        {if $delivery_documents|count > 0}
            <div class="table-responsive">
                <table class="table table-striped table-sm">
                    <thead>
                        <tr>
                            <th>{l s='Date' mod='orderdeliverydocs'}</th>
                            <th>{l s='Carrier' mod='orderdeliverydocs'}</th>
                            <th>{l s='Reference' mod='orderdeliverydocs'}</th>
                            <th>{l s='File' mod='orderdeliverydocs'}</th>
                            <th>{l s='Size' mod='orderdeliverydocs'}</th>
                            <th>{l s='Uploaded by' mod='orderdeliverydocs'}</th>
                            <th class="text-right">{l s='Actions' mod='orderdeliverydocs'}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$delivery_documents item=doc}
                            <tr>
                                <td>{$doc.date_add|date_format:"%d/%m/%Y %H:%M"}</td>
                                <td>
                                    {if $doc.carrier_name}
                                        <span class="badge badge-info">{$doc.carrier_name|escape:'html':'UTF-8'}</span>
                                    {else}
                                        <span class="text-muted">-</span>
                                    {/if}
                                </td>
                                <td>{$doc.doc_reference|escape:'html':'UTF-8'}</td>
                                <td>
                                    <a href="{$link->getAdminLink('AdminOrderDeliveryDocs', true, [], ['action' => 'download', 'id_doc' => $doc.id_order_delivery_doc])}"
                                       target="_blank" rel="noopener noreferrer" title="{l s='Download' mod='orderdeliverydocs'}">
                                        <i class="material-icons" style="font-size:16px;vertical-align:middle;">picture_as_pdf</i>
                                        {$doc.original_filename|escape:'html':'UTF-8'}
                                    </a>
                                </td>
                                <td>{$doc.file_size_formatted|escape:'html':'UTF-8'}</td>
                                <td>{$doc.employee_name|escape:'html':'UTF-8'}</td>
                                <td class="text-right">
                                    <a href="{$link->getAdminLink('AdminOrderDeliveryDocs', true, [], ['action' => 'download', 'id_doc' => $doc.id_order_delivery_doc])}"
                                       class="btn btn-sm btn-outline-primary" target="_blank" title="{l s='View / Download' mod='orderdeliverydocs'}">
                                        <i class="material-icons" style="font-size:16px;">get_app</i>
                                    </a>
                                    <form method="post" action="{$upload_url|escape:'html':'UTF-8'}" style="display:inline;"
                                          onsubmit="return confirm('{l s='Are you sure you want to delete this document?' mod='orderdeliverydocs' js=1}');">
                                        <input type="hidden" name="delivery_doc_order_id" value="{$order_id|intval}" />
                                        <input type="hidden" name="delivery_doc_id" value="{$doc.id_order_delivery_doc|intval}" />
                                        <button type="submit" name="deleteDeliveryDoc" class="btn btn-sm btn-outline-danger" title="{l s='Delete' mod='orderdeliverydocs'}">
                                            <i class="material-icons" style="font-size:16px;">delete</i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
        {else}
            <div class="alert alert-info mb-0">
                <i class="material-icons">info</i>
                {l s='No delivery documents uploaded yet for this order.' mod='orderdeliverydocs'}
            </div>
        {/if}
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        var fileInput = document.getElementById('deliveryDocFile_{$order_id|intval}');
        if (fileInput) {
            fileInput.addEventListener('change', function(e) {
                var fileName = e.target.files[0] ? e.target.files[0].name : '{l s="Choose PDF file..." mod="orderdeliverydocs" js=1}';
                var label = this.nextElementSibling;
                if (label) {
                    label.textContent = fileName;
                }
            });
        }
    });
</script>
