/* ═══════════════════════════════════════════════════
   Tableau de Bord – KPI Tab  (psorderchart-kpi.js)
   ═══════════════════════════════════════════════════ */
$(document).ready(function () {
  var $root = $('#psorderchart-dashboard');
  if (!$root.length) { return; }

  var ajaxUrl  = $root.data('ajax-url');
  var lastKpiData = (typeof psorderchartInitialKpiData !== 'undefined') ? psorderchartInitialKpiData : {};

  var BAR_COLOR       = '#28a745';   /* matches Export CSV */
  var BAR_PEAK_COLOR  = '#155724';   /* darker green for peak */

  // ─── Period helpers ───────────────────────────────
  function todayStr()    { return new Date().toISOString().slice(0, 10); }
  function daysAgoStr(n) { var d = new Date(); d.setDate(d.getDate() - (n - 1)); return d.toISOString().slice(0, 10); }
  function setPeriodFromDays(days) {
    var from = daysAgoStr(days), to = todayStr();
    $('#oc-kpi-date-from').val(from);
    $('#oc-kpi-date-to').val(to);
    return { from: from, to: to };
  }

  (function () {
    var p = lastKpiData && lastKpiData.period;
    if (p && p.from && p.to) {
      $('#oc-kpi-date-from').val(p.from);
      $('#oc-kpi-date-to').val(p.to);
      // Activate the matching period button if one exists
      var d = parseInt(p.days, 10);
      var $match = $('.oc-period-btn[data-days="' + d + '"]');
      $('.oc-period-btn').removeClass('oc-period-active');
      if ($match.length) { $match.addClass('oc-period-active'); }
    } else {
      setPeriodFromDays(1);
      $('.oc-period-btn[data-days="1"]').addClass('oc-period-active');
    }
  }());

  $('.oc-period-btn').on('click', function () {
    var days = parseInt($(this).data('days'), 10) || 30;
    $('.oc-period-btn').removeClass('oc-period-active');
    $(this).addClass('oc-period-active');
    setPeriodFromDays(days);
    fetchAndRenderKpi();
  });

  $('#oc-kpi-apply').on('click', function () {
    $('.oc-period-btn').removeClass('oc-period-active');
    fetchAndRenderKpi();
  });

  // Help panel — smooth slide animation
  // Read hidden state BEFORE slideToggle so label text is correct
  $('#oc-kpi-help-btn').on('click', function () {
    var $p = $('#oc-kpi-help-panel');
    var isHidden = $p.is(':hidden');
    $p.slideToggle(250);
    $(this).find('.oc-help-lbl').text(isHidden ? 'Masquer l\'aide' : 'Comment utiliser ?');
  });

  function fetchAndRenderKpi() {
    var from = $('#oc-kpi-date-from').val();
    var to   = $('#oc-kpi-date-to').val();
    $.ajax({ url: ajaxUrl, method: 'POST', dataType: 'json',
      data: { ajax: 1, action: 'getKpiData', date_from: from, date_to: to }
    }).done(function (resp) {
      if (resp && resp.success && resp.data) { lastKpiData = resp.data; renderKpiAll(resp.data); }
    });
  }

  // ─── Delta badge ──────────────────────────────────
  function renderDelta(id, val, prev, invertPositive) {
    var $el = $('#' + id);
    if (!$el.length || prev == null || prev === 0) { $el.html(''); return; }
    var diff = val - prev, pct = Math.round(diff / Math.abs(prev) * 100);
    var up = diff >= 0, good = invertPositive ? !up : up, arrow = up ? '▲' : '▼';
    $el.html('<span class="oc-delta ' + (good ? 'oc-delta-good' : 'oc-delta-bad') + '">' + arrow + ' ' + Math.abs(pct) + '%</span>');
  }

  // ─── KPI cards ────────────────────────────────────
  function renderKpiCards(data) {
    var kpis = data.kpis || {};
    function setCard(cardId, kpiKey, suffix, inv) {
      var kpi = kpis[kpiKey] || {};
      $('#' + cardId + ' .oc-kv').text(kpi.value != null ? kpi.value : '-');
      renderDelta('oc-delta-' + kpiKey.replace(/_/g, '-'), kpi.value, kpi.prev, inv);
    }
    setCard('oc-kpi-orders-per-day',    'orders_per_day',    '',  false);
    setCard('oc-kpi-taux-confirmation', 'taux_confirmation', '%', false);
    setCard('oc-kpi-taux-livraison',    'taux_livraison',    '%', false);
    setCard('oc-kpi-taux-annulation',   'taux_annulation',   '%', true);
    var delay = data.avg_confirmation_delay_min;
    var h = delay != null ? Math.floor(delay / 60) : null;
    var m = delay != null ? delay % 60 : null;
    $('#oc-kpi-delay .oc-kv').text(delay != null ? (h > 0 ? h + 'h ' + m + 'min' : m + ' min') : 'N/A');
  }

  // ─── Funnel ───────────────────────────────────────
  function renderFunnel(data) {
    var funnel = data.funnel || [], $el = $('#oc-kpi-funnel');
    if (!funnel.length) { $el.hide(); return; }
    $el.show();
    var total  = parseInt((funnel[0] || {}).count) || 1;
    var colors = ['#28a745', '#17a2b8', '#2ecc71'];
    var html   = '<div class="oc-funnel-row">';
    funnel.forEach(function (step, i) {
      var cnt = parseInt(step.count) || 0;
      var pct = total > 0 ? Math.round(cnt / total * 100) : 0;
      html += '<div class="oc-funnel-step" style="flex:' + Math.max(12, pct) + '">' +
        '<div class="oc-funnel-bar" style="background:' + colors[i] + '"></div>' +
        '<div class="oc-funnel-label">' + (step.label || '') + '</div>' +
        '<div class="oc-funnel-count"><strong>' + cnt + '</strong> (' + pct + '%)</div>' +
        '</div>';
    });
    $el.html(html + '</div>');
  }

  // ─── Peak cards ───────────────────────────────────
  function renderPeaks(data) {
    var html = '', pd = data.peak_day, ph = data.peak_hour;
    if (pd && pd.day) {
      html += '<div class="oc-peak-card"><span class="oc-peak-icon"><i class="icon-calendar"></i></span>' +
        '<div><div class="oc-peak-value">' + pd.day + '</div>' +
        '<div class="oc-peak-label">Meilleur jour &middot; <strong>' + pd.total + ' cmd</strong></div></div></div>';
    }
    if (ph != null) {
      html += '<div class="oc-peak-card"><span class="oc-peak-icon"><i class="icon-time"></i></span>' +
        '<div><div class="oc-peak-value">' + ph.hour + 'h00</div>' +
        '<div class="oc-peak-label">Heure de pointe &middot; <strong>' + ph.count + ' cmd</strong></div></div></div>';
    }
    $('#oc-kpi-peaks').html(html);
  }

  // ─── Bar chart ────────────────────────────────────
  function renderBarChart(data) {
    var daily  = data.daily || [];
    var $wrap  = $('#oc-kpi-bars-chart');
    $wrap.empty();
    if (!daily.length) { $wrap.html('<div class="oc-no-data">Aucune donnée sur cette période.</div>'); return; }

    var grouped = groupDaily(daily, data.period ? data.period.days : daily.length);
    var maxTotal = 0;
    grouped.forEach(function (d) { if (d.total > maxTotal) { maxTotal = d.total; } });
    if (maxTotal < 1) { maxTotal = 1; }

    var peakDay = data.peak_day && data.peak_day.day ? data.peak_day.day : null;
    var MAX_PX  = 180;

    // Y-axis ticks
    var yHtml = '<div class="oc-bar-yaxis">';
    [0, 0.25, 0.5, 0.75, 1].forEach(function (f) {
      yHtml += '<div class="oc-bar-ytick">' + Math.round(maxTotal * f) + '</div>';
    });
    yHtml += '</div>';

    // Sparse labels: show at most ~10 labels across the whole chart to avoid overlap
    var skip = Math.max(1, Math.ceil(grouped.length / 10));

    // Bars
    var barsHtml = '<div class="oc-bar-chart-inner">';
    grouped.forEach(function (entry, idx) {
      var isPeak = (entry.day === peakDay);
      var barH   = Math.max(2, Math.round(entry.total / maxTotal * MAX_PX));
      var label  = (entry.label || entry.day.slice(5));  // MM-DD
      var showLabel = (idx % skip === 0);                 // sparse display

      barsHtml +=
        '<div class="oc-bar-col' + (isPeak ? ' oc-bar-peak' : '') + '"' +
        ' data-day="'               + entry.day               + '"' +
        ' data-total="'             + entry.total             + '"' +
        ' data-en_cours="'          + entry.en_cours          + '"' +
        ' data-livree="'            + entry.livree            + '"' +
        ' data-annulee="'           + entry.annulee           + '"' +
        ' data-livraison_annulee="' + entry.livraison_annulee + '">';
      if (isPeak) {
        barsHtml += '<div class="oc-bar-peak-flag"><i class="icon-star"></i> Pic</div>';
      }
      barsHtml +=
        '<div class="oc-bar-seg" style="height:' + barH + 'px"></div>' +
        (showLabel ? '<div class="oc-bar-label">' + label + '</div>' : '') +
        '</div>';
    });
    barsHtml += '</div>';

    // Outer wrapper: yaxis + bars side-by-side
    var outerHtml = '<div class="oc-bar-chart-outer">' + yHtml + barsHtml + '</div>';

    // Tooltip (position:fixed, global)
    var tipHtml = '<div class="oc-kpi-tooltip" id="oc-kpi-tooltip" style="display:none;"></div>';

    $wrap.html(outerHtml + tipHtml);

    var $tip = $('#oc-kpi-tooltip');

    // On mouseenter: populate tooltip content
    $wrap.on('mouseenter', '.oc-bar-col', function () {
      var d = $(this).data();
      $tip.html(
        '<strong>' + d.day + '</strong><hr>' +
        '<i class="icon-circle" style="color:#f0c040"></i> En cours: ' + d.en_cours + '<br>' +
        '<i class="icon-circle" style="color:#28a745"></i> Livr\u00e9e: ' + d.livree + '<br>' +
        '<i class="icon-circle" style="color:#dc3545"></i> Annul\u00e9e: ' + d.annulee + '<br>' +
        '<i class="icon-circle" style="color:#6c757d"></i> Liv. annul\u00e9e: ' + d.livraison_annulee + '<br>' +
        '<hr><strong>Total: ' + d.total + '</strong>'
      ).show();
    });

    // On mousemove over any bar: position tooltip ABOVE the cursor, always
    $wrap.on('mousemove', '.oc-bar-col', function (e) {
      var tipH = $tip.outerHeight() + 14;
      var tipW = $tip.outerWidth();
      var left = e.clientX - tipW / 2;
      var top  = e.clientY - tipH;

      // Clamp horizontally within viewport
      var vw = $(window).width();
      if (left < 4)       { left = 4; }
      if (left + tipW > vw - 4) { left = vw - tipW - 4; }

      // If not enough room above cursor, flip below (should be rare)
      if (top < 4) { top = e.clientY + 14; }

      $tip.css({ left: left + 'px', top: top + 'px', position: 'fixed' });
    });

    $wrap.on('mouseleave', '.oc-bar-col', function () { $tip.hide(); });
  }

  function groupDaily(daily, numDays) {
    if (!numDays || numDays <= 31) { return daily; }
    var weeks = {}, weekKeys = [];
    daily.forEach(function (d) {
      var dt = new Date(d.day), d0 = new Date(dt);
      d0.setDate(dt.getDate() - dt.getDay());
      var wk = d0.toISOString().slice(0, 10);
      if (!weeks[wk]) {
        weeks[wk] = { day: wk, label: 'S ' + d0.toISOString().slice(5, 10),
          total: 0, en_cours: 0, livree: 0, annulee: 0, livraison_annulee: 0 };
        weekKeys.push(wk);
      }
      ['total','en_cours','livree','annulee','livraison_annulee'].forEach(function (k) {
        weeks[wk][k] += parseInt(d[k]) || 0;
      });
    });
    return weekKeys.map(function (k) { return weeks[k]; });
  }

  // ─── Master render ────────────────────────────────
  function renderKpiAll(data) {
    if (!data) { return; }
    renderKpiCards(data);
    renderFunnel(data);
    renderPeaks(data);
    renderBarChart(data);
  }

  $('#oc-tabs').on('shown.bs.tab', 'a[data-oc-tab="kpi"]', function () { renderKpiAll(lastKpiData); });

  $('#oc-kpi-export').on('click', function () {
    var from = $('#oc-kpi-date-from').val(), to = $('#oc-kpi-date-to').val();
    var sep  = ajaxUrl.indexOf('?') === -1 ? '?' : '&';
    window.location.href = ajaxUrl + sep + 'export=1&export_tab=kpi&date_from=' + from + '&date_to=' + to;
  });

  if (typeof psorderchartInitialKpiData !== 'undefined' && psorderchartInitialKpiData) {
    renderKpiAll(psorderchartInitialKpiData);
  }

  // ═══════════════════════════════════════════════════════════
  //  Évolution des statuts – Tab
  // ═══════════════════════════════════════════════════════════

  var EVO_STATUSES = [
    { key: 'en_cours',          label: 'En cours',           color: '#f0c040' },
    { key: 'livree',            label: 'Livrée',             color: '#28a745' },
    { key: 'annulee',           label: 'Commande annulée',   color: '#dc3545' },
    { key: 'livraison_annulee', label: 'Livraison annulée',  color: '#6c757d' }
  ];

  // ── Initialise month picker to current month ──────────────
  (function () {
    var now = new Date();
    var y = now.getFullYear();
    var m = ('0' + (now.getMonth() + 1)).slice(-2);
    $('#oc-evo-month').val(y + '-' + m);
  }());

  // ── Fetch KPI data for a given YYYY-MM month ─────────────
  function fetchEvoForMonth(ym) {
    var parts = (ym || '').split('-');
    if (parts.length !== 2) { return; }
    var year  = parseInt(parts[0], 10);
    var month = parseInt(parts[1], 10);
    var from  = ym + '-01';
    // last day of month
    var lastDay = new Date(year, month, 0).getDate();
    var to = ym + '-' + ('0' + lastDay).slice(-2);

    $.ajax({ url: ajaxUrl, method: 'POST', dataType: 'json',
      data: { ajax: 1, action: 'getKpiData', date_from: from, date_to: to }
    }).done(function (resp) {
      if (resp && resp.success && resp.data) {
        lastKpiData = resp.data;
        renderEvolutionChart(resp.data);
      }
    });
  }

  $('#oc-evo-apply').on('click', function () {
    var ym = $('#oc-evo-month').val();
    if (ym) { fetchEvoForMonth(ym); }
  });

  // ── Aggregate daily[] → weekly buckets (carries carrier data forward) ──
  function aggregateByWeek(daily, carrierWeekly) {
    var weeks    = {};
    var weekKeys = [];
    carrierWeekly = carrierWeekly || {};

    daily.forEach(function (d) {
      var dt  = new Date(d.day);
      var dow = (dt.getDay() + 6) % 7;   // Mon=0 … Sun=6
      var mon = new Date(dt);
      mon.setDate(dt.getDate() - dow);
      var wk = mon.toISOString().slice(0, 10);

      if (!weeks[wk]) {
        weeks[wk] = { weekStart: wk, en_cours: 0, livree: 0, annulee: 0, livraison_annulee: 0, total: 0 };
        weekKeys.push(wk);
      }
      EVO_STATUSES.forEach(function (s) {
        weeks[wk][s.key] += parseInt(d[s.key]) || 0;
      });
      weeks[wk].total += parseInt(d.total) || 0;
    });

    // Attach carrier data (pre-bucketed by PHP) to each week
    return weekKeys.map(function (k) {
      var w = weeks[k];
      w.carriers = carrierWeekly[k] || {};
      return w;
    });
  }

  // ── SVG helpers ───────────────────────────────────────────
  function svgEl(tag, attrs) {
    var el = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.keys(attrs).forEach(function (a) { el.setAttribute(a, attrs[a]); });
    return el;
  }

  // ─────────────────────────────────────────────────────────────────────
  //  Shared tooltip builder — used by all three view modes
  // ─────────────────────────────────────────────────────────────────────
  function buildEvoTooltipHtml(headerLabel, week) {
    var html = '<div style="font-weight:700;margin-bottom:6px;font-size:13px">' + headerLabel + '</div>';
    EVO_STATUSES.forEach(function (s) {
      var cnt = week[s.key] || 0;
      var pct = week.total > 0 ? Math.round(cnt / week.total * 100) : 0;
      html += '<div style="display:flex;align-items:center;gap:6px;margin-bottom:3px">' +
        '<span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:' + s.color + ';flex-shrink:0"></span>' +
        '<span style="flex:1;font-size:12px">' + s.label + '</span>' +
        '<span style="font-size:12px;font-weight:700">' + cnt + '</span>' +
        '<span style="font-size:11px;color:#aaa;min-width:34px;text-align:right">' + pct + '%</span>' +
        '</div>';
      // Carrier sub-rows for livree and livraison_annulee
      if (s.key === 'livree' || s.key === 'livraison_annulee') {
        var carriers = (week.carriers && week.carriers[s.key]) ? week.carriers[s.key] : [];
        if (carriers.length && cnt > 0) {
          carriers.forEach(function (c) {
            html += '<div style="display:flex;align-items:center;gap:6px;margin-bottom:2px;padding-left:14px">' +
              '<span style="flex:1;font-size:11px;color:#bbb">' + c.name + '</span>' +
              '<span style="font-size:11px;color:#ccc;font-weight:600">' + c.count + '</span>' +
              '<span style="font-size:10px;color:#999;min-width:34px;text-align:right">' + c.percent + '%</span>' +
              '</div>';
          });
        }
      }
    });
    html += '<div style="border-top:1px solid #444;margin-top:5px;padding-top:5px;font-size:11px;color:#aaa">' +
      'Total : <strong style="color:#fff">' + (week.total || 0) + ' commandes</strong></div>';
    return html;
  }

  // ── Master evolution renderer ─────────────────────────────
  function renderEvolutionChart(data) {
    var daily = data.daily || [];
    var $noData = $('#oc-evo-no-data');
    var $chart  = $('#oc-evo-chart');
    var $xaxis  = $('#oc-evo-xaxis');
    var $overall = $('#oc-evo-peak-overall');

    if (!daily.length) {
      $chart.empty(); $xaxis.empty(); $overall.empty();
      $noData.show();
      return;
    }
    $noData.hide();

    var weeks = aggregateByWeek(daily, data.carrier_weekly || {});
    if (!weeks.length) { $noData.show(); return; }

    // ── Calculate max value (for Y-axis scale) ───────────
    var maxVal = 1;
    weeks.forEach(function (w) {
      EVO_STATUSES.forEach(function (s) {
        if (w[s.key] > maxVal) { maxVal = w[s.key]; }
      });
    });

    // ── Holistic overall peak ─────────────────────────────
    var totals = {};
    EVO_STATUSES.forEach(function (s) { totals[s.key] = 0; });
    weeks.forEach(function (w) {
      EVO_STATUSES.forEach(function (s) { totals[s.key] += w[s.key]; });
    });
    var overallPeak = EVO_STATUSES[0];
    EVO_STATUSES.forEach(function (s) {
      if (totals[s.key] > totals[overallPeak.key]) { overallPeak = s; }
    });

    $overall.html(
      '<div class="oc-evo-overall-peak">' +
      '<span class="oc-evo-overall-icon">&#9733;</span>' +
      '<div>' +
        '<div class="oc-evo-overall-label">Statut dominant sur la p\u00e9riode</div>' +
        '<div class="oc-evo-overall-value" style="color:' + overallPeak.color + '">' +
          '<span class="oc-evo-dot" style="background:' + overallPeak.color + '"></span>' +
          overallPeak.label + ' &mdash; <strong>' + totals[overallPeak.key] + ' cmd</strong>' +
        '</div>' +
      '</div>' +
      '</div>'
    );

    // \u2500\u2500 Total orders card \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
    var monthTotal = 0;
    weeks.forEach(function (w) { monthTotal += w.total; });
    $('#oc-evo-total-card').html(
      '<div class="oc-evo-overall-peak">' +
      '<span class="oc-evo-overall-icon" style="color:#3498db">&#9632;</span>' +
      '<div>' +
        '<div class="oc-evo-overall-label">Total commandes sur la p\u00e9riode</div>' +
        '<div class="oc-evo-overall-value" style="color:#2c3e50">' +
          '<strong>' + monthTotal + '</strong>' +
          '<span style="font-size:13px;font-weight:400;margin-left:4px">commandes</span>' +
        '</div>' +
      '</div>' +
      '</div>'
    );

    var maxVal = 1;
    weeks.forEach(function (w) {
      EVO_STATUSES.forEach(function (s) { if (w[s.key] > maxVal) { maxVal = w[s.key]; } });
    });

    // SVG dimensions — compact bottom (no % rows, no badges)
    var COL_W   = Math.max(120, Math.floor(($('#oc-evo-chart').parent().width() - 44 - 24) / weeks.length));
    var W       = 44 + weeks.length * COL_W + 24;
    var XAXIS_H = 52;   // separator + S-label + date only
    var H       = 260 + XAXIS_H;
    var PAD     = { top: 36, right: 24, bottom: XAXIS_H, left: 44 };
    var chartW  = W - PAD.left - PAD.right;
    var chartH  = H - PAD.top - PAD.bottom;

    var svg = svgEl('svg', { width: W, height: H, xmlns: 'http://www.w3.org/2000/svg' });

    // Y grid
    [0, 0.25, 0.5, 0.75, 1].forEach(function (f) {
      var y = PAD.top + chartH * (1 - f);
      svg.appendChild(svgEl('line', { x1: PAD.left, y1: y, x2: PAD.left + chartW, y2: y,
        stroke: '#e8e8e8', 'stroke-width': 1 }));
      var tick = svgEl('text', { x: PAD.left - 6, y: y + 4,
        'text-anchor': 'end', 'font-size': 10, 'font-weight': 700, fill: '#333' });
      tick.textContent = Math.round(maxVal * f);
      svg.appendChild(tick);
    });

    // X-axis: separator + S-label + date
    svg.appendChild(svgEl('line', {
      x1: PAD.left, y1: PAD.top + chartH, x2: PAD.left + chartW, y2: PAD.top + chartH,
      stroke: '#ccc', 'stroke-width': 1
    }));
    weeks.forEach(function (w, i) {
      var cx   = PAD.left + (i + 0.5) * COL_W;
      var sepX = PAD.left + i * COL_W;
      if (i > 0) {
        svg.appendChild(svgEl('line', { x1: sepX, y1: PAD.top, x2: sepX, y2: PAD.top + chartH,
          stroke: '#ebebeb', 'stroke-width': 1, 'stroke-dasharray': '5 4' }));
      }
      var baseY = PAD.top + chartH + 20;
      var lbl = svgEl('text', { x: cx, y: baseY, 'text-anchor': 'middle',
        'font-size': 13, 'font-weight': 700, fill: '#1a1a1a' });
      lbl.textContent = 'S' + (i + 1);
      svg.appendChild(lbl);
      var dt = new Date(w.weekStart);
      var dayStr = ('0' + dt.getDate()).slice(-2) + '/' + ('0' + (dt.getMonth() + 1)).slice(-2);
      var sub = svgEl('text', { x: cx, y: baseY + 14, 'text-anchor': 'middle',
        'font-size': 10, 'font-weight': 600, fill: '#555' });
      sub.textContent = dayStr;
      svg.appendChild(sub);
    });

    // Polylines + circles
    EVO_STATUSES.forEach(function (s) {
      var points = weeks.map(function (w, i) {
        var x = PAD.left + (i + 0.5) * COL_W;
        var y = PAD.top + chartH * (1 - (maxVal > 0 ? w[s.key] / maxVal : 0));
        return x + ',' + y;
      }).join(' ');
      svg.appendChild(svgEl('polyline', { points: points, fill: 'none', stroke: s.color,
        'stroke-width': 2.5, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
      weeks.forEach(function (w, i) {
        var x = PAD.left + (i + 0.5) * COL_W;
        var y = PAD.top + chartH * (1 - (maxVal > 0 ? w[s.key] / maxVal : 0));
        var c = svgEl('circle', { cx: x, cy: y, r: 5, fill: s.color, stroke: '#fff', 'stroke-width': 2,
          'data-week': w.weekStart, 'data-status': s.key, 'data-val': w[s.key] });
        c.classList.add('oc-evo-dot-point');
        svg.appendChild(c);
      });
    });

    // Hit rects — store carriers as JSON on each rect
    weeks.forEach(function (w, i) {
      var hitRect = svgEl('rect', { x: PAD.left + i * COL_W, y: PAD.top,
        width: COL_W, height: chartH, fill: 'transparent',
        'data-week-idx': i, 'data-week': w.weekStart, class: 'oc-evo-hit' });
      EVO_STATUSES.forEach(function (s) { hitRect.setAttribute('data-' + s.key, w[s.key]); });
      hitRect.setAttribute('data-total', w.total);
      hitRect.setAttribute('data-carriers', JSON.stringify(w.carriers || {}));
      svg.appendChild(hitRect);
    });

    // Per-week dominant status badges (above each column)
    var peakHtml = '<div class="oc-evo-wpeak-row" style="width:' + W + 'px;padding-left:' + PAD.left + 'px">';
    weeks.forEach(function (w) {
      var wPeak = EVO_STATUSES[0];
      EVO_STATUSES.forEach(function (s) { if (w[s.key] > w[wPeak.key]) { wPeak = s; } });
      if (w.total === 0) { peakHtml += '<div class="oc-evo-wpeak-cell" style="width:' + COL_W + 'px;flex:none"></div>'; return; }
      var pct = Math.round(w[wPeak.key] / w.total * 100);
      peakHtml += '<div class="oc-evo-wpeak-cell" style="width:' + COL_W + 'px;flex:none">' +
        '<span class="oc-evo-wpeak-badge" style="border-color:' + wPeak.color + ';color:' + wPeak.color + '">' +
        '<span class="oc-evo-dot-sm" style="background:' + wPeak.color + '"></span>' +
        wPeak.label + ' <strong style="margin-left:4px">' + pct + '%</strong></span></div>';
    });
    peakHtml += '</div>';
    $('#oc-evo-week-peaks').html(peakHtml);

    $chart.empty().append(svg);
    $xaxis.empty();

    // Tooltip — shared builder
    var $tip = $('#oc-evo-tooltip');
    if (!$tip.length) {
      $tip = $('<div id="oc-evo-tooltip" class="oc-kpi-tooltip" style="display:none;"></div>');
      $('body').append($tip);
    }
    $chart.off('mouseenter.evo mousemove.evo mouseleave.evo', '.oc-evo-hit');
    $chart.on('mouseenter.evo', '.oc-evo-hit', function () {
      var d = this;
      var idx    = parseInt(d.getAttribute('data-week-idx'), 10);
      var wDate  = d.getAttribute('data-week');
      var dt     = new Date(wDate);
      var dayStr = ('0' + dt.getDate()).slice(-2) + '/' + ('0' + (dt.getMonth() + 1)).slice(-2);
      var header = 'S' + (idx + 1) + ' \u2014 ' + dayStr;
      var wData  = {
        total:    parseInt(d.getAttribute('data-total'), 10) || 0,
        carriers: JSON.parse(d.getAttribute('data-carriers') || '{}')
      };
      EVO_STATUSES.forEach(function (s) {
        wData[s.key] = parseInt(d.getAttribute('data-' + s.key), 10) || 0;
      });
      $tip.html(buildEvoTooltipHtml(header, wData)).show();
    });
    $chart.on('mousemove.evo', '.oc-evo-hit', function (e) {
      var tipH = $tip.outerHeight() + 14, tipW = $tip.outerWidth();
      var left = e.clientX - tipW / 2, top = e.clientY - tipH, vw = $(window).width();
      if (left < 4) { left = 4; }
      if (left + tipW > vw - 4) { left = vw - tipW - 4; }
      if (top < 4) { top = e.clientY + 14; }
      $tip.css({ left: left + 'px', top: top + 'px', position: 'fixed' });
    });
    $chart.on('mouseleave.evo', '.oc-evo-hit', function () { $tip.hide(); });
  }

  // ── Tab wiring: hide/show global filter bar based on active tab ──────────
  function toggleGlobalFilters(tabName) {
    var $dashboard = $('#psorderchart-dashboard');
    var $globalFilters = $('.admin-chart-filters');
    if (tabName === 'evolution') {
      $globalFilters.css({
        'display': 'none',
        'visibility': 'hidden',
        'height': '0',
        'margin': '0',
        'padding': '0',
        'overflow': 'hidden'
      }).addClass('oc-hidden-important');
    } else {
      $globalFilters.css({
        'display': 'block',
        'visibility': 'visible',
        'height': 'auto',
        'margin': '',
        'padding': '',
        'overflow': ''
      }).removeClass('oc-hidden-important');
    }
  }

  // Bind to click AND shown.bs.tab to be absolutely sure
  $('#oc-tabs a[data-toggle="tab"]').on('click shown.bs.tab', function () {
    toggleGlobalFilters($(this).data('oc-tab'));
  });

  // Initial check on load
  toggleGlobalFilters($('#oc-tabs li.active a').data('oc-tab'));

  $('#oc-tabs').on('shown.bs.tab', 'a[data-oc-tab="evolution"]', function () {
    var ym = $('#oc-evo-month').val();
    if (!ym) {
      if (lastKpiData && lastKpiData.daily) { renderEvolutionChart(lastKpiData); }
      return;
    }
    fetchEvoForMonth(ym);
  });

  // ═══════════════════════════════════════════════════════════
  //  Tout voir — All-time view
  // ═══════════════════════════════════════════════════════════

  var allTimeEvoCache     = null;   // null = not fetched; false = fetch errored
  var currentViewState    = 'month'; // 'month' | 'alltime' | 'drilled'
  var drilledMonthIndex   = -1;      // which month index we drilled into
  var allTimePointSpacing = 0;       // stored after alltime render for hit-testing

  // ── aggregateByMonth — output shape identical to aggregateByWeek ──────
  // aggregateByWeek produces: [{ weekStart, en_cours, livree, annulee, livraison_annulee, total }, ...]
  // aggregateByMonth produces the same shape; weekStart holds the label string (e.g. "Nov 24")
  function aggregateByMonth(allTimeData) {
    var months = (allTimeData && allTimeData.months) ? allTimeData.months : [];
    return months.map(function (m) {
      var t = m.totals || {};
      var enCours  = parseInt(t.en_cours)          || 0;
      var livree   = parseInt(t.livree)             || 0;
      var annulee  = parseInt(t.annulee)            || 0;
      var livAnn   = parseInt(t.livraison_annulee)  || 0;
      return {
        weekStart:          m.label,
        en_cours:           enCours,
        livree:             livree,
        annulee:            annulee,
        livraison_annulee:  livAnn,
        total:              enCours + livree + annulee + livAnn,
        carriers:           m.carriers || {}
      };
    });
  }

  // ── Fill summary cards from a points array (shared between modes) ──────
  function fillEvoBadges(points, periodLabel) {
    var totalAll = 0;
    var totals = {};
    EVO_STATUSES.forEach(function (s) { totals[s.key] = 0; });
    points.forEach(function (p) {
      EVO_STATUSES.forEach(function (s) { totals[s.key] += p[s.key]; });
      totalAll += p.total;
    });

    var overallPeak = EVO_STATUSES[0];
    EVO_STATUSES.forEach(function (s) {
      if (totals[s.key] > totals[overallPeak.key]) { overallPeak = s; }
    });

    $('#oc-evo-peak-overall').html(
      '<div class="oc-evo-overall-peak">' +
      '<span class="oc-evo-overall-icon">&#9733;</span>' +
      '<div>' +
        '<div class="oc-evo-overall-label">' + periodLabel + '</div>' +
        '<div class="oc-evo-overall-value" style="color:' + overallPeak.color + '">' +
          '<span class="oc-evo-dot" style="background:' + overallPeak.color + '"></span>' +
          overallPeak.label + ' &mdash; <strong>' + totals[overallPeak.key] + ' cmd</strong>' +
        '</div>' +
      '</div>' +
      '</div>'
    );

    $('#oc-evo-total-card').html(
      '<div class="oc-evo-overall-peak">' +
      '<span class="oc-evo-overall-icon" style="color:#3498db">&#9632;</span>' +
      '<div>' +
        '<div class="oc-evo-overall-label">Total commandes sur la p\u00e9riode</div>' +
        '<div class="oc-evo-overall-value" style="color:#2c3e50">' +
          '<strong>' + totalAll + '</strong>' +
          '<span style="font-size:13px;font-weight:400;margin-left:4px">commandes</span>' +
        '</div>' +
      '</div>' +
      '</div>'
    );
  }

  // ── Render all-time chart — no per-column badges, no % rows ────────────
  function renderEvolutionAllTime(allTimeData) {
    var $noData  = $('#oc-evo-no-data');
    var $chart   = $('#oc-evo-chart');
    var $peaks   = $('#oc-evo-week-peaks');
    var $xaxis   = $('#oc-evo-xaxis');

    var points = aggregateByMonth(allTimeData);

    if (!points.length) {
      $chart.empty(); $peaks.empty(); $xaxis.empty();
      $noData.show();
      return;
    }
    $noData.hide();
    $peaks.empty();   // no per-column badges in all-time mode

    // Fill summary cards with all-time label
    fillEvoBadges(points, 'Statut dominant (tout le temps)');

    // ── Max Y value ───────────────────────────────────────────
    var maxVal = 1;
    points.forEach(function (p) {
      EVO_STATUSES.forEach(function (s) {
        if (p[s.key] > maxVal) { maxVal = p[s.key]; }
      });
    });

    // ── Dynamic layout ────────────────────────────────────────
    // Point spacing is fully dynamic — never hardcoded
    var containerW = $chart.parent().width() || 900;
    var PAD_L = 44, PAD_R = 24, PAD_T = 36, PAD_B = 52;  // slim x-axis (no % rows)
    var svgUsableW = containerW - PAD_L - PAD_R;
    var n = points.length;

    // pointSpacing = svgWidth / (dataPoints - 1), but guard n=1
    var pointSpacing = n > 1 ? svgUsableW / (n - 1) : svgUsableW;
    // Clamp: minimum 40px per point so crowded months still breathe
    pointSpacing = Math.max(40, pointSpacing);
    var W = PAD_L + (n === 1 ? pointSpacing : pointSpacing * (n - 1)) + PAD_R;
    var H = 280 + PAD_B;
    var chartW = W - PAD_L - PAD_R;
    var chartH = H - PAD_T - PAD_B;

    // Label thinning — show every Nth label to avoid overlap
    var minLabelWidth = 44;   // px — minimum space needed per label
    var maxVisibleLabels = Math.max(2, Math.floor(chartW / minLabelWidth));
    var labelStep = Math.ceil(n / maxVisibleLabels);

    // ── Reuse or create the SVG element inside the wrapper ────
    var existingSvg = $chart.find('svg')[0];
    var svg;
    if (existingSvg) {
      // Clear children, resize
      while (existingSvg.firstChild) { existingSvg.removeChild(existingSvg.firstChild); }
      existingSvg.setAttribute('width', W);
      existingSvg.setAttribute('height', H);
      existingSvg.classList.add('oc-evo-alltime-svg');
      svg = existingSvg;
    } else {
      svg = svgEl('svg', { width: W, height: H, xmlns: 'http://www.w3.org/2000/svg' });
      svg.classList.add('oc-evo-alltime-svg');
      $chart.empty().append(svg);
    }

    // ── Y-axis grid lines ─────────────────────────────────────
    [0, 0.25, 0.5, 0.75, 1].forEach(function (f) {
      var y = PAD_T + chartH * (1 - f);
      svg.appendChild(svgEl('line', { x1: PAD_L, y1: y, x2: PAD_L + chartW, y2: y,
        stroke: '#e8e8e8', 'stroke-width': 1 }));
      var tick = svgEl('text', { x: PAD_L - 6, y: y + 4,
        'text-anchor': 'end', 'font-size': 10, 'font-weight': 700, fill: '#333' });
      tick.textContent = Math.round(maxVal * f);
      svg.appendChild(tick);
    });

    // ── Bottom separator line ─────────────────────────────────
    svg.appendChild(svgEl('line', {
      x1: PAD_L, y1: PAD_T + chartH,
      x2: PAD_L + chartW, y2: PAD_T + chartH,
      stroke: '#ccc', 'stroke-width': 1
    }));

    // ── X-axis labels (month names only — no % rows) ──────────
    points.forEach(function (p, i) {
      var x = PAD_L + i * pointSpacing;
      // Vertical dashed guide
      if (i > 0) {
        svg.appendChild(svgEl('line', {
          x1: x, y1: PAD_T, x2: x, y2: PAD_T + chartH,
          stroke: '#ebebeb', 'stroke-width': 1, 'stroke-dasharray': '4 4'
        }));
      }
      // Only draw label every Nth step to avoid overlap
      if (i % labelStep === 0 || i === n - 1) {
        var lbl = svgEl('text', { x: x, y: PAD_T + chartH + 20,
          'text-anchor': 'middle', 'font-size': 11, 'font-weight': 700, fill: '#1a1a1a' });
        lbl.textContent = p.weekStart;   // e.g. "Nov 24"
        svg.appendChild(lbl);
      }
    });

    // ── Polylines + circles ───────────────────────────────────
    EVO_STATUSES.forEach(function (s) {
      var pts = points.map(function (p, i) {
        var x = PAD_L + i * pointSpacing;
        var y = PAD_T + chartH * (1 - (maxVal > 0 ? p[s.key] / maxVal : 0));
        return x + ',' + y;
      }).join(' ');

      svg.appendChild(svgEl('polyline', {
        points: pts, fill: 'none',
        stroke: s.color, 'stroke-width': 2.5,
        'stroke-linejoin': 'round', 'stroke-linecap': 'round'
      }));

      // Circles — only when pointSpacing is wide enough
      if (pointSpacing >= 20) {
        points.forEach(function (p, i) {
          var x = PAD_L + i * pointSpacing;
          var y = PAD_T + chartH * (1 - (maxVal > 0 ? p[s.key] / maxVal : 0));
          var c = svgEl('circle', { cx: x, cy: y, r: n > 36 ? 3 : 5,
            fill: s.color, stroke: '#fff', 'stroke-width': 2,
            'data-week': p.weekStart, 'data-status': s.key, 'data-val': p[s.key]
          });
          c.classList.add('oc-evo-dot-point');
          svg.appendChild(c);
        });
      }
    });

    // ── Invisible hit areas per column ────────────────────────
    var hitW = Math.max(10, Math.min(pointSpacing, 80));
    points.forEach(function (p, i) {
      var cx = PAD_L + i * pointSpacing;
      var hitRect = svgEl('rect', {
        x: cx - hitW / 2, y: PAD_T, width: hitW, height: chartH,
        fill: 'transparent', 'data-week-idx': i,
        'data-week': p.weekStart, class: 'oc-evo-hit'
      });
      EVO_STATUSES.forEach(function (s) { hitRect.setAttribute('data-' + s.key, p[s.key]); });
      hitRect.setAttribute('data-total', p.total);
      hitRect.setAttribute('data-carriers', JSON.stringify(p.carriers || {}));
      svg.appendChild(hitRect);
    });

    $xaxis.empty();

    // Attach click + wheel drill-down listeners
    attachAlltimeDrillListeners(svg, n, PAD_L, pointSpacing);

    // Tooltip — shared builder (label = month name)
    var $tip = $('#oc-evo-tooltip');
    if (!$tip.length) {
      $tip = $('<div id="oc-evo-tooltip" class="oc-kpi-tooltip" style="display:none;"></div>');
      $('body').append($tip);
    }
    $chart.off('mouseenter.evo mousemove.evo mouseleave.evo', '.oc-evo-hit');
    $chart.on('mouseenter.evo', '.oc-evo-hit', function () {
      var d = this;
      var header = d.getAttribute('data-week');
      var wData  = {
        total:    parseInt(d.getAttribute('data-total'), 10) || 0,
        carriers: JSON.parse(d.getAttribute('data-carriers') || '{}')
      };
      EVO_STATUSES.forEach(function (s) {
        wData[s.key] = parseInt(d.getAttribute('data-' + s.key), 10) || 0;
      });
      $tip.html(buildEvoTooltipHtml(header, wData)).show();
    });
    $chart.on('mousemove.evo', '.oc-evo-hit', function (e) {
      var tipH = $tip.outerHeight() + 14, tipW = $tip.outerWidth();
      var left = e.clientX - tipW / 2, top = e.clientY - tipH;
      var vw = $(window).width();
      if (left < 4) { left = 4; }
      if (left + tipW > vw - 4) { left = vw - tipW - 4; }
      if (top < 4) { top = e.clientY + 14; }
      $tip.css({ left: left + 'px', top: top + 'px', position: 'fixed' });
    });
    $chart.on('mouseleave.evo', '.oc-evo-hit', function () { $tip.hide(); });
  }

  // ── Fetch all-time data once, then cache ──────────────────────────────
  function fetchAllTimeData(callback) {
    if (allTimeEvoCache !== null) {
      // Already fetched (or failed) — use cache
      callback(allTimeEvoCache);
      return;
    }

    // Show loading indicator
    var $chart = $('#oc-evo-chart');
    $chart.html(
      '<div style="display:flex;align-items:center;justify-content:center;' +
      'height:200px;color:#888;font-size:14px;">' +
      '<span>&#8987; Chargement des données historiques&hellip;</span>' +
      '</div>'
    );

    $.ajax({ url: ajaxUrl, method: 'POST', dataType: 'json',
      data: { ajax: 1, action: 'getAllTimeEvolutionData' }
    }).done(function (resp) {
      if (resp && resp.success && resp.data) {
        allTimeEvoCache = resp.data;
      } else {
        allTimeEvoCache = false;   // mark as errored so we don't re-fetch
      }
      callback(allTimeEvoCache);
    }).fail(function () {
      allTimeEvoCache = false;
      callback(false);
    });
  }

  // ── Show error inside chart area ──────────────────────────────────────
  function showEvoChartError(msg) {
    $('#oc-evo-chart').html(
      '<div style="display:flex;align-items:center;justify-content:center;' +
      'height:160px;color:#c0392b;font-size:13px;gap:8px;">' +
      '<span>&#9888; ' + (msg || 'Erreur lors du chargement des donn\u00e9es.') + '</span>' +
      '</div>'
    );
  }

  // ═══════════════════════════════════════════════════════════
  //  Drill-down — all-time ➜ weekly view for a single month
  // ═══════════════════════════════════════════════════════════

  var EVO_TITLE_BASE = 'Évolution des statuts par semaine';

  // Sets the h3 title with an optional highlighted month suffix.
  function setEvoTitle(monthLabel) {
    var $h = $('#oc-evo-title');
    if (monthLabel) {
      $h.html(EVO_TITLE_BASE + ' — <span class="oc-evo-title-month">' + monthLabel + '</span>');
    } else {
      $h.text(EVO_TITLE_BASE);
    }
  }

  // aggregateWeeksFromCache — same Monday-start bucketing as aggregateByWeek,
  // works on a copy of monthEntry.days so the cache is never mutated.
  // Output shape is IDENTICAL to aggregateByWeek(): [{weekStart, en_cours, livree, annulee, livraison_annulee, total}].
  function aggregateWeeksFromCache(monthEntry) {
    var days = (monthEntry && monthEntry.days) ? monthEntry.days.slice() : [];
    var weeks = {};
    var weekKeys = [];
    // Accumulate raw carrier counts per week: wk => group => name => count
    var weekCarrierRaw = {};

    days.forEach(function (d) {
      var dt  = new Date(d.date);
      var dow = (dt.getDay() + 6) % 7;   // Mon=0 … Sun=6
      var mon = new Date(dt);
      mon.setDate(dt.getDate() - dow);
      var wk = mon.toISOString().slice(0, 10);

      if (!weeks[wk]) {
        weeks[wk] = { weekStart: wk, en_cours: 0, livree: 0, annulee: 0, livraison_annulee: 0, total: 0, carriers: {} };
        weekKeys.push(wk);
        weekCarrierRaw[wk] = {};
      }

      EVO_STATUSES.forEach(function (s) {
        weeks[wk][s.key] += parseInt(d[s.key]) || 0;
      });
      var dayTotal = EVO_STATUSES.reduce(function (acc, s) { return acc + (parseInt(d[s.key]) || 0); }, 0);
      weeks[wk].total += dayTotal;

      // Accumulate per-day carrier data into this week's raw bucket
      var dayCarriers = d.carriers || {};
      ['livree', 'livraison_annulee'].forEach(function (grp) {
        var arr = dayCarriers[grp] || [];
        arr.forEach(function (entry) {
          if (!weekCarrierRaw[wk][grp]) { weekCarrierRaw[wk][grp] = {}; }
          weekCarrierRaw[wk][grp][entry.name] = (weekCarrierRaw[wk][grp][entry.name] || 0) + (entry.count || 0);
        });
      });
    });

    // Normalise raw counts → percent arrays (same structure as month-mode carriers)
    weekKeys.forEach(function (wk) {
      var out = {};
      ['livree', 'livraison_annulee'].forEach(function (grp) {
        var counts = weekCarrierRaw[wk][grp] || {};
        var names  = Object.keys(counts);
        if (!names.length) { return; }
        var total  = names.reduce(function (acc, n) { return acc + counts[n]; }, 0);
        var arr    = names.map(function (n) {
          return { name: n, count: counts[n], percent: total > 0 ? Math.round(counts[n] / total * 100) : 0 };
        });
        arr.sort(function (a, b) { return b.count - a.count; });
        out[grp] = arr;
      });
      weeks[wk].carriers = out;
    });

    return weekKeys.map(function (k) { return weeks[k]; });
  }

  // drillIntoMonth — enter drilled state from alltime view.
  function drillIntoMonth(monthIndex) {
    if (!allTimeEvoCache || !allTimeEvoCache.months) { return; }
    var monthEntry = allTimeEvoCache.months[monthIndex];
    if (!monthEntry) { return; }

    currentViewState  = 'drilled';
    drilledMonthIndex = monthIndex;

    // UI: show Retour, update title
    $('#oc-evo-back').show();
    setEvoTitle(monthEntry.label);

    // Aggregate weeks from cache (no network)
    var weeks = aggregateWeeksFromCache(monthEntry);

    // Badges: drilled month totals only
    fillEvoBadges(weeks, 'Statut dominant — ' + monthEntry.label);

    // Animate: fade → render weekly view → LTR draw
    cancelEvoAnimation();
    evoFadeOutChart(200, function () {
      // renderEvolutionChart expects data.daily — build a synthetic data obj
      // by passing weeks directly to a thin wrapper that bypasses AJAX
      renderEvolutionChartFromWeeks(weeks);
      var polylines = $('#oc-evo-chart svg polyline').toArray();
      animatePolylinesLTR(polylines, 600);
    });
  }

  // Thin, non-AJAX renderer: takes pre-aggregated weeks exactly like
  // the body of renderEvolutionChart after aggregateByWeek(), but skips
  // the AJAX/daily path entirely.  Shares ALL existing SVG drawing code.
  function renderEvolutionChartFromWeeks(weeks) {
    var $noData  = $('#oc-evo-no-data');
    var $chart   = $('#oc-evo-chart');
    var $xaxis   = $('#oc-evo-xaxis');
    var $overall = $('#oc-evo-peak-overall');

    if (!weeks.length) {
      $chart.empty(); $xaxis.empty(); $overall.empty();
      $noData.show();
      return;
    }
    $noData.hide();

    // ── Max value ────────────────────────────────────────────
    var maxVal = 1;
    weeks.forEach(function (w) {
      EVO_STATUSES.forEach(function (s) { if (w[s.key] > maxVal) { maxVal = w[s.key]; } });
    });

    // SVG dimensions — compact (no % rows, no badges)
    var COL_W   = Math.max(120, Math.floor(($chart.parent().width() - 44 - 24) / weeks.length));
    var W       = 44 + weeks.length * COL_W + 24;
    var XAXIS_H = 52;
    var H       = 260 + XAXIS_H;
    var PAD     = { top: 36, right: 24, bottom: XAXIS_H, left: 44 };
    var chartW  = W - PAD.left - PAD.right;
    var chartH  = H - PAD.top - PAD.bottom;

    var svg = svgEl('svg', { width: W, height: H, xmlns: 'http://www.w3.org/2000/svg' });

    // Grid lines
    [0, 0.25, 0.5, 0.75, 1].forEach(function (f) {
      var y = PAD.top + chartH * (1 - f);
      svg.appendChild(svgEl('line', { x1: PAD.left, y1: y, x2: PAD.left + chartW, y2: y,
        stroke: '#e8e8e8', 'stroke-width': 1 }));
      var tick = svgEl('text', { x: PAD.left - 6, y: y + 4,
        'text-anchor': 'end', 'font-size': 10, 'font-weight': 700, fill: '#333' });
      tick.textContent = Math.round(maxVal * f);
      svg.appendChild(tick);
    });

    // X-axis separator + S-label + date (no % rows)
    svg.appendChild(svgEl('line', {
      x1: PAD.left, y1: PAD.top + chartH, x2: PAD.left + chartW, y2: PAD.top + chartH,
      stroke: '#ccc', 'stroke-width': 1
    }));
    weeks.forEach(function (w, i) {
      var cx = PAD.left + (i + 0.5) * COL_W;
      var sepX = PAD.left + i * COL_W;
      var baseY = PAD.top + chartH + 20;
      if (i > 0) {
        svg.appendChild(svgEl('line', { x1: sepX, y1: PAD.top, x2: sepX, y2: PAD.top + chartH,
          stroke: '#ebebeb', 'stroke-width': 1, 'stroke-dasharray': '5 4' }));
      }
      var lbl = svgEl('text', { x: cx, y: baseY, 'text-anchor': 'middle',
        'font-size': 13, 'font-weight': 700, fill: '#1a1a1a' });
      lbl.textContent = 'S' + (i + 1);
      svg.appendChild(lbl);
      var dt = new Date(w.weekStart);
      var dayStr = ('0' + dt.getDate()).slice(-2) + '/' + ('0' + (dt.getMonth() + 1)).slice(-2);
      var sub = svgEl('text', { x: cx, y: baseY + 14, 'text-anchor': 'middle',
        'font-size': 10, 'font-weight': 600, fill: '#555' });
      sub.textContent = dayStr;
      svg.appendChild(sub);
    });

    // Polylines + circles
    EVO_STATUSES.forEach(function (s) {
      var pts = weeks.map(function (w, i) {
        return (PAD.left + (i + 0.5) * COL_W) + ',' +
               (PAD.top + chartH * (1 - (maxVal > 0 ? w[s.key] / maxVal : 0)));
      }).join(' ');
      svg.appendChild(svgEl('polyline', { points: pts, fill: 'none', stroke: s.color,
        'stroke-width': 2.5, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
      weeks.forEach(function (w, i) {
        var x = PAD.left + (i + 0.5) * COL_W;
        var y = PAD.top + chartH * (1 - (maxVal > 0 ? w[s.key] / maxVal : 0));
        var c = svgEl('circle', { cx: x, cy: y, r: 5, fill: s.color,
          stroke: '#fff', 'stroke-width': 2, 'data-week': w.weekStart,
          'data-status': s.key, 'data-val': w[s.key] });
        c.classList.add('oc-evo-dot-point');
        svg.appendChild(c);
      });
    });

    // Hit rects — store carriers as JSON for tooltip
    weeks.forEach(function (w, i) {
      var hr = svgEl('rect', { x: PAD.left + i * COL_W, y: PAD.top,
        width: COL_W, height: chartH, fill: 'transparent',
        'data-week-idx': i, 'data-week': w.weekStart, class: 'oc-evo-hit' });
      EVO_STATUSES.forEach(function (s) { hr.setAttribute('data-' + s.key, w[s.key]); });
      hr.setAttribute('data-total', w.total);
      hr.setAttribute('data-carriers', JSON.stringify(w.carriers || {}));
      svg.appendChild(hr);
    });

    // Per-week dominant status badges (above each column)
    var peakHtml = '<div class="oc-evo-wpeak-row" style="width:' + W + 'px;padding-left:' + PAD.left + 'px">';
    weeks.forEach(function (w) {
      var wPeak = EVO_STATUSES[0];
      EVO_STATUSES.forEach(function (s) { if (w[s.key] > w[wPeak.key]) { wPeak = s; } });
      if (w.total === 0) { peakHtml += '<div class="oc-evo-wpeak-cell" style="width:' + COL_W + 'px;flex:none"></div>'; return; }
      var pct = Math.round(w[wPeak.key] / w.total * 100);
      peakHtml += '<div class="oc-evo-wpeak-cell" style="width:' + COL_W + 'px;flex:none">' +
        '<span class="oc-evo-wpeak-badge" style="border-color:' + wPeak.color + ';color:' + wPeak.color + '">' +
        '<span class="oc-evo-dot-sm" style="background:' + wPeak.color + '"></span>' +
        wPeak.label + ' <strong style="margin-left:4px">' + pct + '%</strong></span></div>';
    });
    peakHtml += '</div>';
    $('#oc-evo-week-peaks').html(peakHtml);

    $chart.empty().append(svg);
    $xaxis.empty();

    // Tooltip re-wire (S1/S2 label)
    var $tip = $('#oc-evo-tooltip');
    if (!$tip.length) {
      $tip = $('<div id="oc-evo-tooltip" class="oc-kpi-tooltip" style="display:none;"></div>');
      $('body').append($tip);
    }
    $chart.off('mouseenter.evo mousemove.evo mouseleave.evo', '.oc-evo-hit');
    $chart.on('mouseenter.evo', '.oc-evo-hit', function () {
      var d = this;
      var idx    = parseInt(d.getAttribute('data-week-idx'), 10);
      var wDate  = d.getAttribute('data-week');
      var dt     = new Date(wDate);
      var dayStr = ('0' + dt.getDate()).slice(-2) + '/' + ('0' + (dt.getMonth() + 1)).slice(-2);
      var header = 'S' + (idx + 1) + ' \u2014 ' + dayStr;
      var wData  = {
        total:    parseInt(d.getAttribute('data-total'), 10) || 0,
        carriers: JSON.parse(d.getAttribute('data-carriers') || '{}')
      };
      EVO_STATUSES.forEach(function (s) {
        wData[s.key] = parseInt(d.getAttribute('data-' + s.key), 10) || 0;
      });
      $tip.html(buildEvoTooltipHtml(header, wData)).show();
    });
    $chart.on('mousemove.evo', '.oc-evo-hit', function (e) {
      var tipH = $tip.outerHeight() + 14, tipW = $tip.outerWidth();
      var left = e.clientX - tipW / 2, top = e.clientY - tipH, vw = $(window).width();
      if (left < 4) { left = 4; }
      if (left + tipW > vw - 4) { left = vw - tipW - 4; }
      if (top < 4) { top = e.clientY + 14; }
      $tip.css({ left: left + 'px', top: top + 'px', position: 'fixed' });
    });
    $chart.on('mouseleave.evo', '.oc-evo-hit', function () { $tip.hide(); });
  }

  // exitDrillDown — return to alltime monthly view from drilled state.
  function exitDrillDown() {
    var exitedIndex = drilledMonthIndex;
    currentViewState  = 'alltime';
    drilledMonthIndex = -1;

    // UI: hide Retour, restore title
    $('#oc-evo-back').hide();
    setEvoTitle(null);

    // Revert badges to full all-time
    var allPoints = aggregateByMonth(allTimeEvoCache);
    fillEvoBadges(allPoints, 'Statut dominant (tout le temps)');

    // Animate
    cancelEvoAnimation();
    evoFadeOutChart(200, function () {
      renderEvolutionAllTime(allTimeEvoCache);
      // Flash the exited month label on the X-axis
      if (exitedIndex >= 0) { flashAtimeLabel(exitedIndex); }
      var polylines = $('#oc-evo-chart svg polyline').toArray();
      animatePolylinesLTR(polylines, 600);
    });
  }

  // Briefly highlight the x-axis label of the month we just exited.
  function flashAtimeLabel(monthIndex) {
    var svgEl2 = $('#oc-evo-chart svg')[0];
    if (!svgEl2) { return; }
    // X-axis month labels are <text> elements whose text matches the month label
    var label = allTimeEvoCache.months[monthIndex] && allTimeEvoCache.months[monthIndex].label;
    if (!label) { return; }
    var texts = svgEl2.querySelectorAll('text');
    var target = null;
    for (var i = 0; i < texts.length; i++) {
      if (texts[i].textContent.trim() === label) { target = texts[i]; break; }
    }
    if (!target) { return; }
    target.setAttribute('fill', '#e67e22');
    target.setAttribute('font-size', '13');
    setTimeout(function () {
      target.setAttribute('fill', '#1a1a1a');
      target.setAttribute('font-size', '11');
    }, 800);
  }

  // Attach click + wheel drill-down listeners to the SVG in all-time mode.
  // Always removes old listeners first to prevent stacking.
  function attachAlltimeDrillListeners(svgDom, n, PAD_L, pointSpacing) {
    // Store for exit-flash indexing
    allTimePointSpacing = pointSpacing;

    // Helper: given clientX, return closest month index or -1 if outside hit zone
    function hitIndex(clientX) {
      var svgRect = svgDom.getBoundingClientRect();
      var relX = clientX - svgRect.left - PAD_L;
      var idx  = Math.round(relX / pointSpacing);
      if (idx < 0 || idx >= n) { return -1; }
      var dist = Math.abs(relX - idx * pointSpacing);
      return dist <= pointSpacing / 2 ? idx : -1;
    }

    $(svgDom).off('click.alldrill wheel.alldrill');

    $(svgDom).on('click.alldrill', function (e) {
      if (currentViewState !== 'alltime') { return; }
      var idx = hitIndex(e.clientX);
      if (idx < 0) { return; }
      drillIntoMonth(idx);
    });

    $(svgDom).on('wheel.alldrill', function (e) {
      if (currentViewState !== 'alltime' && currentViewState !== 'drilled') { return; }
      var oe = e.originalEvent;
      var delta = oe.deltaY;

      // ── Pinch gesture (trackpad): ctrlKey === true ────────────────────
      if (oe.ctrlKey) {
        e.preventDefault();   // always prevent browser zoom on pinch over SVG
        if (Math.abs(delta) <= 30) { return; }  // micro-pinch threshold
        // Pinch-in (fingers together, delta > 0) → exit drill-down
        if (delta > 30 && currentViewState === 'drilled') {
          exitDrillDown();
        }
        // Pinch-out (fingers apart, delta < -30) → drill into hovered month
        else if (delta < -30 && currentViewState === 'alltime') {
          var idx = hitIndex(e.clientX);
          if (idx >= 0) { drillIntoMonth(idx); }
        }
        return;
      }

      // ── Regular scroll ────────────────────────────────────────────────
      if (Math.abs(delta) <= 30) { return; }   // micro-scroll threshold
      e.preventDefault();

      // Scroll DOWN (delta > 30): drill into month (alltime only)
      if (delta > 30 && currentViewState === 'alltime') {
        var idx2 = hitIndex(e.clientX);
        if (idx2 >= 0) { drillIntoMonth(idx2); }
      }
      // Scroll UP (delta < -30): exit drill-down (drilled only)
      else if (delta < -30 && currentViewState === 'drilled') {
        exitDrillDown();
      }
    });
  }

  // ‹ Retour button
  $('#oc-evo-back').on('click', function () {
    if (currentViewState === 'drilled') { exitDrillDown(); }
  });

  // ═══════════════════════════════════════════════════════════
  //  Animation utilities — fade out ➜ render ➜ draw LTR
  // ═══════════════════════════════════════════════════════════

  // Token-based cancellation: every new transition increments the token.
  // Pending setTimeout callbacks and rAF loops check their captured token
  // against the current one and abort if they differ.
  var evoAnim = { token: 0, rafId: null };

  function cancelEvoAnimation() {
    evoAnim.token++;                            // invalidate all pending callbacks
    if (evoAnim.rafId) {
      cancelAnimationFrame(evoAnim.rafId);
      evoAnim.rafId = null;
    }
    // Snap opacity back so the new transition starts from 1
    $('#oc-evo-chart').css({ transition: 'none', opacity: '1' });
  }

  // Easing — easeInOutQuart (pure JS, no library)
  function easeInOutQuart(t) {
    return t < 0.5 ? 8 * t * t * t * t : 1 - Math.pow(-2 * t + 2, 4) / 2;
  }

  // Fade out the chart wrapper over `duration` ms using CSS transition,
  // then call `cb` — unless the transition was cancelled in the meantime.
  function evoFadeOutChart(duration, cb) {
    var token = evoAnim.token;
    var $chart = $('#oc-evo-chart');
    $chart.css({ transition: 'opacity ' + duration + 'ms ease', opacity: '0' });
    setTimeout(function () {
      if (evoAnim.token !== token) { return; }  // cancelled — bail
      $chart.css({ transition: 'none', opacity: '1' });
      cb();
    }, duration);
  }

  // Animate all four polylines left-to-right simultaneously using
  // stroke-dashoffset + rAF + easeInOutQuart.  All lines share startTime
  // so they draw in perfect sync.
  function animatePolylinesLTR(polylines, duration) {
    if (!polylines.length) { return; }
    var token = evoAnim.token;

    // Prepare each polyline: measure total length, set dash
    var lengths = polylines.map(function (pl) {
      var len = (pl.getTotalLength ? pl.getTotalLength() : 0) || 1;
      pl.style.strokeDasharray  = len;
      pl.style.strokeDashoffset = len;
      return len;
    });

    var startTime = null;

    function frame(ts) {
      if (evoAnim.token !== token) { return; }  // cancelled
      if (!startTime) { startTime = ts; }
      var elapsed = ts - startTime;
      var progress = Math.min(elapsed / duration, 1);
      var eased = easeInOutQuart(progress);

      polylines.forEach(function (pl, i) {
        pl.style.strokeDashoffset = lengths[i] * (1 - eased);
      });

      if (progress < 1) {
        evoAnim.rafId = requestAnimationFrame(frame);
      } else {
        // Clean up dash properties so they don't interfere later
        polylines.forEach(function (pl) {
          pl.style.strokeDasharray  = '';
          pl.style.strokeDashoffset = '';
        });
        evoAnim.rafId = null;
      }
    }

    evoAnim.rafId = requestAnimationFrame(frame);
  }

  // Helper: render then kick off the LTR animation
  function renderAndAnimate(renderFn) {
    renderFn();
    var polylines = $('#oc-evo-chart svg polyline').toArray();
    animatePolylinesLTR(polylines, 600);
  }

  // ── Toggle button wiring (with animation) ────────────────────────────
  $('#oc-evo-view-toggle').on('click', '.oc-evo-toggle-btn', function () {
    var view = $(this).data('view');
    if (view === currentViewState) { return; }
    // From drilled state, clicking a toggle goes directly to that mode
    currentViewState = view;
    drilledMonthIndex = -1;
    $('#oc-evo-back').hide();
    setEvoTitle(null);

    // Update button active state immediately
    $('#oc-evo-view-toggle .oc-evo-toggle-btn').removeClass('active');
    $(this).addClass('active');

    // Cancel any in-flight animation, then start new transition
    cancelEvoAnimation();

    if (view === 'alltime') {
      $('#oc-evo-month-controls').hide();

      if (allTimeEvoCache !== null) {
        // Data already cached (or errored) — fade then render
        evoFadeOutChart(200, function () {
          if (allTimeEvoCache) {
            renderAndAnimate(function () { renderEvolutionAllTime(allTimeEvoCache); });
          } else {
            showEvoChartError();
          }
        });
      } else {
        // First time: show loader immediately (same synchronous tick as the click)
        // so the toggle never feels unresponsive.
        $('#oc-evo-chart').html(
          '<div style="display:flex;align-items:center;justify-content:center;' +
          'height:200px;color:#888;font-size:14px;">' +
          '<span>&#8987; Chargement des données historiques&hellip;</span>' +
          '</div>'
        );
        // capturedToken lets us bail if the user toggles away before the fetch completes
        var capturedToken = evoAnim.token;
        $.ajax({ url: ajaxUrl, method: 'POST', dataType: 'json',
          data: { ajax: 1, action: 'getAllTimeEvolutionData' }
        }).done(function (resp) {
          if (evoAnim.token !== capturedToken) { return; }   // user navigated away
          if (resp && resp.success && resp.data) {
            allTimeEvoCache = resp.data;
          } else {
            allTimeEvoCache = false;
          }
          // Loader is still visible — fade it out then render
          evoFadeOutChart(200, function () {
            if (allTimeEvoCache) {
              renderAndAnimate(function () { renderEvolutionAllTime(allTimeEvoCache); });
            } else {
              showEvoChartError();
            }
          });
        }).fail(function () {
          if (evoAnim.token !== capturedToken) { return; }
          allTimeEvoCache = false;
          showEvoChartError();
        });
      }

    } else {
      // Ce mois
      $('#oc-evo-month-controls').show();
      var ym = $('#oc-evo-month').val();

      evoFadeOutChart(200, function () {
        if (ym) {
          // Inline AJAX (mirrors fetchEvoForMonth but wires animation on completion)
          var capturedToken = evoAnim.token;
          var parts   = ym.split('-');
          var year    = parseInt(parts[0], 10);
          var month   = parseInt(parts[1], 10);
          var from    = ym + '-01';
          var lastDay = new Date(year, month, 0).getDate();
          var to      = ym + '-' + ('0' + lastDay).slice(-2);

          $.ajax({ url: ajaxUrl, method: 'POST', dataType: 'json',
            data: { ajax: 1, action: 'getKpiData', date_from: from, date_to: to }
          }).done(function (resp) {
            if (evoAnim.token !== capturedToken) { return; }
            if (resp && resp.success && resp.data) {
              lastKpiData = resp.data;
              renderAndAnimate(function () { renderEvolutionChart(resp.data); });
            }
          });

        } else if (lastKpiData && lastKpiData.daily) {
          renderAndAnimate(function () { renderEvolutionChart(lastKpiData); });
        }
      });
    }
  });


});





