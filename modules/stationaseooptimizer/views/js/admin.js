/**
 * Station A SEO Optimizer
 * admin.js
 */

$(function () {

    'use strict';

    var $panel = $('#stationaseo-panel');
    var ajaxUrl = $panel.data('ajax-url');
    var token = $panel.data('token');

    // ==========================================================
    // REOUVERTURE DE L'ONGLET HISTORIQUE APRES PAGINATION
    // ==========================================================
    // La pagination de l'historique recharge la page entiere (lien
    // classique <a href="...#seo-tab-history">). Sans ceci, le rechargement
    // retomberait toujours sur l'onglet "Optimisation" par defaut.

    if (window.location.hash === '#seo-tab-history') {

        $('.nav-tabs a[href="#seo-tab-history"]').tab('show');

    }

    // ==========================================================
    // APPEL AJAX PRESTASHOP
    // ==========================================================

    function callAjax(action, data, successCallback, errorCallback) {

        $.ajax({

            url: ajaxUrl,

            type: 'POST',

            dataType: 'json',

            data: $.extend({
                ajax: 1,
                action: action,
                token: token
            }, data),

            success: function (response) {

                console.log(response);

                if (response && response.success) {

                    if (typeof successCallback === 'function') {
                        successCallback(response);
                    }

                } else {

                    if (typeof errorCallback === 'function') {

                        errorCallback(
                            (response && response.error)
                            || 'Erreur inconnue.'
                        );

                    }

                }

            },

            error: function (xhr) {

                console.log(xhr.responseText);

                if (typeof errorCallback === 'function') {

                    errorCallback(
                        'Erreur HTTP ' + xhr.status
                    );

                }

            }

        });

    }

    // ==========================================================
    // ALERTES
    // ==========================================================

    function showAlert(container, type, message) {

        var css =
            type === 'success'
                ? 'alert-success'
                : 'alert-danger';

        $(container).html(

            '<div class="alert ' +
            css +
            '">' +
            $('<div>').text(message).html() +
            '</div>'

        );

    }

    function esc(value) {

        return $('<div>')
            .text(
                value === undefined || value === null
                    ? ''
                    : value
            )
            .html();

    }

    // ==========================================================
    // OPTIMISATION IMAGE
    // ==========================================================

    $(document).on('click', '.seo-optimize-btn', function () {

        var $btn = $(this);
        var $row = $btn.closest('tr');

        var idImage = $row.data('id-image');
        var lang = $row.find('.seo-lang-select').val();

        var $status = $row.find('.seo-row-status');
        var $download = $row.find('.seo-download-btn');

        $btn.prop('disabled', true);

        $status
            .removeClass('ok error')
            .text("Optimisation en cours (cela peut prendre jusqu'à une minute)...");

        callAjax(

            'OptimizeImage',

            {
                id_image: idImage,
                lang: lang
            },

            function (response) {

                $btn.prop('disabled', false);

                // Le PHP renvoie desormais une erreur explicite si
                // l'image n'a pas ete recue (voir ajaxProcessOptimizeImage),
                // donc ce cas ne devrait plus arriver. On garde quand meme
                // ce controle ici en filet de securite : on ne doit JAMAIS
                // afficher "Optimisation terminee" sans image exploitable.
                if (
                    !response.api ||
                    !response.api.image_base64
                ) {

                    $status
                        .addClass('error')
                        .text("Optimisation effectuee mais aucune image n'a ete renvoyee par le serveur.");

                    return;

                }

                $status
                    .addClass('ok')
                    .text("Optimisation terminée.");

                $download
                    .prop('disabled', false)
                    .data('image', response.api.image_base64)
                    .data('format', response.api.format || 'webp')
                    .data('filename', response.api.filename || 'image.webp');

                renderResultCard(response);

            },

            function (error) {

                $btn.prop('disabled', false);

                $status
                    .addClass('error')
                    .text(error);

            }

        );

    });
        // ==========================================================
    // TELECHARGEMENT
    // ==========================================================

    $(document).on('click', '.seo-download-btn', function () {

        var $btn = $(this);

        var base64 = $btn.data('image');
        var format = $btn.data('format') || 'webp';
        var filename = $btn.data('filename') || ('image.' + format);

        if (!base64) {

            alert("Optimisez d'abord cette image.");

            return;

        }

        var link = document.createElement('a');

        link.href =
            'data:image/' +
            format.toLowerCase() +
            ';base64,' +
            base64;

        link.download = filename;

        document.body.appendChild(link);

        link.click();

        document.body.removeChild(link);

    });

    // ==========================================================
    // AFFICHAGE DU RESULTAT
    // ==========================================================

    function renderResultCard(response) {

        var api = response.api || {};
        var seo = api.seo || {};

        var tagsHtml = '';

        if (Array.isArray(seo.tags)) {

            seo.tags.forEach(function (tag) {

                tagsHtml +=
                    '<span class="label label-info" style="margin-right:5px;">' +
                    esc(tag) +
                    '</span>';

            });

        }

        var imageHtml = '';

        if (api.image_base64) {

            imageHtml =
                '<div style="margin-bottom:15px;">' +
                '<img src="data:image/' +
                (api.format || 'webp') +
                ';base64,' +
                api.image_base64 +
                '" style="max-width:320px;border:1px solid #ddd;padding:5px;">' +
                '</div>';

        }

        var html =

            '<div class="panel panel-default seo-result-card">' +

                '<div class="panel-heading">' +

                    '<strong>Résultat de l\'optimisation</strong>' +

                '</div>' +

                '<div class="panel-body">' +

                    imageHtml +

                    '<table class="table table-bordered">' +

                        '<tr>' +
                            '<th>Nom du fichier SEO</th>' +
                            '<td>' + esc(api.filename) + '</td>' +
                        '</tr>' +

                        '<tr>' +
                            '<th>Format</th>' +
                            '<td>' + esc(api.format) + '</td>' +
                        '</tr>' +

                        '<tr>' +
                            '<th>Taille</th>' +
                            '<td>' + esc(api.size_kb) + ' Ko</td>' +
                        '</tr>' +

                        '<tr>' +
                            '<th>Compression</th>' +
                            '<td>' + esc(api.compression_ratio) + '%</td>' +
                        '</tr>' +

                        '<tr>' +
                            '<th>SSIM</th>' +
                            '<td>' + esc(api.ssim) + '</td>' +
                        '</tr>' +

                        '<tr>' +
                            '<th>Alt Text</th>' +
                            '<td>' + esc(seo.alt_text) + '</td>' +
                        '</tr>' +

                        '<tr>' +
                            '<th>Titre</th>' +
                            '<td>' + esc(seo.image_title) + '</td>' +
                        '</tr>' +

                        '<tr>' +
                            '<th>Légende</th>' +
                            '<td>' + esc(seo.caption) + '</td>' +
                        '</tr>' +

                        '<tr>' +
                            '<th>Mots-clés</th>' +
                            '<td>' + tagsHtml + '</td>' +
                        '</tr>' +

                    '</table>' +

                '</div>' +

            '</div>';

        $('#stationaseo-result-detail').prepend(html);

    }

    // ==========================================================
    // CHANGEMENT DE LANGUE
    // ==========================================================

    $(document).on('change', '.seo-lang-select', function () {

        var $row = $(this).closest('tr');

        $row.find('.seo-row-status').text('');

        $row.find('.seo-download-btn')
            .prop('disabled', true)
            .removeData('image')
            .removeData('format')
            .removeData('filename');

    });
        // ==========================================================
    // RECHERCHE PRODUITS
    // ==========================================================

    $('#seo-search-btn').on('click', function () {

        reloadProducts(
            1,
            $('#seo-search').val()
        );

    });

    $('#seo-search').on('keypress', function (e) {

        if (e.which === 13) {

            reloadProducts(
                1,
                $(this).val()
            );

        }

    });

    $(document).on('click', '.seo-page-btn', function () {

        reloadProducts(
            $(this).data('page'),
            $('#seo-search').val()
        );

    });

    function reloadProducts(page, search) {

        var url =
            window.location.pathname +
            window.location.search
                .replace(/([?&])seo_page=[^&]*/, '')
                .replace(/([?&])seo_search=[^&]*/, '');

        var separator =
            url.indexOf('?') === -1
                ? '?'
                : '&';

        window.location.href =
            url +
            separator +
            'seo_page=' +
            encodeURIComponent(page) +
            '&seo_search=' +
            encodeURIComponent(search || '');

    }

    // ==========================================================
    // CONFIGURATION
    // ==========================================================

    $('#seo-test-connection').on('click', function () {

        var $btn = $(this);

        $btn.prop('disabled', true);

        callAjax(

            'TestConnection',

            {

                api_url: $('#seo-api-url').val(),
                api_key: $('#seo-api-key').val()

            },

            function () {

                $btn.prop('disabled', false);

                showAlert(
                    '#stationaseo-settings-alert-zone',
                    'success',
                    'Connexion Django réussie.'
                );

            },

            function (error) {

                $btn.prop('disabled', false);

                showAlert(
                    '#stationaseo-settings-alert-zone',
                    'error',
                    error
                );

            }

        );

    });

    $('#seo-save-settings').on('click', function () {

        var $btn = $(this);

        $btn.prop('disabled', true);

        callAjax(

            'SaveSettings',

            {

                api_url: $('#seo-api-url').val(),
                api_key: $('#seo-api-key').val(),
                lang: $('#seo-default-lang').val()

            },

            function () {

                $btn.prop('disabled', false);

                showAlert(
                    '#stationaseo-settings-alert-zone',
                    'success',
                    'Configuration enregistrée.'
                );

            },

            function (error) {

                $btn.prop('disabled', false);

                showAlert(
                    '#stationaseo-settings-alert-zone',
                    'error',
                    error
                );

            }

        );

    });

});