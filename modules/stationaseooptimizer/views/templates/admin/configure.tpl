]<div class="panel"
     id="stationaseo-panel"
     data-ajax-url="{$seo_ajax_url|escape:'html':'UTF-8'}"
     data-token="{$seo_token|escape:'html':'UTF-8'}">

    <div class="panel-heading">
        <i class="icon-magic"></i>
        Station A – SEO Image Optimizer
    </div>

    <ul class="nav nav-tabs">

        <li class="active">
            <a href="#seo-tab-optimize" data-toggle="tab">
                Optimisation
            </a>
        </li>

        <li>
            <a href="#seo-tab-settings" data-toggle="tab">
                Configuration
            </a>
        </li>

        <li>
            <a href="#seo-tab-history" data-toggle="tab">
                Historique
            </a>
        </li>

    </ul>

    <div class="tab-content" style="padding:20px;">

        <!-- ========================================================= -->
        <!-- OPTIMISATION -->
        <!-- ========================================================= -->

        <div class="tab-pane active" id="seo-tab-optimize">

            <div id="stationaseo-alert-zone"></div>

            <div class="alert alert-info">
                <i class="icon-info-circle"></i>
                Ce module ne modifie jamais l'image produit stockée dans PrestaShop.
                Le bouton "Optimiser" génère une version optimisée (image + nom de
                fichier SEO) que vous pouvez récupérer avec "Télécharger" ; c'est
                ensuite à vous de remplacer manuellement l'image du produit si vous
                le souhaitez.
            </div>

            <form class="form-inline" onsubmit="return false;" style="margin-bottom:20px;">

                <input
                    type="text"
                    id="seo-search"
                    class="form-control"
                    placeholder="Rechercher un produit..."
                    value="{$seo_search|escape:'html':'UTF-8'}">

                <button
                    type="button"
                    id="seo-search-btn"
                    class="btn btn-default">

                    <i class="icon-search"></i>
                    Rechercher

                </button>

            </form>

            <table class="table table-bordered table-hover">

                <thead>

                    <tr>

                        <th width="80">Image</th>
                        <th>Produit</th>
                        <th width="160">Langue</th>
                        <th width="320">Actions</th>

                    </tr>

                </thead>

                <tbody>

                {foreach from=$seo_products item=p}

                    <tr
                        data-id-image="{$p.id_image|intval}"
                        data-id-product="{$p.id_product|intval}">

                        <td>

                            <img
                                src="{$p.thumb_url|escape:'html':'UTF-8'}"
                                style="max-width:60px;max-height:60px;">

                        </td>

                        <td>

                            {$p.name|escape:'html':'UTF-8'}

                        </td>

                        <td>

                            <select class="form-control seo-lang-select">

                                <option value="fr">Français</option>

                                <option value="ar">Arabe</option>

                            </select>

                        </td>

                        <td>

                            {if $p.id_image}

                                <button
                                    type="button"
                                    class="btn btn-primary btn-sm seo-optimize-btn">

                                    <i class="icon-magic"></i>
                                    Optimiser

                                </button>

                                <button
                                    type="button"
                                    class="btn btn-success btn-sm seo-download-btn"
                                    disabled>

                                    <i class="icon-download"></i>
                                    Télécharger

                                </button>

                            {else}

                                <span class="label label-default">

                                    Aucune image

                                </span>

                            {/if}

                            <br><br>

                            <span class="seo-row-status text-muted"></span>

                        </td>

                    </tr>

                {foreachelse}

                    <tr>

                        <td colspan="4">

                            Aucun produit trouvé.

                        </td>

                    </tr>

                {/foreach}

                </tbody>

            </table>

            <div id="stationaseo-result-detail" style="margin-top:25px;"></div>

        </div>

        <!-- ========================================================= -->
        <!-- CONFIGURATION -->
        <!-- ========================================================= -->

        <div class="tab-pane" id="seo-tab-settings">

            <div id="stationaseo-settings-alert-zone"></div>

            <div class="form-group">

                <label>URL API Django</label>

                <input
                    id="seo-api-url"
                    class="form-control"
                    type="text"
                    value="{$seo_settings.api_url|escape:'html':'UTF-8'}">

            </div>

            <div class="form-group">

                <label>Clé API</label>

                <input
                    id="seo-api-key"
                    class="form-control"
                    type="text"
                    value="{$seo_settings.api_key|escape:'html':'UTF-8'}">

            </div>

            <div class="form-group">

                <label>Langue par défaut</label>

                <select
                    id="seo-default-lang"
                    class="form-control">

                    <option value="fr"
                        {if $seo_settings.lang=='fr'}selected{/if}>

                        Français

                    </option>

                    <option value="ar"
                        {if $seo_settings.lang=='ar'}selected{/if}>

                        Arabe

                    </option>

                </select>

            </div>

            <button
                id="seo-test-connection"
                type="button"
                class="btn btn-default">

                <i class="icon-plug"></i>
                Tester la connexion

            </button>

            <button
                id="seo-save-settings"
                type="button"
                class="btn btn-primary">

                <i class="icon-save"></i>
                Enregistrer

            </button>

        </div>

        <!-- ========================================================= -->
        <!-- HISTORIQUE -->
        <!-- ========================================================= -->

        <div class="tab-pane" id="seo-tab-history">

            <table class="table table-bordered">

                <thead>

                    <tr>

                        <th>Date</th>
                        <th>Fichier optimisé</th>
                        <th>Langue</th>
                        <th>Compression</th>
                        <th>SSIM</th>

                    </tr>

                </thead>

                <tbody>

                {foreach from=$seo_history item=h}

                    <tr>

                        <td>{$h.date_add}</td>

                        <td>{$h.product_name}</td>

                        <td>{$h.lang}</td>

                        <td>{$h.compression_ratio}%</td>

                        <td>{$h.ssim}</td>

                    </tr>

                {foreachelse}

                    <tr>

                        <td colspan="5">

                            Aucun historique.

                        </td>

                    </tr>

                {/foreach}

                </tbody>

            </table>

            {if $seo_history_pagination.total_pages > 1}

                <div class="text-center" style="margin-top:15px;">

                    <ul class="pagination" style="margin:0;">

                        <li{if !$seo_history_pagination.has_prev} class="disabled"{/if}>
                            <a href="{if $seo_history_pagination.has_prev}{$seo_ajax_url}&seo_history_page={$seo_history_pagination.prev_page}#seo-tab-history{else}javascript:void(0);{/if}">
                                &laquo;
                            </a>
                        </li>

                        <li class="disabled">
                            <span>{$seo_history_pagination.page} / {$seo_history_pagination.total_pages}</span>
                        </li>

                        <li{if !$seo_history_pagination.has_next} class="disabled"{/if}>
                            <a href="{if $seo_history_pagination.has_next}{$seo_ajax_url}&seo_history_page={$seo_history_pagination.next_page}#seo-tab-history{else}javascript:void(0);{/if}">
                                &raquo;
                            </a>
                        </li>

                    </ul>

                </div>

            {/if}

        </div>

    </div>

</div>