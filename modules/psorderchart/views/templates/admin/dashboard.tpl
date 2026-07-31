<div class="admin-order-chart" id="psorderchart-dashboard" data-ajax-url="{$orderchart_ajax_url|escape:'html'}">
  <div class="admin-chart-header">
    <h1 class="admin-chart-title">{l s='PS Order Chart' mod='psorderchart'}</h1>
  </div>

  <div class="orderchart-tabs">
    <ul class="nav nav-tabs" id="oc-tabs">
      <li class="active"><a href="#oc-tab-orders" data-toggle="tab" data-oc-tab="orders">{l s='Stats. commandes' mod='psorderchart'}</a></li>
      <li><a href="#oc-tab-products" data-toggle="tab" data-oc-tab="products">{l s='Stats. Produits' mod='psorderchart'}</a></li>
      <li><a href="#oc-tab-kpi" data-toggle="tab" data-oc-tab="kpi">{l s='Tableau de bord' mod='psorderchart'}</a></li>
      <li><a href="#oc-tab-evolution" data-toggle="tab" data-oc-tab="evolution">{l s='Évolution des sts.' mod='psorderchart'}</a></li>
      <li><a href="#oc-tab-radar" data-toggle="tab" data-oc-tab="radar">{l s='Radar Stratégique' mod='psorderchart'}</a></li>
    </ul>
  </div>

  <div class="admin-chart-filters" id="oc-global-filter">
    <div class="filter-row">
      <div class="filter-group">
        <label for="oc-date-from">{l s='Du' mod='psorderchart'}</label>
        <input type="date" id="oc-date-from" value="{$date_from|escape:'html'}" />
      </div>
      <div class="filter-group">
        <label for="oc-date-to">{l s='Au' mod='psorderchart'}</label>
        <input type="date" id="oc-date-to" value="{$date_to|escape:'html'}" />
      </div>
      <div class="filter-group" id="oc-status-group">
        <label for="oc-status">{l s='Groupe de statut' mod='psorderchart'}</label>
        <select id="oc-status">
          <option value="">{l s='Tous les statuts' mod='psorderchart'}</option>
          {if isset($status_options) && $status_options|@count > 0}
            {foreach from=$status_options item=s}
              <option value="{$s.id_order_state|escape:'html'}" {if $selected_state == $s.id_order_state}selected{/if}>{$s.name|escape:'html'}</option>
            {/foreach}
          {else}
            {foreach from=$order_states item=s}
              <option value="{$s.id_order_state|intval}" {if $selected_state == $s.id_order_state}selected{/if}>{$s.name|escape:'html'}</option>
            {/foreach}
          {/if}
        </select>
      </div>
      <div class="filter-group oc-hidden" id="oc-product-status-group">
        <label for="oc-product-status">{l s='Statut du produit' mod='psorderchart'}</label>
        <select id="oc-product-status">
          <option value="">{l s='Tous' mod='psorderchart'}</option>
          {if isset($product_status_options) && $product_status_options|@count > 0}
            {foreach from=$product_status_options item=ps}
              <option value="{$ps.id_feature_value|intval}" {if $selected_product_status == $ps.id_feature_value}selected{/if}>{$ps.name|escape:'html'}</option>
            {/foreach}
          {/if}
        </select>
      </div>

      <div class="filter-group oc-hidden" id="oc-min-orders-group">
        <label for="oc-min-orders">{l s='Minimum de commandes' mod='psorderchart'}</label>
        <input type="number" id="oc-min-orders" min="0" value="{$min_orders|default:0|intval}" />
      </div>

      <div class="filter-group oc-hidden" id="oc-metric-group">
        <label for="oc-product-metric">{l s='Indicateur' mod='psorderchart'}</label>
        <select id="oc-product-metric">
          <option value="volume" selected>{l s='Volume (cmd/j - 7 derniers jours)' mod='psorderchart'}</option>
          <option value="baseline">{l s='Référence (cmd/j - global)' mod='psorderchart'}</option>
        </select>
      </div>
      <div class="filter-actions">
        <button type="button" class="btn btn-refresh" id="oc-apply">{l s='Appliquer' mod='psorderchart'}</button>
      </div>
    </div>
  </div>

  <div class="tab-content">
    <div class="tab-pane fade in active" id="oc-tab-orders">
      <div class="admin-chart-stats">
        <div class="admin-stat-card primary">
          <div class="stat-header">
            <p class="stat-title">{l s='Commandes' mod='psorderchart'}</p>
            <span class="stat-icon">#</span>
          </div>
          <div class="stat-value" id="oc-total-orders">{$dashboard.totals.total_orders|default:0}</div>
          <div class="stat-description">{l s='Total des commandes PS sur la période' mod='psorderchart'}</div>
        </div>

        <div class="admin-stat-card success">
          <div class="stat-header">
            <p class="stat-title">{l s='Revenue' mod='psorderchart'}</p>
            <span class="stat-icon">$</span>
          </div>
          <div class="stat-value" id="oc-total-paid">{$dashboard.totals.total_paid|default:0}</div>
          <div class="stat-description">{l s='Somme des montants payés' mod='psorderchart'}</div>
          <div class="stat-note">{l s='(en cours de développement)' mod='psorderchart'}</div>
        </div>

        <div class="admin-stat-card warning">
          <div class="stat-header">
            <p class="stat-title">{l s='Moy. cmd/j (global)' mod='psorderchart'}</p>
            <span class="stat-icon">≈</span>
          </div>
          <div class="stat-value" id="oc-avg-order">{$dashboard.totals.avg_total|default:0}</div>
          <div class="stat-description">{l s='Commandes / jour depuis le début' mod='psorderchart'}</div>
          <div class="stat-note">{l s='(en cours de développement)' mod='psorderchart'}</div>
        </div>

        <div class="admin-stat-card danger">
          <div class="stat-header">
            <p class="stat-title">{l s='Top statut' mod='psorderchart'}</p>
            <span class="stat-icon">★</span>
          </div>
          <div class="stat-value" id="oc-top-status">{$dashboard.top_status.name|default:'-'|escape:'html'}</div>
          <div class="stat-description"><span id="oc-top-status-count">{$dashboard.top_status.count|default:0}</span> {l s='commandes' mod='psorderchart'}</div>
        </div>
      </div>

      <div class="admin-chart-container">
        <div class="chart-header">
          <h3 class="chart-title">{l s='Commandes PS par statut (pourcentage)' mod='psorderchart'}</h3>
          <div id="oc-donut-legend" class="oc-donut-legend"></div>
        </div>

        <div class="orderchart-donut-layout-centered">
          <div class="orderchart-donut-wrap">
            <div class="orderchart-donut" id="oc-donut">
              <div class="orderchart-donut-center">
                <div class="orderchart-donut-center-pct" id="oc-center-pct">-</div>
                <div class="orderchart-donut-center-status" id="oc-center-status">-</div>
              </div>
            </div>
            <div id="oc-donut-tooltip" class="oc-kpi-tooltip" style="display:none;"></div>
          </div>
        </div>
        {* Hidden legacy legend container (kept so JS doesn't throw, content emptied) *}
        <div id="oc-legend" style="display:none;"></div>

        <div class="orderchart-export">
          <button type="button" class="btn btn-refresh" id="oc-export">{l s='Exporter CSV' mod='psorderchart'}</button>
        </div>
      </div>
    </div>

    <div class="tab-pane fade" id="oc-tab-products">
      <div class="admin-chart-container">
        <div class="chart-header">
          <h3 class="chart-title">{l s='Top 10 produits par quantité' mod='psorderchart'}</h3>
        </div>

        <div class="oc-products-legend" id="oc-products-legend">
          <span class="oc-legend-item"><span class="oc-legend-swatch oc-legend-scaling"></span>{l s='Scaling' mod='psorderchart'}</span>
          <span class="oc-legend-item"><span class="oc-legend-swatch oc-legend-test"></span>{l s='Test / Stable' mod='psorderchart'}</span>
          <span class="oc-legend-item"><span class="oc-legend-swatch oc-legend-under"></span>{l s='Sous-performant' mod='psorderchart'}</span>
        </div>

        <div class="oc-products-help-toggle-row">
          <button type="button" class="btn oc-products-help-toggle-btn" id="oc-products-help-toggle" aria-expanded="false">
            <span class="oc-pht-icon" aria-hidden="true">i</span>
            {l s='Règles de lecture' mod='psorderchart'} <span class="oc-pht-caret">&#9660;</span>
          </button>
        </div>
        <div class="alert alert-info" id="oc-products-help" style="display:none;">
          <span class="oc-ps-alert-icon" aria-hidden="true">i</span>
          <p style="margin-bottom:5px;">
            <strong>{l s='Règles de lecture :' mod='psorderchart'}</strong>
          </p>
          <ul style="margin:0; padding-left:18px;">
            <li>{l s='Les barres représentent le Top 10 par quantité vendue sur la période sélectionnée.' mod='psorderchart'}</li>
            <li>{l s='Statut : si un statut manuel existe, il est prioritaire. Sinon, un statut Auto est proposé :' mod='psorderchart'}
              <ul style="margin:2px 0 0 14px; padding:0; font-size:0.9em; opacity:0.85;">
                <li><strong>{l s='À scaler :' mod='psorderchart'}</strong> {l s='Vol. >=' mod='psorderchart'} {$th_scaling_vol} {l s='cmd/j OU Croissance >=' mod='psorderchart'} {$th_scaling_growth}%</li>
                <li><strong>{l s='En déclin :' mod='psorderchart'}</strong> {l s='Vol. <' mod='psorderchart'} {$th_decline_ratio * 100}% {l s='de la référence' mod='psorderchart'}</li>
                <li><strong>{l s='Sous-performant :' mod='psorderchart'}</strong> {l s='Vol. <' mod='psorderchart'} {$th_under_vol} {l s='cmd/j' mod='psorderchart'}</li>
              </ul>
            </li>
            <li>{l s='Indicateur : choisissez dans les filtres (Volume 7 jours / Référence globale) puis cliquez "Appliquer".' mod='psorderchart'}</li>
            <li>{l s='Croissance : variation vs la période précédente.' mod='psorderchart'}</li>
          </ul>
        </div>

        <ul class="nav nav-tabs oc-product-subtabs" id="oc-product-subtabs">
          <li class="active"><a href="#" data-oc-product-view="all">{l s='Tous' mod='psorderchart'}</a></li>
          <li><a href="#" data-oc-product-view="tests">{l s=' Top Tests' mod='psorderchart'}</a></li>
          <li><a href="#" data-oc-product-view="scaling">{l s=' Top Scaling' mod='psorderchart'}</a></li>
          <li><a href="#" data-oc-product-view="worst">{l s=' Pires performances' mod='psorderchart'}</a></li>
        </ul>

        <div id="oc-product-summary" class="oc-product-summary"></div>

        <div class="orderchart-products">
          <div class="orderchart-products-bars" id="oc-product-bars"></div>

          <div class="table-responsive orderchart-products-table" id="oc-product-table-wrap" style="display:none;">
            <table class="table" id="oc-product-table">
              <thead>
                <tr>
                  <th>{l s='Produit' mod='psorderchart'}</th>
                  <th>{l s='Statut' mod='psorderchart'}</th>
                  <th id="oc-metric-col">{l s='Volume (cmd/j - 7 derniers jours)' mod='psorderchart'}</th>
                  <th class="oc-trend-col">{l s='Croissance (%)' mod='psorderchart'}</th>
                  <th>{l s='Signal' mod='psorderchart'}</th>
                  <th>{l s='Quantité' mod='psorderchart'}</th>
                  <th>{l s='Commandes' mod='psorderchart'}</th>
                  <th>{l s='Revenue' mod='psorderchart'}</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>

          <div class="admin-chart-no-data" id="oc-products-empty" style="display:none;">
            <div class="message">{l s='Aucun produit trouvé pour ce filtre.' mod='psorderchart'}</div>
          </div>
        </div>

        <div id="oc-product-bar-tooltip" class="oc-kpi-tooltip" style="display:none;position:fixed;z-index:9999;"></div>
      </div>
    </div>{* end products pane *}

    {* ─── Tableau de bord KPI Tab ─── *}
    <div class="tab-pane fade" id="oc-tab-kpi">

      {* Period quick-select *}
      <div class="oc-kpi-period-bar">
        <button type="button" class="btn oc-period-btn" data-days="1">Aujourd'hui</button>
        <button type="button" class="btn oc-period-btn" data-days="7">7 jours</button>
        <button type="button" class="btn oc-period-btn" data-days="15">15 jours</button>
        <button type="button" class="btn oc-period-btn" data-days="30">30 jours</button>
        <button type="button" class="btn oc-period-btn" data-days="90">90 jours</button>
        <div class="oc-kpi-period-range">
          <input type="date" id="oc-kpi-date-from" />
          <span>&rarr;</span>
          <input type="date" id="oc-kpi-date-to" />
          <button type="button" class="btn btn-primary btn-sm" id="oc-kpi-apply">Appliquer</button>
        </div>
        <button type="button" class="oc-kpi-help-toggle" id="oc-kpi-help-btn">
          <i class="icon-question-sign"></i>
          <span class="oc-help-lbl">Comment utiliser ?</span>
        </button>
      </div>

      {* Instruction panel *}
      <div class="oc-kpi-help-panel" id="oc-kpi-help-panel" style="display:none;">
        <h4><i class="icon-info-sign"></i> Guide du Tableau de Bord (PS Orders)</h4>
        <div class="oc-help-cols">
          <div>
            <strong>Filtres par p&eacute;riode</strong>
            <ul>
              <li>Cliquez sur un bouton (<em>7 jours</em>, <em>30 jours</em>&hellip;) pour charger rapidement les donn&eacute;es.</li>
              <li>Utilisez les dates manuelles puis <em>Appliquer</em> pour une plage personnalis&eacute;e.</li>
            </ul>
            <strong>Cartes KPI &amp; comparaison</strong>
            <ul>
              <li>Chaque carte affiche la valeur de la p&eacute;riode s&eacute;lectionn&eacute;e.</li>
              <li>Le badge compare automatiquement avec la p&eacute;riode &eacute;quivalente pr&eacute;c&eacute;dente.</li>
            </ul>
          </div>
          <div>
            <strong>Graphique &eacute;volution</strong>
            <ul>
              <li>Chaque barre = les commandes PS d'un jour. Survolez pour voir le d&eacute;tail par groupe.</li>
              <li>La barre <strong style="color:#1a9ab8">plus fonc&eacute;e</strong> est le jour pic.</li>
              <li>Au-del&agrave; de 31 jours, les barres sont regroup&eacute;es par semaine.</li>
            </ul>
            <strong>Statuts PS natifs</strong>
            <ul>
              <li><strong>En cours</strong> : IDs 1,2,3,4,9,10,11,13,14,18,19,20,24</li>
              <li><strong>Livr&eacute;e</strong> : ID 5</li>
              <li><strong>Annul&eacute;e</strong> : IDs 6,8,12,15,16,17</li>
              <li><strong>Livraison annul&eacute;e</strong> : IDs 7,21,22,23</li>
            </ul>
          </div>
        </div>
      </div>

      {* KPI cards *}
      <div class="oc-kpi-cards" id="oc-kpi-cards">
        <div class="oc-kpi-card" id="oc-kpi-orders-per-day">
          <div class="oc-kpi-icon"><i class="icon-list-alt"></i></div>
          <div class="oc-kpi-value"><span class="oc-kv">-</span></div>
          <div class="oc-kpi-label">Commandes/j</div>
          <div class="oc-kpi-delta" id="oc-delta-orders-per-day"></div>
        </div>
        <div class="oc-kpi-card" id="oc-kpi-taux-confirmation">
          <div class="oc-kpi-icon"><i class="icon-check-circle"></i></div>
          <div class="oc-kpi-value"><span class="oc-kv">-</span>%</div>
          <div class="oc-kpi-label">Taux de confirmation</div>
          <div class="oc-kpi-delta" id="oc-delta-taux-confirmation"></div>
        </div>
        <div class="oc-kpi-card" id="oc-kpi-taux-livraison">
          <div class="oc-kpi-icon"><i class="icon-truck"></i></div>
          <div class="oc-kpi-value"><span class="oc-kv">-</span>%</div>
          <div class="oc-kpi-label">Taux de livraison</div>
          <div class="oc-kpi-delta" id="oc-delta-taux-livraison"></div>
        </div>
        <div class="oc-kpi-card" id="oc-kpi-taux-annulation">
          <div class="oc-kpi-icon"><i class="icon-remove-circle"></i></div>
          <div class="oc-kpi-value"><span class="oc-kv">-</span>%</div>
          <div class="oc-kpi-label">Taux d'annulation</div>
          <div class="oc-kpi-delta" id="oc-delta-taux-annulation"></div>
        </div>
        <div class="oc-kpi-card" id="oc-kpi-delay">
          <div class="oc-kpi-icon"><i class="icon-time"></i></div>
          <div class="oc-kpi-value"><span class="oc-kv">-</span></div>
          <div class="oc-kpi-label">D&eacute;lai confirmation moy.</div>
          <div class="oc-kpi-delta" id="oc-delta-delay"></div>
        </div>
      </div>

      {* Funnel *}
      <div class="oc-kpi-funnel" id="oc-kpi-funnel"></div>

      {* Peak cards *}
      <div class="oc-kpi-peak-row" id="oc-kpi-peaks"></div>

      <div class="oc-kpi-chart-section">
        <div class="oc-kpi-chart-header">
          <h3>{l s='Évolution des commandes PS par jour' mod='psorderchart'}</h3>
        </div>
        <div class="oc-kpi-chart-wrap">
          <div id="oc-kpi-bars-chart" class="oc-kpi-bars-chart"></div>
        </div>
      </div>

      <div class="orderchart-export" style="margin-top:16px;">
        <button type="button" class="btn btn-refresh" id="oc-kpi-export">{l s='Exporter CSV' mod='psorderchart'}</button>
      </div>

    </div>{* end kpi pane *}

    {* ─── Évolution des statuts Tab ─── *}
    <div class="tab-pane fade" id="oc-tab-evolution">

      <div class="oc-evo-header">
        <div>
          <h3 id="oc-evo-title">{l s='Évolution des statuts PS par semaine' mod='psorderchart'}</h3>
          <p class="oc-evo-subtitle">{l s='Visualisez la progression de chaque statut semaine par semaine sur le mois sélectionné.' mod='psorderchart'}</p>
        </div>
        <div class="oc-evo-header-right">
          {* Back button — only visible in drilled state *}
          <button type="button" class="oc-evo-back-btn" id="oc-evo-back" style="display:none;">&#8249; Retour</button>
          {* View mode toggle *}
          <div class="oc-evo-view-toggle" id="oc-evo-view-toggle">
            <button type="button" class="oc-evo-toggle-btn active" data-view="month" id="oc-evo-btn-month">Ce mois</button>
            <button type="button" class="oc-evo-toggle-btn" data-view="alltime" id="oc-evo-btn-alltime">Tout voir</button>
          </div>
          {* Month picker — hidden when Tout voir is active *}
          <div class="oc-evo-controls" id="oc-evo-month-controls">
            <label for="oc-evo-month">{l s='Mois' mod='psorderchart'}</label>
            <input type="month" id="oc-evo-month" />
            <button type="button" class="btn btn-primary btn-sm" id="oc-evo-apply">{l s='Appliquer' mod='psorderchart'}</button>
          </div>
        </div>
      </div>


      {* Color legend *}
      <div class="oc-evo-legend" id="oc-evo-legend">
        <span class="oc-evo-legend-item">
          <span class="oc-evo-swatch" style="background:#F5C518"></span>
          {l s='En cours' mod='psorderchart'}
        </span>
        <span class="oc-evo-legend-item">
          <span class="oc-evo-swatch" style="background:#59A14F"></span>
          {l s='Livrée' mod='psorderchart'}
        </span>
        <span class="oc-evo-legend-item">
          <span class="oc-evo-swatch" style="background:#E15759"></span>
          {l s='Commande annulée' mod='psorderchart'}
        </span>
        <span class="oc-evo-legend-item">
          <span class="oc-evo-swatch" style="background:#9E9E9E"></span>
          {l s='Livraison annulée' mod='psorderchart'}
        </span>
      </div>

      {* Summary cards row: peak + total *}
      <div class="oc-evo-summary-row">
        <div class="oc-evo-peak-overall" id="oc-evo-peak-overall"></div>
        <div class="oc-evo-total-card" id="oc-evo-total-card"></div>
      </div>

      {* Per-week peak badges + multi-line SVG chart *}
      <div class="oc-evo-chart-section">
        <div class="oc-evo-week-peaks" id="oc-evo-week-peaks"></div>
        <div class="oc-evo-chart-wrap">
          <div id="oc-evo-chart"></div>
        </div>
        <div class="oc-evo-xaxis" id="oc-evo-xaxis"></div>
      </div>

      {* No-data state *}
      <div class="oc-no-data" id="oc-evo-no-data" style="display:none;">
        {l s='Aucune donnée pour ce mois.' mod='psorderchart'}
      </div>

    </div>{* end evolution pane *}

    {* ─── Radar Stratégique Tab ─── *}
    <div class="tab-pane fade" id="oc-tab-radar">

      {* ── Help panel ── *}
      <div class="oc-radar-help-row">
        <button type="button" class="btn oc-radar-help-btn" id="oc-radar-help-toggle" aria-expanded="false">
          <span class="oc-pht-icon" aria-hidden="true">i</span>
          {l s='Comment utiliser ce tableau ?' mod='psorderchart'} <span class="oc-pht-caret">&#9660;</span>
        </button>
      </div>
      <div class="oc-radar-help-panel" id="oc-radar-help-panel" style="display:none;">
        <div class="oc-radar-help-cols">
          <div class="oc-radar-help-col">
            <h5>{l s='Panel 1 — Matrice de Performance' mod='psorderchart'}</h5>
            <ul>
              <li><strong>{l s='Axe X' mod='psorderchart'}</strong> {l s=': Volume cmd/j (7 derniers jours). Plus un produit est à droite, plus il génère de commandes quotidiennes.' mod='psorderchart'}</li>
              <li><strong>{l s='Axe Y' mod='psorderchart'}</strong> {l s=': Croissance % vs période précédente. Au-dessus de 0 = en hausse, en dessous = en baisse.' mod='psorderchart'}</li>
              <li><strong>{l s='Taille de la bulle' mod='psorderchart'}</strong> {l s=': Proportionnelle au revenue généré sur la période.' mod='psorderchart'}</li>
              <li><strong>{l s='Couleur' mod='psorderchart'}</strong> {l s=': Vert = Scaling, Gris = Test/Stable, Rouge = Sous-performant.' mod='psorderchart'}</li>
              <li><strong>{l s='Lignes en pointillés' mod='psorderchart'}</strong> {l s=': Seuils configurables — divisent le graphe en 4 quadrants.' mod='psorderchart'}</li>
              <li><strong>{l s='Survol' mod='psorderchart'}</strong> {l s=': Passez la souris sur une bulle pour voir tous les détails du produit.' mod='psorderchart'}</li>
            </ul>
            <p style="margin:6px 0 0; font-size:12px; color:#555;">
              <strong>{l s='Les 4 quadrants :' mod='psorderchart'}</strong>
              {l s='Haut-droite = À scaler | Haut-gauche = Potentiel | Bas-droite = En déclin | Bas-gauche = À revoir' mod='psorderchart'}
            </p>
          </div>
          <div class="oc-radar-help-col">
            <h5>{l s='Panel 2 — Trajectoires Produits' mod='psorderchart'}</h5>
            <ul>
              <li>{l s='Sélectionnez jusqu\'à 5 produits dans la liste pour comparer leur évolution semaine par semaine.' mod='psorderchart'}</li>
              <li>{l s='Choisissez la période (4 à 16 semaines) et la métrique à afficher.' mod='psorderchart'}</li>
              <li>{l s='Cliquez "Appliquer" pour charger le graphe de trajectoires.' mod='psorderchart'}</li>
              <li>{l s='Les lignes en pointillés horizontales représentent vos seuils de scaling et sous-performance.' mod='psorderchart'}</li>
              <li>{l s='Survolez un point pour voir la valeur exacte de cette semaine.' mod='psorderchart'}</li>
            </ul>
            <h5 style="margin-top:10px;">{l s='Panel 3 — Digest & Alertes' mod='psorderchart'}</h5>
            <ul>
              <li>{l s='Calculé automatiquement depuis vos données produits actuelles.' mod='psorderchart'}</li>
              <li>{l s='Chaque carte représente une catégorie d\'alerte — cliquez pour voir les produits concernés.' mod='psorderchart'}</li>
              <li>{l s='Utilisez "Configurer les alertes" pour activer/désactiver des catégories et ajuster les seuils.' mod='psorderchart'}</li>
              <li>{l s='La configuration est sauvegardée localement dans votre navigateur.' mod='psorderchart'}</li>
            </ul>
          </div>
        </div>
      </div>

      {* ── Panel 1: Matrice de performance ── *}
      <div class="oc-radar-section" id="oc-radar-matrix-section">
        <div class="oc-radar-section-header">
          <h3 class="oc-radar-section-title">{l s='Matrice de Performance' mod='psorderchart'}</h3>
          <div class="oc-radar-matrix-controls">
            <label>{l s='Seuil vol. (X) :' mod='psorderchart'}</label>
            <input type="number" id="oc-matrix-th-vol" class="oc-radar-input-sm" min="0" step="0.1" value="{$th_scaling_vol}" />
            <label>{l s='Seuil croissance (Y) :' mod='psorderchart'}</label>
            <input type="number" id="oc-matrix-th-growth" class="oc-radar-input-sm" min="0" step="1" value="{$th_scaling_growth}" />
            <label>{l s='Rev. min. :' mod='psorderchart'}</label>
            <input type="number" id="oc-matrix-min-rev" class="oc-radar-input-sm" min="0" step="10" value="0" />
            <button type="button" class="btn oc-radar-btn" id="oc-matrix-apply">{l s='Actualiser' mod='psorderchart'}</button>
          </div>
        </div>
        <div class="oc-radar-matrix-wrap">
          <div id="oc-matrix-chart" class="oc-matrix-chart"></div>
          <div id="oc-matrix-legend" class="oc-matrix-legend">
            <span class="oc-ml-item"><span class="oc-ml-dot oc-ml-scaling"></span>{l s='Scaling' mod='psorderchart'}</span>
            <span class="oc-ml-item"><span class="oc-ml-dot oc-ml-test"></span>{l s='Test / Stable' mod='psorderchart'}</span>
            <span class="oc-ml-item"><span class="oc-ml-dot oc-ml-under"></span>{l s='Sous-performant' mod='psorderchart'}</span>
            <span class="oc-ml-item"><span class="oc-ml-dot" style="background:#6c757d;border:2px dashed #999;background:transparent;"></span>{l s='Seuil configuré' mod='psorderchart'}</span>
          </div>
        </div>
        <div id="oc-matrix-tooltip" class="oc-kpi-tooltip" style="display:none;position:fixed;z-index:9999;"></div>
        <div class="oc-radar-no-data" id="oc-matrix-no-data" style="display:none;">{l s='Aucune donnée produit disponible.' mod='psorderchart'}</div>
      </div>

      {* ── Panel 2: Trajectoires produits ── *}
      <div class="oc-radar-section" id="oc-radar-traj-section">
        <div class="oc-radar-section-header">
          <h3 class="oc-radar-section-title">{l s='Trajectoires Produits' mod='psorderchart'}</h3>
        </div>
        <div class="oc-traj-controls">
          <div class="oc-traj-left">
            <label class="oc-radar-label">{l s='Produits (max 5) :' mod='psorderchart'}</label>
            <div class="oc-traj-product-list" id="oc-traj-product-list">
              <em style="color:#999;font-size:12px;">{l s='Chargement…' mod='psorderchart'}</em>
            </div>
          </div>
          <div class="oc-traj-right">
            <div class="oc-traj-options">
              <div class="oc-traj-opt-row">
                <label class="oc-radar-label">{l s='Période :' mod='psorderchart'}</label>
                <div class="oc-week-btns">
                  <button type="button" class="btn oc-week-btn" data-weeks="4">4 {l s='sem.' mod='psorderchart'}</button>
                  <button type="button" class="btn oc-week-btn active" data-weeks="8">8 {l s='sem.' mod='psorderchart'}</button>
                  <button type="button" class="btn oc-week-btn" data-weeks="12">12 {l s='sem.' mod='psorderchart'}</button>
                  <button type="button" class="btn oc-week-btn" data-weeks="16">16 {l s='sem.' mod='psorderchart'}</button>
                </div>
              </div>
              <div class="oc-traj-opt-row">
                <label class="oc-radar-label">{l s='Métrique :' mod='psorderchart'}</label>
                <div class="oc-metric-btns">
                  <button type="button" class="btn oc-metric-btn active" data-metric="orders">{l s='Commandes' mod='psorderchart'}</button>
                  <button type="button" class="btn oc-metric-btn" data-metric="volume">{l s='Vol. cmd/j' mod='psorderchart'}</button>
                  <button type="button" class="btn oc-metric-btn" data-metric="revenue">{l s='Revenue' mod='psorderchart'}</button>
                </div>
              </div>
              <button type="button" class="btn oc-radar-btn" id="oc-traj-apply">{l s='Appliquer' mod='psorderchart'}</button>
            </div>
          </div>
        </div>
        <div id="oc-traj-chart-wrap" class="oc-traj-chart-wrap" style="display:none;">
          <div id="oc-traj-chart"></div>
          <div id="oc-traj-xaxis" class="oc-traj-xaxis"></div>
          <div id="oc-traj-legend" class="oc-traj-legend"></div>
          <div id="oc-traj-tooltip" class="oc-kpi-tooltip" style="display:none;position:fixed;z-index:9999;"></div>
        </div>
        <div class="oc-radar-no-data" id="oc-traj-no-data" style="display:none;">{l s='Sélectionnez au moins un produit puis cliquez "Appliquer".' mod='psorderchart'}</div>
        <div class="oc-radar-loading" id="oc-traj-loading" style="display:none;">
          <span class="oc-radar-spinner"></span> {l s='Chargement des trajectoires…' mod='psorderchart'}
        </div>
      </div>

      {* ── Panel 3: Digest & Alertes ── *}
      <div class="oc-radar-section" id="oc-radar-digest-section">
        <div class="oc-radar-section-header">
          <h3 class="oc-radar-section-title">{l s='Digest &amp; Alertes' mod='psorderchart'}</h3>
          <button type="button" class="btn oc-radar-btn-sm" id="oc-digest-config-toggle">
            &#9881; {l s='Configurer les alertes' mod='psorderchart'}
          </button>
        </div>

        {* Config panel *}
        <div class="oc-digest-config" id="oc-digest-config" style="display:none;">
          <div class="oc-digest-config-grid">
            <label class="oc-dc-label"><input type="checkbox" class="oc-dc-toggle" data-alert="scaling" checked> {l s='Produits à scaler' mod='psorderchart'}</label>
            <label class="oc-dc-label"><input type="checkbox" class="oc-dc-toggle" data-alert="decline" checked> {l s='En déclin' mod='psorderchart'}</label>
            <label class="oc-dc-label"><input type="checkbox" class="oc-dc-toggle" data-alert="inconsistency" checked> {l s='Incohérences statut' mod='psorderchart'}</label>
            <label class="oc-dc-label"><input type="checkbox" class="oc-dc-toggle" data-alert="hidden_rev" checked> {l s='Sous-perf à fort CA' mod='psorderchart'}</label>
            <label class="oc-dc-label"><input type="checkbox" class="oc-dc-toggle" data-alert="top_rev" checked> {l s='Top revenue' mod='psorderchart'}</label>
            <label class="oc-dc-label"><input type="checkbox" class="oc-dc-toggle" data-alert="worst_growth" checked> {l s='Pire déclin' mod='psorderchart'}</label>
          </div>
          <div class="oc-dc-threshold-row">
            <label>{l s='Seuil CA "sous-perf à fort CA" :' mod='psorderchart'}</label>
            <input type="number" id="oc-dc-rev-threshold" class="oc-radar-input-sm" value="100" min="0" step="10" />
            <span style="font-size:12px;color:#888;">{l s='(valeur configurée en monnaie locale)' mod='psorderchart'}</span>
          </div>
          <button type="button" class="btn oc-radar-btn" id="oc-digest-config-save">{l s='Sauvegarder la configuration' mod='psorderchart'}</button>
        </div>

        <div id="oc-digest-cards" class="oc-digest-cards"></div>
        <div class="oc-radar-no-data" id="oc-digest-no-data" style="display:none;">{l s='Aucune alerte pour le moment.' mod='psorderchart'}</div>
      </div>

    </div>{* end radar pane *}

  </div>{* end tab-content *}
</div>{* end admin-order-chart *}

<script>
  var psorderchartInitialData        = {$orderchart_data_json|default:'{}' nofilter};
  var psorderchartInitialProductData = {$orderchart_product_data_json|default:'{}' nofilter};
  var psorderchartInitialKpiData     = {$orderchart_kpi_data_json|default:'{}' nofilter};

  // Hide global filter bar on Tableau de bord (kpi) tab; show on all others
  $(document).ready(function() {
    function syncFilterBar(tab) {
      if (tab === 'kpi' || tab === 'radar') {
        $('#oc-global-filter').hide();
      } else {
        $('#oc-global-filter').show();
      }
    }
    // Apply on initial load
    syncFilterBar($('#oc-tabs li.active a').data('oc-tab') || 'orders');
    // Apply on every tab switch
    $('#oc-tabs a[data-toggle="tab"]').on('shown.bs.tab', function() {
      syncFilterBar($(this).data('oc-tab') || '');
    });
  });
</script>
