/**
 * Product Marketing Assets — Back Office JavaScript
 *
 * Handles:
 *   - CRUD operations via AJAX for the product tab
 *   - Direct file upload to cloud storage via the admin controller
 *   - Drag & drop + file picker UX
 *   - Source toggle (Upload File vs Paste URL)
 *
 * All requests include the CSRF token (pma_token).
 */

(function () {
    'use strict';

    /* ------------------------------------------------------------------
     *  CONFIG
     * ------------------------------------------------------------------ */

    var ajaxUrl = typeof pma_ajax_url !== 'undefined' ? pma_ajax_url : '';
    var csrfToken = typeof pma_token !== 'undefined' ? pma_token : '';

    // Internal state
    var selectedFile = null;      // File object from input/drop
    var uploadedUrl = '';          // URL returned after upload
    var currentSource = 'upload'; // 'upload' or 'url'

    /* ------------------------------------------------------------------
     *  HELPERS
     * ------------------------------------------------------------------ */

    function getProductId() {
        var container = document.getElementById('pma-container');
        return container ? parseInt(container.getAttribute('data-id-product'), 10) || 0 : 0;
    }

    function showFormError(msg) {
        var el = document.querySelector('.pma-form-error');
        if (el) {
            el.textContent = msg;
            el.style.display = 'block';
        }
        var success = document.querySelector('.pma-form-success');
        if (success) success.style.display = 'none';
    }

    function showFormSuccess(msg) {
        var el = document.querySelector('.pma-form-success');
        if (el) {
            el.textContent = msg;
            el.style.display = 'block';
        }
        var err = document.querySelector('.pma-form-error');
        if (err) err.style.display = 'none';
    }

    function hideFormMessages() {
        var el = document.querySelector('.pma-form-error');
        if (el) { el.style.display = 'none'; el.textContent = ''; }
        var el2 = document.querySelector('.pma-form-success');
        if (el2) { el2.style.display = 'none'; el2.textContent = ''; }
    }

    function setLoading(state) {
        var container = document.getElementById('pma-container');
        if (container) {
            container.classList.toggle('pma-loading', state);
        }
    }

    function escapeHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    function getAssetIcon(type) {
        var icons = {
            video: 'videocam',
            image: 'image',
            document: 'description',
            ad_copy: 'text_fields',
            brief: 'assignment'
        };
        return icons[type] || 'attach_file';
    }

    function formatFileSize(bytes) {
        if (bytes === 0) return '0 Bytes';
        var k = 1024;
        var sizes = ['Bytes', 'KB', 'MB', 'GB'];
        var i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }

    function getFileIcon(filename) {
        var ext = filename.split('.').pop().toLowerCase();
        var map = {
            jpg: 'image', jpeg: 'image', png: 'image', gif: 'image',
            webp: 'image', svg: 'image', bmp: 'image',
            mp4: 'videocam', mov: 'videocam', avi: 'videocam',
            webm: 'videocam', mkv: 'videocam',
            pdf: 'picture_as_pdf',
            doc: 'description', docx: 'description',
            xls: 'table_chart', xlsx: 'table_chart',
            ppt: 'slideshow', pptx: 'slideshow',
            zip: 'archive', rar: 'archive'
        };
        return map[ext] || 'insert_drive_file';
    }

    /* ------------------------------------------------------------------
     *  AJAX REQUEST (standard form data)
     * ------------------------------------------------------------------ */

    function pmaAjax(action, data, callback) {
        data = data || {};
        data.ajax = 1;
        data.ajax_action = action;
        data.pma_token = csrfToken;

        var params = new URLSearchParams();
        for (var key in data) {
            if (data.hasOwnProperty(key)) {
                params.append(key, data[key]);
            }
        }

        var xhr = new XMLHttpRequest();
        xhr.open('POST', ajaxUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.onload = function () {
            if (xhr.status === 200) {
                try {
                    callback(null, JSON.parse(xhr.responseText));
                } catch (e) {
                    callback('Invalid server response.');
                }
            } else {
                callback('Server error (HTTP ' + xhr.status + ').');
            }
        };

        xhr.onerror = function () {
            callback('Network error. Please try again.');
        };

        xhr.send(params.toString());
    }

    /* ------------------------------------------------------------------
     *  FILE UPLOAD (multipart/form-data with progress)
     * ------------------------------------------------------------------ */

    function uploadFileToProvider(file, callback) {
        var idProduct = getProductId();
        var provider = document.getElementById('pma-field-provider').value;
        var assetType = document.getElementById('pma-field-asset-type').value;

        var formData = new FormData();
        formData.append('ajax', '1');
        formData.append('ajax_action', 'upload');
        formData.append('pma_token', csrfToken);
        formData.append('id_product', idProduct);
        formData.append('storage_provider', provider);
        formData.append('asset_type', assetType);
        formData.append('pma_file', file);

        var xhr = new XMLHttpRequest();
        xhr.open('POST', ajaxUrl, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        // Progress
        xhr.upload.addEventListener('progress', function (e) {
            if (e.lengthComputable) {
                var pct = Math.round((e.loaded / e.total) * 100);
                var bar = document.getElementById('pma-progress-bar');
                var pctLabel = document.getElementById('pma-upload-percent');
                if (bar) bar.style.width = pct + '%';
                if (pctLabel) pctLabel.textContent = pct + '%';

                if (pct >= 100) {
                    var status = document.getElementById('pma-upload-status');
                    if (status) status.textContent = 'Processing on server...';
                }
            }
        });

        xhr.onload = function () {
            if (xhr.status === 200) {
                try {
                    var res = JSON.parse(xhr.responseText);
                    callback(null, res);
                } catch (e) {
                    callback('Invalid server response.');
                }
            } else {
                callback('Upload failed (HTTP ' + xhr.status + ').');
            }
        };

        xhr.onerror = function () {
            callback('Network error during upload.');
        };

        xhr.send(formData);
    }

    /* ------------------------------------------------------------------
     *  DROPZONE STATE MANAGEMENT
     * ------------------------------------------------------------------ */

    function showDropzoneState(state) {
        // States: default, selected, uploading, success
        var zones = {
            default: document.getElementById('pma-dropzone-default'),
            selected: document.getElementById('pma-dropzone-selected'),
            uploading: document.getElementById('pma-upload-progress'),
            success: document.getElementById('pma-upload-success')
        };

        var dropzone = document.getElementById('pma-dropzone');

        for (var key in zones) {
            if (zones[key]) zones[key].style.display = (key === state) ? 'block' : 'none';
        }

        // Toggle dropzone classes
        if (dropzone) {
            dropzone.classList.remove('pma-uploaded', 'pma-uploading');
            if (state === 'uploading') dropzone.classList.add('pma-uploading');
            if (state === 'success') dropzone.classList.add('pma-uploaded');
        }
    }

    function handleFileSelected(file) {
        if (!file) return;

        // Basic client-side validation
        var maxSize = 200 * 1024 * 1024; // 200 MB
        if (file.size > maxSize) {
            showFormError('File too large. Maximum: 200 MB.');
            return;
        }

        selectedFile = file;
        uploadedUrl = '';

        // Show selected state
        var nameEl = document.getElementById('pma-selected-filename');
        var sizeEl = document.getElementById('pma-selected-filesize');
        var iconEl = document.getElementById('pma-selected-icon');

        if (nameEl) nameEl.textContent = file.name;
        if (sizeEl) sizeEl.textContent = formatFileSize(file.size);
        if (iconEl) iconEl.textContent = getFileIcon(file.name);

        showDropzoneState('selected');

        // Auto-fill title if empty
        var titleField = document.getElementById('pma-field-title');
        if (titleField && !titleField.value.trim()) {
            var baseName = file.name.replace(/\.[^/.]+$/, '').replace(/[_-]/g, ' ');
            titleField.value = baseName;
        }

        // Auto-detect asset type from file extension
        autoDetectAssetType(file.name);
    }

    function autoDetectAssetType(filename) {
        var ext = filename.split('.').pop().toLowerCase();
        var typeField = document.getElementById('pma-field-asset-type');
        if (!typeField) return;

        var imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'tiff', 'tif'];
        var videoExts = ['mp4', 'mov', 'avi', 'webm', 'mkv', 'mpeg', 'mpg'];
        var docExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip', 'rar'];

        if (imageExts.indexOf(ext) !== -1) typeField.value = 'image';
        else if (videoExts.indexOf(ext) !== -1) typeField.value = 'video';
        else if (docExts.indexOf(ext) !== -1) typeField.value = 'document';
    }

    function clearFile() {
        selectedFile = null;
        uploadedUrl = '';
        var fileInput = document.getElementById('pma-file-input');
        if (fileInput) fileInput.value = '';
        showDropzoneState('default');

        // Reset progress
        var bar = document.getElementById('pma-progress-bar');
        var pctLabel = document.getElementById('pma-upload-percent');
        var status = document.getElementById('pma-upload-status');
        if (bar) bar.style.width = '0%';
        if (pctLabel) pctLabel.textContent = '0%';
        if (status) status.textContent = 'Uploading to provider...';
    }

    /* ------------------------------------------------------------------
     *  SOURCE TOGGLE (Upload vs URL)
     * ------------------------------------------------------------------ */

    function setSource(source) {
        currentSource = source;

        var uploadWrapper = document.getElementById('pma-upload-zone-wrapper');
        var urlWrapper = document.getElementById('pma-url-manual-wrapper');
        var toggleRow = document.getElementById('pma-source-toggle-row');

        if (source === 'upload') {
            if (uploadWrapper) uploadWrapper.style.display = '';
            if (urlWrapper) urlWrapper.style.display = 'none';
        } else {
            if (uploadWrapper) uploadWrapper.style.display = 'none';
            if (urlWrapper) urlWrapper.style.display = '';
        }

        // Update toggle buttons
        var btns = document.querySelectorAll('.pma-source-btn');
        btns.forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-source') === source);
        });
    }

    /* ------------------------------------------------------------------
     *  RENDER TABLE
     * ------------------------------------------------------------------ */

    function refreshTable() {
        var idProduct = getProductId();
        if (!idProduct) return;

        setLoading(true);

        pmaAjax('list', { id_product: idProduct }, function (err, res) {
            setLoading(false);

            if (err || !res.success) {
                console.error('PMA: Failed to load assets', err || res.error);
                return;
            }

            var tbody = document.querySelector('#pma-assets-table tbody');
            if (!tbody) return;

            tbody.innerHTML = '';

            var assets = res.data || [];

            var badge = document.querySelector('.pma-count');
            if (badge) badge.textContent = assets.length;

            if (assets.length === 0) {
                tbody.innerHTML =
                    '<tr class="pma-empty-row"><td colspan="8" class="text-center text-muted" style="padding:30px 0;">' +
                    '<i class="material-icons" style="font-size:48px;opacity:0.3;">cloud_off</i><br>' +
                    'No marketing assets yet. Click <strong>Add Asset</strong> to begin.</td></tr>';
                return;
            }

            assets.forEach(function (a) {
                var thumbHtml;
                if (a.thumbnail_url) {
                    thumbHtml = '<img src="' + escapeHtml(a.thumbnail_url) + '" alt="" class="pma-thumb-img" onerror="this.style.display=\'none\'">';
                } else {
                    thumbHtml = '<span class="pma-thumb-placeholder"><i class="material-icons">' + getAssetIcon(a.asset_type) + '</i></span>';
                }

                var row = document.createElement('tr');
                row.setAttribute('data-id-asset', a.id_asset);
                row.innerHTML =
                    '<td class="pma-thumb-cell">' + thumbHtml + '</td>' +
                    '<td>' + escapeHtml(a.title) + '</td>' +
                    '<td><span class="label label-default pma-type-badge">' + escapeHtml(a.asset_type) + '</span></td>' +
                    '<td>' + escapeHtml(a.storage_provider) + '</td>' +
                    '<td>' + escapeHtml(a.tags) + '</td>' +
                    '<td>' + escapeHtml(a.employee_name) + '</td>' +
                    '<td>' + escapeHtml(a.updated_at) + '</td>' +
                    '<td class="pma-actions">' +
                        '<a href="' + escapeHtml(a.external_url) + '" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-default" title="Open"><i class="material-icons">open_in_new</i></a>' +
                        '<button type="button" class="btn btn-sm btn-default pma-btn-edit" data-id-asset="' + parseInt(a.id_asset) + '" title="Edit"><i class="material-icons">edit</i></button>' +
                        '<button type="button" class="btn btn-sm btn-danger pma-btn-delete" data-id-asset="' + parseInt(a.id_asset) + '" title="Delete"><i class="material-icons">delete</i></button>' +
                    '</td>';

                tbody.appendChild(row);
            });

            bindRowActions();
        });
    }

    /* ------------------------------------------------------------------
     *  FORM HANDLING
     * ------------------------------------------------------------------ */

    function resetForm() {
        document.getElementById('pma-field-id-asset').value = '';
        document.getElementById('pma-field-title').value = '';
        document.getElementById('pma-field-asset-type').value = 'image';
        document.getElementById('pma-field-provider').value = 's3';
        document.getElementById('pma-field-url').value = '';
        document.getElementById('pma-field-thumbnail').value = '';
        document.getElementById('pma-field-description').value = '';
        document.getElementById('pma-field-tags').value = '';

        var preview = document.getElementById('pma-thumb-preview');
        if (preview) preview.style.display = 'none';

        hideFormMessages();
        clearFile();
        setSource('upload');

        // Show source toggle for create mode
        var toggleRow = document.getElementById('pma-source-toggle-row');
        if (toggleRow) toggleRow.style.display = '';
    }

    function populateForm(data) {
        document.getElementById('pma-field-id-asset').value = data.id_asset || '';
        document.getElementById('pma-field-title').value = data.title || '';
        document.getElementById('pma-field-asset-type').value = data.asset_type || 'image';
        document.getElementById('pma-field-provider').value = data.storage_provider || 's3';
        document.getElementById('pma-field-url').value = data.external_url || '';
        document.getElementById('pma-field-thumbnail').value = data.thumbnail_url || '';
        document.getElementById('pma-field-description').value = data.description || '';
        document.getElementById('pma-field-tags').value = data.tags || '';

        updateThumbnailPreview();

        // In edit mode, show URL mode by default (existing assets already have a URL)
        setSource('url');

        // Show source toggle so user can re-upload if desired
        var toggleRow = document.getElementById('pma-source-toggle-row');
        if (toggleRow) toggleRow.style.display = '';
    }

    function getFormData() {
        return {
            id_product: getProductId(),
            title: document.getElementById('pma-field-title').value.trim(),
            asset_type: document.getElementById('pma-field-asset-type').value,
            storage_provider: document.getElementById('pma-field-provider').value,
            external_url: document.getElementById('pma-field-url').value.trim(),
            thumbnail_url: document.getElementById('pma-field-thumbnail').value.trim(),
            description: document.getElementById('pma-field-description').value.trim(),
            tags: document.getElementById('pma-field-tags').value.trim()
        };
    }

    function validateForm(data) {
        if (!data.title) return 'Title is required.';

        if (currentSource === 'url') {
            if (!data.external_url) return 'External URL is required.';
            if (data.external_url.indexOf('https://') !== 0) return 'URL must start with https://';
        } else {
            // Upload mode: we need either a file or an already-uploaded URL
            if (!selectedFile && !uploadedUrl) {
                return 'Please select a file to upload or switch to "Paste URL" mode.';
            }
        }

        return null;
    }

    function updateThumbnailPreview() {
        var url = document.getElementById('pma-field-thumbnail').value.trim();
        var preview = document.getElementById('pma-thumb-preview');
        if (!preview) return;

        if (url && url.indexOf('https://') === 0) {
            var img = preview.querySelector('img');
            img.src = url;
            preview.style.display = 'block';
        } else {
            preview.style.display = 'none';
        }
    }

    /* ------------------------------------------------------------------
     *  SAVE FLOW (with upload step if needed)
     * ------------------------------------------------------------------ */

    function handleSave() {
        hideFormMessages();

        var data = getFormData();

        // If in upload mode and we have a file but haven't uploaded yet
        if (currentSource === 'upload' && selectedFile && !uploadedUrl) {
            var error = validateForm(data);
            // Allow save to proceed — we'll upload first
            if (!data.title) {
                showFormError('Title is required.');
                return;
            }

            // Step 1: Upload the file
            showDropzoneState('uploading');
            var saveBtn = document.getElementById('pma-btn-save');
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<i class="material-icons pma-spin">autorenew</i> Uploading...';

            uploadFileToProvider(selectedFile, function (err, res) {
                if (err || !res.success) {
                    showDropzoneState('selected');
                    showFormError(err || res.error || 'Upload failed.');
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = '<i class="material-icons">save</i> Save Asset';
                    return;
                }

                // Upload succeeded — store the URL
                uploadedUrl = res.url;
                document.getElementById('pma-field-url').value = res.url;

                // Show success in dropzone
                var resultUrl = document.getElementById('pma-upload-result-url');
                if (resultUrl) {
                    // Show truncated URL
                    var displayUrl = res.url.length > 60 ? res.url.substring(0, 60) + '...' : res.url;
                    resultUrl.textContent = displayUrl;
                }
                showDropzoneState('success');
                showFormSuccess('File uploaded successfully!');

                // Step 2: Now save the asset metadata
                data.external_url = res.url;
                saveAssetMetadata(data);
            });
        } else {
            // URL mode or already uploaded — just validate and save
            if (currentSource === 'upload' && uploadedUrl) {
                data.external_url = uploadedUrl;
            }

            var error = validateForm(data);
            if (error) {
                showFormError(error);
                return;
            }

            saveAssetMetadata(data);
        }
    }

    function saveAssetMetadata(data) {
        var idAsset = document.getElementById('pma-field-id-asset').value;
        var action = idAsset ? 'update' : 'create';

        if (idAsset) {
            data.id_asset = idAsset;
        }

        var saveBtn = document.getElementById('pma-btn-save');
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<i class="material-icons pma-spin">autorenew</i> Saving...';

        pmaAjax(action, data, function (err, res) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<i class="material-icons">save</i> Save Asset';

            if (err || !res.success) {
                showFormError(err || res.error || 'An error occurred.');
                return;
            }

            $('#pma-modal-form').modal('hide');
            refreshTable();
        });
    }

    /* ------------------------------------------------------------------
     *  EVENT BINDINGS
     * ------------------------------------------------------------------ */

    function bindRowActions() {
        // Edit buttons
        document.querySelectorAll('.pma-btn-edit').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var idAsset = parseInt(this.getAttribute('data-id-asset'));
                if (!idAsset) return;

                setLoading(true);

                pmaAjax('get', { id_asset: idAsset }, function (err, res) {
                    setLoading(false);

                    if (err || !res.success) {
                        alert(err || res.error || 'Failed to load asset.');
                        return;
                    }

                    resetForm();
                    populateForm(res.data);
                    document.getElementById('pma-modal-title').textContent = 'Edit Marketing Asset';
                    $('#pma-modal-form').modal('show');
                });
            });
        });

        // Delete buttons
        document.querySelectorAll('.pma-btn-delete').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var idAsset = parseInt(this.getAttribute('data-id-asset'));
                if (!idAsset) return;
                document.getElementById('pma-delete-id-asset').value = idAsset;
                $('#pma-modal-delete').modal('show');
            });
        });
    }

    /* ------------------------------------------------------------------
     *  INIT
     * ------------------------------------------------------------------ */

    document.addEventListener('DOMContentLoaded', function () {
        if (!document.getElementById('pma-container')) return;

        // ---- Add button ----
        var addBtn = document.getElementById('pma-btn-add');
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                resetForm();
                document.getElementById('pma-modal-title').textContent = 'Add Marketing Asset';
            });
        }

        // ---- Source toggle buttons ----
        document.querySelectorAll('.pma-source-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setSource(this.getAttribute('data-source'));
            });
        });

        // ---- File input change ----
        var fileInput = document.getElementById('pma-file-input');
        if (fileInput) {
            fileInput.addEventListener('change', function () {
                if (this.files && this.files[0]) {
                    handleFileSelected(this.files[0]);
                }
            });
        }

        // ---- Drag & Drop ----
        var dropzone = document.getElementById('pma-dropzone');
        if (dropzone) {
            ['dragenter', 'dragover'].forEach(function (evt) {
                dropzone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.add('pma-dragover');
                });
            });

            ['dragleave', 'drop'].forEach(function (evt) {
                dropzone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.remove('pma-dragover');
                });
            });

            dropzone.addEventListener('drop', function (e) {
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                    handleFileSelected(e.dataTransfer.files[0]);
                    // Update the file input as well
                    var dt = new DataTransfer();
                    dt.items.add(e.dataTransfer.files[0]);
                    var fi = document.getElementById('pma-file-input');
                    if (fi) fi.files = dt.files;
                }
            });
        }

        // ---- Clear file button ----
        var clearBtn = document.getElementById('pma-btn-clear-file');
        if (clearBtn) {
            clearBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                clearFile();
            });
        }

        // ---- Thumbnail preview ----
        var thumbField = document.getElementById('pma-field-thumbnail');
        if (thumbField) {
            thumbField.addEventListener('change', updateThumbnailPreview);
            thumbField.addEventListener('blur', updateThumbnailPreview);
        }

        // ---- Save button ----
        var saveBtn = document.getElementById('pma-btn-save');
        if (saveBtn) {
            saveBtn.addEventListener('click', handleSave);
        }

        // ---- Confirm delete ----
        var confirmDeleteBtn = document.getElementById('pma-btn-confirm-delete');
        if (confirmDeleteBtn) {
            confirmDeleteBtn.addEventListener('click', function () {
                var idAsset = document.getElementById('pma-delete-id-asset').value;
                if (!idAsset) return;

                confirmDeleteBtn.disabled = true;

                pmaAjax('delete', { id_asset: idAsset }, function (err, res) {
                    confirmDeleteBtn.disabled = false;

                    if (err || !res.success) {
                        alert(err || res.error || 'Failed to delete asset.');
                        return;
                    }

                    $('#pma-modal-delete').modal('hide');
                    refreshTable();
                });
            });
        }

        // ---- Initial row bindings ----
        bindRowActions();
    });

})();
