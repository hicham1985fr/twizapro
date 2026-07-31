/**
 * seller-landing.js
 *
 * Injects a "Landing Page" tab into the ETS Marketplace seller product form.
 * Self-contained — no ETS Marketplace files are modified.
 *
 * How it works:
 * 1. Detects the ETS product form tab bar (.ets_mp_product_tabs)
 * 2. Adds a "Landing Page" tab at the end
 * 3. Loads the form via AJAX from ps_productlanding's front controller
 * 4. Handles save independently via AJAX (before or after the main form save)
 * 5. Handles image upload/delete via AJAX
 */
(function () {
    'use strict';

    function init() {
        // Only run on ETS Marketplace product edit pages
        var tabBar = document.querySelector('ul.ets_mp_product_tab');
        var tabContent = document.querySelector('div.ets_mp_product_tab_content');
        if (!tabBar || !tabContent) {
            // Retry a few times — ETS might build DOM dynamically
            if (!init._retries) init._retries = 0;
            if (init._retries < 10) {
                init._retries++;
                setTimeout(init, 300);
            }
            return;
        }
        setupTab(tabBar, tabContent);
    }

    function setupTab(tabBar, tabContent) {

    // Get product ID from the form
    var idProductInput = document.querySelector('input[name="id_product"]');
    var idProduct = idProductInput ? parseInt(idProductInput.value, 10) : 0;

    // Config injected via Smarty
    var cfg = window.psProductLandingCfg || {};
    if (!cfg.apiUrl) return;

    var TAB_NAME = cfg.tabLabel || 'Landing Page';
    var API_URL = cfg.apiUrl;
    var loaded = false;
    var modified = false;

    // ─── 1. Add the tab button ───
    var tabLi = document.createElement('li');
    tabLi.className = 'ets_mp_tab';
    tabLi.setAttribute('data-tab', 'LandingPage');
    tabLi.textContent = TAB_NAME;
    tabBar.appendChild(tabLi);

    // ─── 2. Add the tab content container ───
    var tabPane = document.createElement('div');
    tabPane.className = 'ets_mp_tab_content LandingPage';
    tabPane.innerHTML = '<div class="landing-loading" style="text-align:center;padding:40px;"><i class="fa fa-spinner fa-spin fa-2x"></i></div>';
    tabContent.appendChild(tabPane);

    // ─── 3. Tab click handler (integrate with ETS tab system) ───
    tabLi.addEventListener('click', function () {
        // Deactivate all ETS tabs
        tabBar.querySelectorAll('li.ets_mp_tab').forEach(function (t) { t.classList.remove('active'); });
        tabContent.querySelectorAll('div.ets_mp_tab_content').forEach(function (c) { c.classList.remove('active'); });

        // Activate ours
        tabLi.classList.add('active');
        tabPane.classList.add('active');

        // Load form on first click
        if (!loaded) {
            loadForm();
        }
    });

    // ─── 4. Load form via AJAX ───
    function loadForm() {
        var url = API_URL + (API_URL.indexOf('?') > -1 ? '&' : '?') + 'action=getForm&id_product=' + idProduct;

        fetch(url)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && data.html) {
                    tabPane.innerHTML = data.html;
                    loaded = true;
                    initFormEvents();
                } else {
                    tabPane.innerHTML = '<div class="alert alert-warning">' + (data.message || 'Failed to load') + '</div>';
                }
            })
            .catch(function () {
                tabPane.innerHTML = '<div class="alert alert-danger">Network error</div>';
            });
    }

    // ─── 5. Initialize form events after HTML is injected ───
    function initFormEvents() {
        var panel = document.getElementById('landing-seller-panel');
        if (!panel) return;

        var languages = cfg.languages || [];
        var defaultLang = cfg.defaultLang || 1;
        var uploadUrl = cfg.uploadUrl || '';

        var i18n = cfg.i18n || {
            feature: 'Feature', review: 'Review', remove: 'Remove',
            image: 'Image', deleteImage: 'Delete Image', title: 'Title',
            shortDescription: 'Short Description', avatarImage: 'Avatar Image',
            customerName: 'Customer Name', city: 'City',
            starRating: 'Star Rating (1-5)', reviewText: 'Review Text'
        };

        // Track modifications
        panel.addEventListener('change', function () { modified = true; });
        panel.addEventListener('input', function () { modified = true; });

        // Add Feature
        var addFeatureBtn = document.getElementById('landing-add-feature');
        if (addFeatureBtn) {
            addFeatureBtn.addEventListener('click', function () {
                var container = document.getElementById('landing-features-container');
                var count = container.querySelectorAll('.landing-repeater-item').length;
                if (count >= 4) return;
                container.insertAdjacentHTML('beforeend', buildFeatureItem(count));
                document.getElementById('landing_feature_count').value = count + 1;
                if (count + 1 >= 4) this.setAttribute('disabled', 'disabled');
                modified = true;
            });
        }

        // Add Review
        var addReviewBtn = document.getElementById('landing-add-review');
        if (addReviewBtn) {
            addReviewBtn.addEventListener('click', function () {
                var container = document.getElementById('landing-reviews-container');
                var count = container.querySelectorAll('.landing-repeater-item').length;
                container.insertAdjacentHTML('beforeend', buildReviewItem(count));
                document.getElementById('landing_review_count').value = count + 1;
                modified = true;
            });
        }

        // Remove item
        panel.addEventListener('click', function (e) {
            if (!e.target.classList.contains('landing-remove-item')) return;
            var item = e.target.closest('.landing-repeater-item');
            if (!item) return;
            var type = item.getAttribute('data-type');
            var container = item.parentNode;
            container.removeChild(item);
            var newCount = reindexItems(container, type);
            if (type === 'feature') {
                var btn = document.getElementById('landing-add-feature');
                if (btn && newCount < 4) btn.removeAttribute('disabled');
            }
            modified = true;
        });

        // Language switcher
        panel.addEventListener('click', function (e) {
            if (!e.target.classList.contains('landing-lang-btn')) return;
            var langId = e.target.getAttribute('data-lang');
            var formGroup = e.target.closest('.form-group');
            if (!formGroup) return;
            formGroup.querySelectorAll('.input-group[data-lang]').forEach(function (g) {
                g.style.display = (g.getAttribute('data-lang') === langId) ? '' : 'none';
            });
            formGroup.querySelectorAll('.landing-lang-btn').forEach(function (b) {
                b.classList.toggle('active', b.getAttribute('data-lang') === langId);
            });
        });

        // Image upload
        panel.addEventListener('change', function (e) {
            if (!e.target.classList.contains('landing-image-upload')) return;
            var input = e.target, file = input.files[0];
            if (!file) return;
            var fd = new FormData();
            fd.append('action', 'uploadImage');
            fd.append('id_product', input.getAttribute('data-product'));
            fd.append('image_type', input.getAttribute('data-type'));
            fd.append('image_index', input.getAttribute('data-index'));
            fd.append('image_file', file);

            fetch(API_URL, { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (resp) {
                    if (resp.success && resp.filename) {
                        var item = input.closest('.landing-repeater-item') || input.closest('.form-group');
                        var hidden = item.querySelector('.landing-image-value');
                        if (hidden) hidden.value = resp.filename;
                        var preview = item.querySelector('.landing-image-preview');
                        if (preview) preview.innerHTML = '<img src="' + uploadUrl + resp.filename + '" />';
                    }
                });
        });

        // Image delete
        panel.addEventListener('click', function (e) {
            if (!e.target.classList.contains('landing-image-delete')) return;
            var btn = e.target;
            var fd = new FormData();
            fd.append('action', 'deleteImage');
            fd.append('id_product', btn.getAttribute('data-product'));
            fd.append('image_type', btn.getAttribute('data-type'));
            fd.append('image_index', btn.getAttribute('data-index'));

            fetch(API_URL, { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function () {
                    var item = btn.closest('.landing-repeater-item') || btn.closest('.form-group');
                    var hidden = item.querySelector('.landing-image-value');
                    if (hidden) hidden.value = '';
                    var preview = item.querySelector('.landing-image-preview');
                    if (preview) preview.innerHTML = '';
                    btn.remove();
                });
        });

        // ─── 6. Intercept the main product form submit ───
        var mainForm = document.querySelector('form.ets_mp_form_product, form[action*="products"]');
        if (mainForm) {
            mainForm.addEventListener('submit', function () {
                if (modified && loaded) {
                    saveLandingData();
                }
            });
        }

        // Builder functions
        function buildFeatureItem(index) {
            var html = '<div class="landing-repeater-item" data-type="feature" data-index="' + index + '">';
            html += '<div class="landing-item-header"><strong>' + i18n.feature + ' #' + (index + 1) + '</strong>';
            html += '<button type="button" class="btn btn-sm btn-danger landing-remove-item">' + i18n.remove + '</button></div>';
            html += '<div class="landing-item-body">';
            html += '<div class="form-group"><label>' + i18n.image + '</label>';
            html += '<input type="hidden" name="landing_feature_image_' + index + '" value="" class="landing-image-value" />';
            html += '<div class="landing-image-preview"></div>';
            html += '<input type="file" class="landing-image-upload" data-product="' + idProduct + '" data-type="feature" data-index="' + index + '" accept="image/jpeg,image/png,image/gif,image/webp" /></div>';
            html += '<div class="form-group"><label>' + i18n.title + '</label>';
            for (var i = 0; i < languages.length; i++) {
                var lang = languages[i]; var display = (lang.id_lang == defaultLang) ? '' : 'display:none;';
                html += '<div class="input-group" data-lang="' + lang.id_lang + '" style="' + display + '"><span class="input-group-addon">' + lang.iso_code + '</span>';
                html += '<input type="text" class="form-control" name="landing_feature_title_' + index + '_' + lang.id_lang + '" value="" /></div>';
            }
            if (languages.length > 1) { html += buildLangSwitcher(); }
            html += '</div>';
            html += '<div class="form-group"><label>' + i18n.shortDescription + '</label>';
            for (var k = 0; k < languages.length; k++) {
                var la = languages[k]; var disp = (la.id_lang == defaultLang) ? '' : 'display:none;';
                html += '<div class="input-group" data-lang="' + la.id_lang + '" style="' + disp + '"><span class="input-group-addon">' + la.iso_code + '</span>';
                html += '<textarea class="form-control" rows="2" name="landing_feature_desc_' + index + '_' + la.id_lang + '"></textarea></div>';
            }
            if (languages.length > 1) { html += buildLangSwitcher(); }
            html += '</div></div></div>';
            return html;
        }

        function buildReviewItem(index) {
            var html = '<div class="landing-repeater-item" data-type="review" data-index="' + index + '">';
            html += '<div class="landing-item-header"><strong>' + i18n.review + ' #' + (index + 1) + '</strong>';
            html += '<button type="button" class="btn btn-sm btn-danger landing-remove-item">' + i18n.remove + '</button></div>';
            html += '<div class="landing-item-body">';
            html += '<div class="form-group"><label>' + i18n.avatarImage + '</label>';
            html += '<input type="hidden" name="landing_review_avatar_' + index + '" value="" class="landing-image-value" />';
            html += '<div class="landing-image-preview landing-avatar-preview"></div>';
            html += '<input type="file" class="landing-image-upload" data-product="' + idProduct + '" data-type="review" data-index="' + index + '" accept="image/jpeg,image/png,image/gif,image/webp" /></div>';
            html += '<div class="form-group"><label>' + i18n.customerName + '</label><input type="text" class="form-control" name="landing_review_name_' + index + '" value="" /></div>';
            html += '<div class="form-group"><label>' + i18n.city + '</label><input type="text" class="form-control" name="landing_review_city_' + index + '" value="" /></div>';
            html += '<div class="form-group"><label>' + i18n.starRating + '</label><select class="form-control" name="landing_review_rating_' + index + '" style="width:100px;">';
            for (var s = 1; s <= 5; s++) { html += '<option value="' + s + '"' + (s === 5 ? ' selected' : '') + '>' + s + ' ★</option>'; }
            html += '</select></div>';
            html += '<div class="form-group"><label>' + i18n.reviewText + '</label><textarea class="form-control" rows="3" name="landing_review_text_' + index + '"></textarea></div>';
            html += '</div></div>';
            return html;
        }

        function buildLangSwitcher() {
            var html = '<div class="landing-lang-switcher">';
            for (var j = 0; j < languages.length; j++) {
                var l = languages[j];
                html += '<button type="button" class="btn btn-xs landing-lang-btn' + (l.id_lang == defaultLang ? ' active' : '') + '" data-lang="' + l.id_lang + '">' + l.iso_code + '</button>';
            }
            return html + '</div>';
        }

        function reindexItems(container, type) {
            var items = container.querySelectorAll('.landing-repeater-item');
            items.forEach(function (item, newIndex) {
                var oldIndex = parseInt(item.getAttribute('data-index'), 10);
                item.setAttribute('data-index', newIndex);
                var header = item.querySelector('.landing-item-header strong');
                if (header) header.textContent = ((type === 'feature') ? i18n.feature : i18n.review) + ' #' + (newIndex + 1);
                item.querySelectorAll('input, textarea, select').forEach(function (field) {
                    if (field.name) field.name = field.name.replace(new RegExp('_' + oldIndex + '(_|$)'), '_' + newIndex + '$1');
                });
                item.querySelectorAll('.landing-image-upload, .landing-image-delete').forEach(function (el) { el.setAttribute('data-index', newIndex); });
            });
            var counter = document.getElementById('landing_' + type + '_count');
            if (counter) counter.value = items.length;
            return items.length;
        }
    }

    // ─── 7. Save landing data via AJAX ───
    function saveLandingData() {
        var panel = document.getElementById('landing-seller-panel');
        if (!panel) return;

        var fd = new FormData();
        fd.append('action', 'saveForm');
        fd.append('id_product', idProduct);

        // Collect all form fields from our panel
        panel.querySelectorAll('input, textarea, select').forEach(function (el) {
            if (el.name && el.type !== 'file') {
                if (el.type === 'checkbox') {
                    if (el.checked) fd.append(el.name, el.value);
                } else {
                    fd.append(el.name, el.value);
                }
            }
        });

        // Use sendBeacon for reliability on form submit, fallback to fetch
        var blob = new Blob([new URLSearchParams(fd).toString()], { type: 'application/x-www-form-urlencoded' });
        if (navigator.sendBeacon) {
            navigator.sendBeacon(API_URL, blob);
        } else {
            fetch(API_URL, { method: 'POST', body: fd, keepalive: true });
        }

        modified = false;
    }

    } // end setupTab

    // Start with retry logic
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
