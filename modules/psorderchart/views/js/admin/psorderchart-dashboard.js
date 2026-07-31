$(document).ready(function () {
  var $root = $('#psorderchart-dashboard');
  if (!$root.length) {
    return;
  }

  var ajaxUrl = $root.data('ajax-url');
  var donutEl = document.getElementById('oc-donut');
  var legendEl = document.getElementById('oc-legend');

  var activeTab = 'orders';
  var activeProductView = 'all';
  var activeProductMetric = 'volume';

  function getMetricConfig(metricKey) {
    var key = metricKey || 'volume';
    if (key === 'baseline') {
      return {
        key: 'baseline',
        label: 'Référence (cmd/j - global)',
        getValue: function (p) { return p ? p.baseline_per_day_global : null; }
      };
    }
    return {
      key: 'volume',
      label: 'Volume (cmd/j - 7 derniers jours)',
      getValue: function (p) { return p ? p.volume_7d_per_day : null; }
    };
  }

  function formatMoney(value) {
    if (value == null || value === '') {
      return '-';
    }
    var n = Number(value);
    if (isNaN(n)) {
      return '-';
    }
    return n.toFixed(2);
  }

  function renderLegend(distribution) {
    var $legend = $('#oc-donut-legend');
    if (!$legend.length) {
      return;
    }
    $legend.empty();

    if (!distribution || !distribution.length) {
      return;
    }

    distribution.forEach(function (s) {
      var $item = $('<span class="oc-donut-legend-item"></span>');
      $item.append('<span class="oc-donut-legend-dot" style="background:' + s.color + '"></span>');
      $item.append('<span class="oc-donut-legend-name">' + escapeHtml(s.name) + '</span>');
      $legend.append($item);
    });
  }

  var lastDonutDistribution = [];

  function renderDonut(distribution) {
    if (!donutEl) {
      return;
    }
    lastDonutDistribution = distribution || [];

    if (!distribution || !distribution.length) {
      donutEl.style.background = 'conic-gradient(#e9ecef 0% 100%)';
      return;
    }

    var current = 0;
    var parts = distribution.map(function (s) {
      var start = current;
      current += s.percent;
      return s.color + ' ' + start.toFixed(2) + '% ' + current.toFixed(2) + '%';
    });

    donutEl.style.background = 'conic-gradient(' + parts.join(',') + ')';
  }

  // Support for donut hover tooltips
  $(document).on('mousemove', '#oc-donut', function (e) {
    if (!lastDonutDistribution.length) return;

    var rect = this.getBoundingClientRect();
    var centerX = rect.left + rect.width / 2;
    var centerY = rect.top + rect.height / 2;
    
    // Calculate angle from center (in degrees, 0 is top)
    var dx = e.clientX - centerX;
    var dy = e.clientY - centerY;
    var angle = Math.atan2(dy, dx) * 180 / Math.PI + 90;
    if (angle < 0) angle += 360;

    // Find the segment based on angle
    var currentAngle = 0;
    var found = null;
    for (var i = 0; i < lastDonutDistribution.length; i++) {
        var seg = lastDonutDistribution[i];
        var sweep = seg.percent * 3.6; // 1% = 3.6 degrees
        if (angle >= currentAngle && angle < currentAngle + sweep) {
            found = seg;
            break;
        }
        currentAngle += sweep;
    }

    var $tip = $('#oc-donut-tooltip');
    if (found) {
        $tip.html(
            '<strong>' + escapeHtml(found.name) + '</strong><hr>' +
            '<i class="icon-circle" style="color:' + found.color + '"></i> ' +
            '<strong>' + found.count + '</strong> (' + found.percent.toFixed(1) + '%)'
        );
        
        // Position tooltip near mouse (clamped like the KPI one)
        var tipH = $tip.outerHeight() + 15;
        var tipW = $tip.outerWidth();
        var left = e.clientX - tipW / 2;
        var top = e.clientY - tipH;

        if (left < 10) left = 10;
        if (left + tipW > $(window).width() - 10) left = $(window).width() - tipW - 10;
        if (top < 10) top = e.clientY + 15;

        $tip.css({ left: left + 'px', top: top + 'px', position: 'fixed' }).show();
    } else {
        $tip.hide();
    }
  });

  $(document).on('mouseleave', '#oc-donut', function () {
    $('#oc-donut-tooltip').hide();
  });

  function applyData(payload) {
    if (!payload) {
      return;
    }

    var totals = payload.totals || {};
    var topStatus = payload.top_status || {};

    $('#oc-total-orders').text(totals.total_orders || 0);
    $('#oc-total-paid').text(formatMoney(totals.total_paid));
    $('#oc-avg-order').text(formatMoney(totals.avg_total));

    $('#oc-top-status').text(topStatus && topStatus.name ? topStatus.name : '-');
    $('#oc-top-status-count').text(topStatus && topStatus.count ? topStatus.count : 0);

    var donutTop = payload.distribution && payload.distribution.length ? payload.distribution[0] : null;

    if (donutTop) {
      $('#oc-center-pct').text(Math.round(donutTop.percent) + '%').css('color', donutTop.color);
      $('#oc-center-status').text(donutTop.name);
    } else {
      $('#oc-center-pct').text('-');
      $('#oc-center-status').text('-');
    }

    renderDonut(payload.distribution || []);
    renderLegend(payload.distribution || []);
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function formatNumber(value) {
    var n = Number(value || 0);
    if (isNaN(n)) {
      n = 0;
    }
    return String(Math.round(n));
  }

  function applyProductData(payload) {
    var products = payload && payload.products ? payload.products : [];
    var $bars = $('#oc-product-bars');
    var $tableWrap = $('#oc-product-table-wrap');
    var $tbody = $('#oc-product-table tbody');
    var $empty = $('#oc-products-empty');

    $('.oc-trend-col').show();

    $bars.empty();
    $tbody.empty();

    if (!products || !products.length) {
      $tableWrap.hide();
      $empty.show();
      $('#oc-product-summary').empty();
      return;
    }

    // ── Portfolio summary strip (counts ALL products before view filter) ──
    (function renderSummary(allProducts) {
      var counts = { scaling: 0, test: 0, under: 0 };
      allProducts.forEach(function (p) {
        var cat = String(p.status_category || p.manual_category || 'test');
        if (counts[cat] !== undefined) { counts[cat]++; } else { counts.test++; }
      });
      var total = allProducts.length;
      var html =
        '<span class="oc-psummary-chip oc-psummary-scaling">' +
          '<span class="oc-psummary-dot"></span>' +
          '<strong>' + counts.scaling + '</strong>&nbsp;Scaling' +
        '</span>' +
        '<span class="oc-psummary-chip oc-psummary-test">' +
          '<span class="oc-psummary-dot"></span>' +
          '<strong>' + counts.test + '</strong>&nbsp;Test / Stable' +
        '</span>' +
        '<span class="oc-psummary-chip oc-psummary-under">' +
          '<span class="oc-psummary-dot"></span>' +
          '<strong>' + counts.under + '</strong>&nbsp;Sous-performant' +
        '</span>' +
        '<span class="oc-psummary-total">(' + total + ' produits au total)</span>';
      $('#oc-product-summary').html(html);
    })(products);
    // ── end portfolio summary ──────────────────────────────────────────────

    $empty.hide();
    $tableWrap.show();

    var metric = getMetricConfig(activeProductMetric);
    $('#oc-metric-col').text(metric.label);

    function getStatusColorKey(p) {
      var cat = String(p.status_category || p.manual_category || 'unknown');
      if (cat === 'scaling') {
        return 'scaling';
      }
      if (cat === 'under') {
        return 'under';
      }
      return 'test';
    }

    function getBarColor(p) {
      var key = getStatusColorKey(p);
      if (key === 'scaling') {
        return '#28a745';
      }
      if (key === 'under') {
        return '#dc3545'; // Changed to match the red status badge
      }
      return '#6c757d'; // Match the grey badge
    }

    function formatGrowth(p) {
      if (p.orders_growth_pct == null) {
        if (p.is_new) {
          var perDay = Number(p.orders_per_day);
          if (!isNaN(perDay) && perDay >= 0.2) {
            return 'Nouveau';
          }
          return '-';
        }
        return '-';
      }
      var n = Number(p.orders_growth_pct);
      if (isNaN(n)) {
        return '-';
      }
      var sign = n > 0 ? '+' : '';
      return sign + n.toFixed(1) + '%';
    }

    function formatRate(value) {
      if (value == null) {
        return '-';
      }
      var n = Number(value);
      if (isNaN(n)) {
        return '-';
      }
      if (n > 0 && n < 1) {
        return n.toFixed(2);
      }
      return n.toFixed(1);
    }

    function buildStatusCell(p) {
      var cat = getStatusColorKey(p); // scaling, under, test
      var statusClass = 'oc-status-badge oc-status-' + escapeHtml(cat);

      var manual = p.manual_status ? String(p.manual_status) : '';
      if (manual && manual.trim()) {
        var ageLabel = p.manual_status_age_label ? String(p.manual_status_age_label) : null;
        var ageLevel = p.manual_status_age_level ? String(p.manual_status_age_level) : 'neutral';

        var badge = '';
        if (ageLabel) {
          badge = ' <span class="oc-age-badge oc-age-' + escapeHtml(ageLevel) + '">' + escapeHtml(ageLabel) + '</span>';
        }
        return '<span class="' + statusClass + '">' + escapeHtml(manual) + '</span>' + badge;
      }

      var autoLabel = p.auto_status_label ? String(p.auto_status_label) : '-';
      if (!autoLabel || !autoLabel.trim()) {
        autoLabel = '-';
      }
      return '<span class="' + statusClass + '">' + escapeHtml(autoLabel) + '</span> <span class="oc-age-badge oc-age-auto">Auto</span>';
    }

    function buildSignalCell(p) {
      var signalIcon = p.signal_icon ? String(p.signal_icon) : '';
      var signalLabel = p.signal_label ? String(p.signal_label) : '';
      if (!signalIcon && !signalLabel) {
        return '-';
      }
      return escapeHtml((signalLabel ? (signalIcon + ' ' + signalLabel) : signalIcon));
    }

    function buildDualStatus(p) {
      var manual = p.manual_status ? String(p.manual_status) : '-';
      var age = (p.manual_status_age_days == null) ? null : Number(p.manual_status_age_days);
      var ageText = (age == null || isNaN(age)) ? '' : ' (J+' + Math.max(0, Math.round(age)) + ')';

      var signalIcon = p.signal_icon ? String(p.signal_icon) : '';
      var signalLabel = p.signal_label ? String(p.signal_label) : '';
      var signalText = signalIcon && signalLabel ? (signalIcon + ' ' + signalLabel) : '-';

      return escapeHtml(manual) + escapeHtml(ageText) + ' | ' + escapeHtml(signalText);
    }

    function filterByView(list) {
      if (!activeProductView || activeProductView === 'all') {
        return list;
      }
      if (activeProductView === 'tests') {
        return list.filter(function (p) { return String(p.status_category || p.manual_category) === 'test'; });
      }
      if (activeProductView === 'scaling') {
        return list.filter(function (p) { return String(p.status_category || p.manual_category) === 'scaling'; });
      }
      if (activeProductView === 'worst') {
        return list
          .filter(function (p) { return String(p.status_category || p.manual_category) === 'under' || String(p.signal_key) === 'faible'; })
          .sort(function (a, b) {
            var ga = (a.orders_growth_pct == null) ? 0 : Number(a.orders_growth_pct);
            var gb = (b.orders_growth_pct == null) ? 0 : Number(b.orders_growth_pct);
            return ga - gb;
          });
      }
      return list;
    }

    products = filterByView(products).slice(0, 10);

    var maxQty = 0;
    products.forEach(function (p) {
      var q = Number(p.qty || 0);
      if (q > maxQty) {
        maxQty = q;
      }
    });
    if (maxQty <= 0) {
      maxQty = 1;
    }

    var barHtml = '';
    products.forEach(function (p, idx) {
      var qty = Number(p.qty || 0);
      var width = Math.max(2, Math.round((qty / maxQty) * 100));
      var name = escapeHtml(p.name || ('#' + (p.id_product || '')));
      var statusCell = buildStatusCell(p);
      var metricCell = escapeHtml(formatRate(metric.getValue(p)) + ' cmd/j');
      var trendCell = formatGrowth(p);
      var signalCell = buildSignalCell(p);
      var barColor = getBarColor(p);

      // ── Growth badge for the bar row info line ────────────────────────
      var rawGrowth = (p.orders_growth_pct == null) ? null : Number(p.orders_growth_pct);
      var growthBadgeClass = 'oc-bar-growth-badge oc-bar-growth-neutral';
      var growthArrow = '';
      if (rawGrowth !== null && !isNaN(rawGrowth)) {
        if (rawGrowth > 0) {
          growthBadgeClass = 'oc-bar-growth-badge oc-bar-growth-positive';
          growthArrow = '&#8593;'; // ↑
        } else if (rawGrowth < 0) {
          growthBadgeClass = 'oc-bar-growth-badge oc-bar-growth-negative';
          growthArrow = '&#8595;'; // ↓
        } else {
          growthArrow = '&#8596;'; // ↔
        }
      }
      var growthText = (trendCell !== '-') ? (growthArrow + escapeHtml(trendCell)) : '&mdash;';
      var metricValText = escapeHtml(formatRate(metric.getValue(p)) + ' cmd/j');
      // ── end growth badge ──────────────────────────────────────────────

      // ── Tooltip data attribute ────────────────────────────────────────
      var tipData = JSON.stringify({
        name:     String(p.name || ''),
        vol7d:    formatRate(p.volume_7d_per_day),
        baseline: formatRate(p.baseline_per_day_global),
        growth:   trendCell,
        revenue:  formatMoney(p.revenue)
      }).replace(/'/g, '&#039;');
      // ── end tooltip data ──────────────────────────────────────────────

      var inconsistency = !!p.inconsistency;
      var rowClass = inconsistency ? ' oc-inconsistency' : '';
      barHtml +=
        '<div class="orderchart-product-bar-row' + rowClass + '" data-oc-tip=\'' + tipData + '\'>' +
        '  <div class="orderchart-product-bar-rank">' + (idx + 1) + '</div>' +
        '  <div class="orderchart-product-bar-name">' + name + '</div>' +
        '  <div class="orderchart-product-bar-track-wrap">' +
        '    <div class="orderchart-product-bar-track">' +
        '      <div class="orderchart-product-bar-fill" style="width:' + width + '%;background:' + barColor + '"></div>' +
        '    </div>' +
        '    <div class="oc-bar-row-info">' +
        '      <span class="oc-bar-metric-val">' + metricValText + '</span>' +
        '      <span class="' + growthBadgeClass + '">' + growthText + '</span>' +
        '    </div>' +
        '  </div>' +
        '  <div class="orderchart-product-bar-qty">' + formatNumber(qty) + '</div>' +
        '</div>';

      $tbody.append(
        '<tr class="' + (inconsistency ? 'oc-inconsistency' : '') + '">' +
        '<td>' + name + '</td>' +
        '<td>' + statusCell + '</td>' +
        '<td>' + metricCell + '</td>' +
        '<td>' + escapeHtml(trendCell) + '</td>' +
        '<td>' + signalCell + '</td>' +
        '<td>' + formatNumber(p.qty) + '</td>' +
        '<td>' + formatNumber(p.orders_count) + '</td>' +
        '<td>' + formatMoney(p.revenue) + '</td>' +
        '</tr>'
      );
    });

    $bars.html(barHtml);
  }

  function fetchData() {
    return $.ajax({
      url: ajaxUrl,
      method: 'POST',
      dataType: 'json',
      data: {
        ajax: 1,
        action: 'getDashboardData',
        date_from: $('#oc-date-from').val(),
        date_to: $('#oc-date-to').val(),
        id_order_state: $('#oc-status').val()
      }
    });
  }

  function fetchProductData() {
    return $.ajax({
      url: ajaxUrl,
      method: 'POST',
      dataType: 'json',
      data: {
        ajax: 1,
        action: 'getProductStats',
        date_from: $('#oc-date-from').val(),
        date_to: $('#oc-date-to').val(),
        id_feature_value: $('#oc-product-status').val(),
        min_orders: $('#oc-min-orders').val()
      }
    });
  }

  function setActiveTab(tabName) {
    activeTab = tabName || 'orders';

    var $filters = $('.admin-chart-filters');
    var $ordersGroup = $('#oc-status-group');
    var $productGroup = $('#oc-product-status-group');
    var $minOrdersGroup = $('#oc-min-orders-group');
    var $metricGroup = $('#oc-metric-group');

    if (activeTab === 'kpi') {
      $filters.hide();
    } else if (activeTab === 'products') {
      $filters.show();
      $ordersGroup.addClass('oc-hidden');
      $productGroup.removeClass('oc-hidden').show();
      $minOrdersGroup.removeClass('oc-hidden').show();
      $metricGroup.removeClass('oc-hidden').show();
    } else {
      $filters.show();
      $ordersGroup.removeClass('oc-hidden').show();
      $productGroup.addClass('oc-hidden');
      $minOrdersGroup.addClass('oc-hidden');
      $metricGroup.addClass('oc-hidden');
    }
  }

  $('#oc-product-subtabs').on('click', 'a[data-oc-product-view]', function (e) {
    e.preventDefault();
    activeProductView = $(this).data('oc-product-view') || 'all';
    $('#oc-product-subtabs li').removeClass('active');
    $(this).closest('li').addClass('active');

    if (typeof window.psorderchartLastProductPayload !== 'undefined') {
      applyProductData(window.psorderchartLastProductPayload);
    }
  });

  // ── Help panel toggle (Stats. Produits only) ─────────────────────────────
  $('#oc-tab-products').on('click', '#oc-products-help-toggle', function () {
    var $btn   = $(this);
    var $panel = $('#oc-products-help');
    var expanded = $btn.attr('aria-expanded') === 'true';
    if (expanded) {
      $panel.slideUp(160);
      $btn.attr('aria-expanded', 'false').find('.oc-pht-caret').html('&#9660;');
    } else {
      $panel.slideDown(160);
      $btn.attr('aria-expanded', 'true').find('.oc-pht-caret').html('&#9650;');
    }
  });
  // ── end help panel toggle ─────────────────────────────────────────────────

  // ── Bar row hover tooltip (Stats. Produits only) ──────────────────────────
  $(document).on('mousemove', '#oc-product-bars .orderchart-product-bar-row', function (e) {
    var raw = $(this).attr('data-oc-tip');
    if (!raw) { return; }
    var d;
    try { d = JSON.parse(raw); } catch (ex) { return; }

    var $tip = $('#oc-product-bar-tooltip');
    $tip.html(
      '<strong>' + escapeHtml(d.name) + '</strong><hr style="margin:4px 0;border-color:rgba(255,255,255,0.2)">' +
      'Vol. 7j&nbsp;: <strong>' + escapeHtml(d.vol7d) + '</strong> cmd/j<br>' +
      'R&eacute;f&eacute;rence&nbsp;: <strong>' + escapeHtml(d.baseline) + '</strong> cmd/j<br>' +
      'Croissance&nbsp;: <strong>' + escapeHtml(d.growth) + '</strong><br>' +
      'Revenue&nbsp;: <strong>' + escapeHtml(d.revenue) + '</strong>'
    );

    var tipH = $tip.outerHeight() + 15;
    var tipW = $tip.outerWidth();
    var left = e.clientX - tipW / 2;
    var top  = e.clientY - tipH;
    if (left < 10) { left = 10; }
    if (left + tipW > $(window).width() - 10) { left = $(window).width() - tipW - 10; }
    if (top < 10) { top = e.clientY + 15; }
    $tip.css({ left: left + 'px', top: top + 'px' }).show();
  });

  $(document).on('mouseleave', '#oc-product-bars .orderchart-product-bar-row', function () {
    $('#oc-product-bar-tooltip').hide();
  });
  // ── end bar row tooltip ───────────────────────────────────────────────────

  $('#oc-tabs a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
    var tab = $(e.target).data('oc-tab');
    setActiveTab(tab);

    if (activeTab === 'products') {
      if (typeof psorderchartInitialProductData !== 'undefined') {
        applyProductData(psorderchartInitialProductData);
      }

      fetchProductData()
        .done(function (resp) {
          if (resp && resp.success) {
            window.psorderchartLastProductPayload = resp.data;
            applyProductData(resp.data);
          } else {
            applyProductData(null);
          }
        })
        .fail(function () {
          applyProductData(null);
        });
    }
  });

  $('#oc-apply').on('click', function () {
    var $btn = $(this);
    $btn.prop('disabled', true);

    if (activeTab === 'products') {
      activeProductMetric = $('#oc-product-metric').val() || 'volume';
    }

    var req = activeTab === 'products' ? fetchProductData() : fetchData();
    req
      .done(function (resp) {
        if (resp && resp.success) {
          if (activeTab === 'products') {
            applyProductData(resp.data);
          } else {
            applyData(resp.data);
          }
        } else if (activeTab === 'products') {
          applyProductData(null);
        }
      })
      .fail(function () {
        if (activeTab === 'products') {
          applyProductData(null);
        }
      })
      .always(function () {
        $btn.prop('disabled', false);
      });
  });

  $('#oc-export').on('click', function () {
    var params = {
      export: 1,
      date_from: $('#oc-date-from').val(),
      date_to: $('#oc-date-to').val(),
      id_order_state: $('#oc-status').val()
    };

    var query = $.param(params);
    var sep = ajaxUrl.indexOf('?') === -1 ? '?' : '&';
    window.location.href = ajaxUrl + sep + query;
  });

  if (typeof psorderchartInitialData !== 'undefined') {
    applyData(psorderchartInitialData);
  }

  if (typeof psorderchartInitialProductData !== 'undefined') {
    applyProductData(psorderchartInitialProductData);
  }

  setActiveTab('orders');
});

