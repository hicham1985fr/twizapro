
{**
 * Product Marketing Assets — Product Tab Template
 *
 * Renders inside the product edit page via displayAdminProductsExtra hook.
 * Includes direct file upload to cloud storage + manual URL paste.
 * Purely Back Office — no Front Office output.
 *}

<div id="pma-container" class="pma-marketing-assets" data-id-product="{$pma_id_product|intval}">

    {* ------------------------------------------------------------------ *}
    {*  HEADER                                                             *}
    {* ------------------------------------------------------------------ *}
    <div class="pma-header">
        <h3>
            <i class="material-icons">collections</i>
            Marketing &amp; Creatives
            <span class="badge badge-info pma-count">{$pma_asset_count|intval}</span>
        </h3>
        <p class="text-muted">
            Manage marketing assets linked to this product. Upload files directly to your cloud storage or paste external URLs.
        </p>
        <button type="button" class="btn btn-primary" id="pma-btn-add" data-toggle="modal" data-target="#pma-modal-form">
            <i class="material-icons">add</i> Add Asset
        </button>
    </div>

    {* ------------------------------------------------------------------ *}
    {*  ASSETS TABLE                                                       *}
    {* ------------------------------------------------------------------ *}
    <div class="pma-table-wrapper" style="margin-top:20px;">
        <table class="table table-striped table-hover" id="pma-assets-table">
            <thead>
                <tr>
                    <th style="width:50px;">Thumb</th>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Provider</th>
                    <th>Tags</th>
                    <th>Created By</th>
                    <th>Last Updated</th>
                    <th style="width:150px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                {if $pma_assets|count > 0}
                    {foreach from=$pma_assets item=asset}
                        <tr data-id-asset="{$asset.id_asset|intval}">
                            <td class="pma-thumb-cell">
                                {if $asset.thumbnail_url}
                                    <img src="{$asset.thumbnail_url|escape:'htmlall':'UTF-8'}"
                                         alt="" class="pma-thumb-img"
                                         onerror="this.style.display='none'">
                                {else}
                                    <span class="pma-thumb-placeholder">
                                        <i class="material-icons">
                                            {if $asset.asset_type == 'video'}videocam
                                            {elseif $asset.asset_type == 'image'}image
                                            {elseif $asset.asset_type == 'document'}description
                                            {elseif $asset.asset_type == 'ad_copy'}text_fields
                                            {elseif $asset.asset_type == 'brief'}assignment
                                            {else}attach_file{/if}
                                        </i>
                                    </span>
                                {/if}
                            </td>
                            <td>{$asset.title}</td>
                            <td><span class="label label-default pma-type-badge">{$asset.asset_type|escape:'htmlall':'UTF-8'}</span></td>
                            <td>{$asset.storage_provider|escape:'htmlall':'UTF-8'}</td>
                            <td>{$asset.tags}</td>
                            <td>{$asset.employee_name}</td>
                            <td>{$asset.updated_at|escape:'htmlall':'UTF-8'}</td>
                            <td class="pma-actions">
                                <a href="{$asset.external_url|escape:'htmlall':'UTF-8'}"
                                   target="_blank" rel="noopener noreferrer"
                                   class="btn btn-sm btn-default" title="Open in new tab">
                                    <i class="material-icons">open_in_new</i>
                                </a>
                                <button type="button" class="btn btn-sm btn-default pma-btn-edit"
                                        data-id-asset="{$asset.id_asset|intval}" title="Edit">
                                    <i class="material-icons">edit</i>
                                </button>
                                <button type="button" class="btn btn-sm btn-danger pma-btn-delete"
                                        data-id-asset="{$asset.id_asset|intval}" title="Delete">
                                    <i class="material-icons">delete</i>
                                </button>
                            </td>
                        </tr>
                    {/foreach}
                {else}
                    <tr class="pma-empty-row">
                        <td colspan="8" class="text-center text-muted" style="padding:30px 0;">
                            <i class="material-icons" style="font-size:48px;opacity:0.3;">cloud_off</i><br>
                            No marketing assets yet. Click <strong>Add Asset</strong> to begin.
                        </td>
                    </tr>
                {/if}
            </tbody>
        </table>
    </div>

    {* ------------------------------------------------------------------ *}
    {*  MODAL — ADD / EDIT FORM                                            *}
    {* ------------------------------------------------------------------ *}
    <div class="modal fade" id="pma-modal-form" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title" id="pma-modal-title">Add Marketing Asset</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger pma-form-error" style="display:none;"></div>
                    <div class="alert alert-success pma-form-success" style="display:none;"></div>

                    <input type="hidden" id="pma-field-id-asset" value="">

                    {* Row 1: Title *}
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label required">Title</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" id="pma-field-title"
                                   maxlength="255" required placeholder="e.g. Spring Campaign Hero Image">
                        </div>
                    </div>

                    {* Row 2: Asset Type *}
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label required">Asset Type</label>
                        <div class="col-sm-9">
                            <select class="form-control" id="pma-field-asset-type">
                                {foreach from=$pma_asset_types item=type}
                                    <option value="{$type|escape:'htmlall':'UTF-8'}">{$type|escape:'htmlall':'UTF-8'}</option>
                                {/foreach}
                            </select>
                        </div>
                    </div>

                    {* Row 3: Storage Provider *}
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label required">Storage Provider</label>
                        <div class="col-sm-9">
                            <select class="form-control" id="pma-field-provider">
                                {foreach from=$pma_providers item=prov}
                                    <option value="{$prov|escape:'htmlall':'UTF-8'}">{$prov|escape:'htmlall':'UTF-8'}</option>
                                {/foreach}
                            </select>
                        </div>
                    </div>

                    {* Row 4: Source Toggle — Upload vs Paste URL *}
                    <div class="form-group row" id="pma-source-toggle-row">
                        <label class="col-sm-3 col-form-label">File Source</label>
                        <div class="col-sm-9">
                            <div class="pma-source-toggle">
                                <button type="button" class="btn btn-sm pma-source-btn active" data-source="upload">
                                    <i class="material-icons" style="font-size:16px;vertical-align:middle;">cloud_upload</i>
                                    Upload File
                                </button>
                                <button type="button" class="btn btn-sm pma-source-btn" data-source="url">
                                    <i class="material-icons" style="font-size:16px;vertical-align:middle;">link</i>
                                    Paste URL
                                </button>
                            </div>
                        </div>
                    </div>

                    {* Upload Zone *}
                    <div class="form-group row" id="pma-upload-zone-wrapper">
                        <label class="col-sm-3 col-form-label">Upload</label>
                        <div class="col-sm-9">
                            <div id="pma-dropzone" class="pma-dropzone">
                                <input type="file" id="pma-file-input" class="pma-file-input"
                                       accept=".jpg,.jpeg,.png,.gif,.webp,.svg,.bmp,.tiff,.tif,.mp4,.mov,.avi,.webm,.mkv,.mpeg,.mpg,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.rar">

                                {* Default state *}
                                <div class="pma-dropzone-content" id="pma-dropzone-default">
                                    <i class="material-icons pma-dropzone-icon">cloud_upload</i>
                                    <p class="pma-dropzone-text">
                                        <strong>Drag &amp; drop your file here</strong><br>
                                        <span class="text-muted">or click to browse from your computer</span>
                                    </p>
                                    <p class="text-muted pma-dropzone-hint">
                                        Images, videos, documents — Max 200 MB<br>
                                        File will be uploaded to the selected storage provider
                                    </p>
                                </div>

                                {* File selected state *}
                                <div class="pma-dropzone-selected" id="pma-dropzone-selected" style="display:none;">
                                    <div class="pma-selected-file-info">
                                        <i class="material-icons pma-file-icon" id="pma-selected-icon">insert_drive_file</i>
                                        <div>
                                            <strong id="pma-selected-filename">—</strong><br>
                                            <span class="text-muted" id="pma-selected-filesize">—</span>
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-danger" id="pma-btn-clear-file">
                                        <i class="material-icons" style="font-size:14px;vertical-align:middle;">close</i> Remove
                                    </button>
                                </div>

                                {* Upload progress *}
                                <div class="pma-upload-progress" id="pma-upload-progress" style="display:none;">
                                    <i class="material-icons pma-spin" style="font-size:28px;color:#25b9d7;">autorenew</i>
                                    <p style="margin:8px 0 0;">
                                        <strong id="pma-upload-status">Uploading to provider...</strong><br>
                                        <span class="text-muted" id="pma-upload-percent">0%</span>
                                    </p>
                                    <div class="progress" style="width:100%;margin-top:10px;height:6px;">
                                        <div class="progress-bar progress-bar-striped progress-bar-animated bg-info"
                                             id="pma-progress-bar"
                                             role="progressbar" style="width:0%"></div>
                                    </div>
                                </div>

                                {* Upload success *}
                                <div class="pma-upload-success" id="pma-upload-success" style="display:none;">
                                    <i class="material-icons" style="font-size:36px;color:#72c279;">check_circle</i>
                                    <p style="margin:8px 0 0;">
                                        <strong>Upload complete!</strong><br>
                                        <span class="text-muted" id="pma-upload-result-url">—</span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {* Manual URL (hidden by default) *}
                    <div class="form-group row" id="pma-url-manual-wrapper" style="display:none;">
                        <label class="col-sm-3 col-form-label required">External URL</label>
                        <div class="col-sm-9">
                            <input type="url" class="form-control" id="pma-field-url"
                                   placeholder="https://s3.amazonaws.com/bucket/file.jpg">
                            <small class="text-muted">Must be a valid HTTPS URL.</small>
                        </div>
                    </div>

                    {* Thumbnail URL *}
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Thumbnail URL</label>
                        <div class="col-sm-9">
                            <input type="url" class="form-control" id="pma-field-thumbnail"
                                   placeholder="https://...">
                            <div id="pma-thumb-preview" style="margin-top:10px;display:none;">
                                <img src="" alt="preview" style="max-height:120px;border:1px solid #ddd;border-radius:4px;">
                            </div>
                        </div>
                    </div>

                    {* Description *}
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Description</label>
                        <div class="col-sm-9">
                            <textarea class="form-control" id="pma-field-description" rows="3"
                                      placeholder="Optional internal notes about this asset"></textarea>
                        </div>
                    </div>

                    {* Tags *}
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Tags</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" id="pma-field-tags"
                                   maxlength="255" placeholder="e.g. spring, hero, banner">
                            <small class="text-muted">Comma-separated.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="pma-btn-save">
                        <i class="material-icons">save</i> Save Asset
                    </button>
                </div>
            </div>
        </div>
    </div>

    {* ------------------------------------------------------------------ *}
    {*  DELETE CONFIRMATION MODAL                                          *}
    {* ------------------------------------------------------------------ *}
    <div class="modal fade" id="pma-modal-delete" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Confirm Deletion</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this asset? This action cannot be undone.</p>
                    <input type="hidden" id="pma-delete-id-asset" value="">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="pma-btn-confirm-delete">
                        <i class="material-icons">delete_forever</i> Delete
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>
