/**
 * psorderchart-radar.js — Radar Stratégique tab (Panel 1, 2, 3)
 * Scoped entirely to #oc-tab-radar. Does not touch any other tab's JS.
 */
(function ($) {
  'use strict';

  // ── Palette for trajectory lines (up to 10 products) ─────────────────────
  var LINE_COLORS = ['#1976d2','#e53935','#43a047','#fb8c00','#8e24aa',
                     '#00897b','#f4511e','#6d4c41','#039be5','#546e7a'];

  // ── Local-storage key for digest config ──────────────────────────────────
  var LS_KEY = 'psorderchart_radar_config_v1';

  // ── State ─────────────────────────────────────────────────────────────────
  var radarReady       = false;  // has the tab been initialised?
  var productPayload   = null;   // cached product payload
  var activeWeeks      = 8;
  var activeMetric     = 'orders';
  var trajPayload      = null;   // last trajectory AJAX response

  // ── Helpers ───────────────────────────────────────────────────────────────
  function esc(v) {
    return String(v == null ? '' : v)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;')
      .replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
  }
  function fmt(v, decimals) {
    var n = parseFloat(v);
    return isNaN(n) ? '-' : n.toFixed(decimals == null ? 1 : decimals);
  }
  function loadConfig() {
    try { return JSON.parse(localStorage.getItem(LS_KEY) || 'null') || {}; }
    catch (e) { return {}; }
  }
  function saveConfig(cfg) {
    try { localStorage.setItem(LS_KEY, JSON.stringify(cfg)); } catch (e) {}
  }

  // ─────────────────────────────────────────────────────────────────────────
  // PANEL 1 — Matrice de Performance (SVG bubble chart)
  // ─────────────────────────────────────────────────────────────────────────
  function renderMatrix(products, thVol, thGrowth, minRev) {
    var $wrap = $('#oc-matrix-chart');
    $wrap.empty();
    $('#oc-matrix-no-data').hide();

    // Filter and prepare data
    var pts = [];
    (products || []).forEach(function (p) {
      var vol = parseFloat(p.volume_7d_per_day || 0);
      var rev = parseFloat(p.revenue || 0);
      var gr  = (p.orders_growth_pct == null) ? 0 : parseFloat(p.orders_growth_pct);
      if (rev < minRev) { return; }
      pts.push({
        name:     String(p.name || ''),
        vol:      vol,
        growth:   gr,
        revenue:  rev,
        cat:      String(p.status_category || 'test'),
        orders:   parseInt(p.orders_count || 0, 10),
        baseline: parseFloat(p.baseline_per_day_global || 0),
        signal:   String(p.signal_label || ''),
        manual:   String(p.manual_status || ''),
      });
    });

    if (!pts.length) {
      $('#oc-matrix-no-data').show();
      return;
    }

    // Chart geometry
    var W = $wrap.width() || 700;
    var H = 380;
    var ML = 60, MR = 20, MT = 30, MB = 50;
    var CW = W - ML - MR;
    var CH = H - MT - MB;

    // Axis extents
    var maxVol    = Math.max.apply(null, pts.map(function (p) { return p.vol; })) * 1.25;
    var maxGrowth = Math.max.apply(null, pts.map(function (p) { return p.growth; }));
    var minGrowth = Math.min.apply(null, pts.map(function (p) { return p.growth; }));
    maxVol    = Math.max(maxVol, thVol * 1.5, 0.5);
    maxGrowth = Math.max(maxGrowth, thGrowth * 1.5, 30);
    minGrowth = Math.min(minGrowth, -30);

    var maxRev = Math.max.apply(null, pts.map(function (p) { return p.revenue; }));

    function scaleX(v) { return ML + (v / maxVol) * CW; }
    function scaleY(v) { return MT + ((maxGrowth - v) / (maxGrowth - minGrowth)) * CH; }
    function bubbleR(rev) {
      if (maxRev <= 0) { return 8; }
      return Math.max(6, Math.min(26, Math.sqrt(rev / maxRev) * 26));
    }
    function catColor(cat) {
      if (cat === 'scaling') { return '#28a745'; }
      if (cat === 'under')   { return '#dc3545'; }
      return '#6c757d';
    }

    // SVG builder
    var svgNS = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    svg.setAttribute('width', W);
    svg.setAttribute('height', H);

    function el(tag, attrs, text) {
      var e = document.createElementNS(svgNS, tag);
      for (var k in attrs) { e.setAttribute(k, attrs[k]); }
      if (text != null) { e.textContent = text; }
      return e;
    }

    // Grid lines & axes
    var gridColor = '#e0e0e0';
    var axisColor = '#999';

    // Y=0 line (zero-growth horizontal)
    var y0 = scaleY(0);
    svg.appendChild(el('line', {x1:ML,y1:y0,x2:ML+CW,y2:y0,stroke:'#bbb','stroke-width':1,'stroke-dasharray':'4,3'}));

    // Threshold lines
    var thVolX = scaleX(thVol);
    svg.appendChild(el('line', {x1:thVolX,y1:MT,x2:thVolX,y2:MT+CH,stroke:'#aaa','stroke-width':1.5,'stroke-dasharray':'6,4'}));
    var thGrowthY = scaleY(thGrowth);
    svg.appendChild(el('line', {x1:ML,y1:thGrowthY,x2:ML+CW,y2:thGrowthY,stroke:'#aaa','stroke-width':1.5,'stroke-dasharray':'6,4'}));

    // Quadrant tint backgrounds (subtle)
    var quadrants = [
      {x:thVolX, y:MT,        w:ML+CW-thVolX, h:thGrowthY-MT,     fill:'rgba(40,167,69,0.04)',  label:'À scaler',  lx:thVolX+8,   ly:MT+14},
      {x:ML,     y:MT,        w:thVolX-ML,    h:thGrowthY-MT,     fill:'rgba(23,162,184,0.04)', label:'Potentiel', lx:ML+6,       ly:MT+14},
      {x:thVolX, y:thGrowthY, w:ML+CW-thVolX, h:MT+CH-thGrowthY, fill:'rgba(253,126,20,0.04)', label:'En déclin', lx:thVolX+8,   ly:MT+CH-6},
      {x:ML,     y:thGrowthY, w:thVolX-ML,    h:MT+CH-thGrowthY, fill:'rgba(220,53,69,0.04)',  label:'À revoir',  lx:ML+6,       ly:MT+CH-6},
    ];
    quadrants.forEach(function (q) {
      if (q.w > 0 && q.h > 0) {
        svg.appendChild(el('rect', {x:q.x, y:q.y, width:q.w, height:q.h, fill:q.fill}));
        svg.appendChild(el('text', {x:q.lx, y:q.ly, 'font-size':10, 'font-weight':700,
          fill:'#999', 'text-transform':'uppercase', 'letter-spacing':0.3}, q.label));
      }
    });

    // X axis ticks
    var xTicks = 5;
    for (var xi = 0; xi <= xTicks; xi++) {
      var xv = (maxVol / xTicks) * xi;
      var xx = scaleX(xv);
      svg.appendChild(el('line', {x1:xx,y1:MT+CH,x2:xx,y2:MT+CH+4,stroke:axisColor,'stroke-width':1}));
      svg.appendChild(el('text', {x:xx,y:MT+CH+16,'text-anchor':'middle','font-size':9,fill:'#888'}, fmt(xv,1)));
    }
    // Y axis ticks
    var yTicks = 5;
    var yRange = maxGrowth - minGrowth;
    for (var yi = 0; yi <= yTicks; yi++) {
      var yv = minGrowth + (yRange / yTicks) * yi;
      var yy = scaleY(yv);
      svg.appendChild(el('line', {x1:ML-4,y1:yy,x2:ML,y2:yy,stroke:axisColor,'stroke-width':1}));
      svg.appendChild(el('text', {x:ML-7,y:yy+4,'text-anchor':'end','font-size':9,fill:'#888'}, fmt(yv,0)+'%'));
    }
    // Axis labels
    svg.appendChild(el('text', {x:ML+CW/2, y:H-4, 'text-anchor':'middle','font-size':10,'font-weight':600,fill:'#666'}, 'Volume (cmd/j - 7j)'));
    var ylabel = el('text', {x:12, y:MT+CH/2, 'text-anchor':'middle','font-size':10,'font-weight':600,fill:'#666',transform:'rotate(-90 12 '+(MT+CH/2)+')'}, 'Croissance (%)');
    svg.appendChild(ylabel);

    // Bubbles — store ref to each circle's product data for tooltip
    var bubbleEls = [];
    pts.forEach(function (p) {
      var cx = scaleX(p.vol);
      var cy = scaleY(p.growth);
      var r  = bubbleR(p.revenue);
      var col = catColor(p.cat);

      var circle = el('circle', {
        cx: cx, cy: cy, r: r,
        fill: col, 'fill-opacity': 0.75,
        stroke: col, 'stroke-width': 1.5,
        style: 'cursor:pointer;'
      });
      svg.appendChild(circle);

      // Product name label (clipped to right or left of bubble)
      var labelX = cx + r + 3;
      var anchor = 'start';
      if (labelX + 80 > W) { labelX = cx - r - 3; anchor = 'end'; }
      var label = el('text', {
        x: labelX, y: cy + 4,
        'text-anchor': anchor,
        'font-size': 10, fill: '#333',
        'pointer-events': 'none'
      }, p.name.length > 18 ? p.name.substring(0,16)+'…' : p.name);
      svg.appendChild(label);

      bubbleEls.push({el: circle, data: p, cx: cx, cy: cy});
    });

    $wrap.append(svg);

    // Tooltip behaviour
    var $tip = $('#oc-matrix-tooltip');
    $(svg).on('mousemove', function (e) {
      var rect = svg.getBoundingClientRect();
      var mx = e.clientX - rect.left;
      var my = e.clientY - rect.top;
      var hit = null;
      var bestDist = Infinity;
      bubbleEls.forEach(function (b) {
        var dx = b.cx - mx, dy = b.cy - my;
        var dist = Math.sqrt(dx*dx + dy*dy);
        if (dist < 36 && dist < bestDist) { bestDist = dist; hit = b; }
      });
      if (hit) {
        var p = hit.data;
        $tip.html(
          '<strong>' + esc(p.name) + '</strong>' +
          '<hr style="margin:4px 0;border-color:rgba(255,255,255,0.2)">' +
          'Vol. 7j&nbsp;: <strong>' + fmt(p.vol,2) + '</strong> cmd/j<br>' +
          'Réf. globale&nbsp;: <strong>' + fmt(p.baseline,2) + '</strong> cmd/j<br>' +
          'Croissance&nbsp;: <strong>' + (p.growth >= 0 ? '+' : '') + fmt(p.growth,1) + '%</strong><br>' +
          'Revenue&nbsp;: <strong>' + fmt(p.revenue,2) + '</strong><br>' +
          'Commandes&nbsp;: <strong>' + p.orders + '</strong><br>' +
          'Signal&nbsp;: <strong>' + esc(p.signal) + '</strong>' +
          (p.manual ? '<br>Statut manuel&nbsp;: <strong>' + esc(p.manual) + '</strong>' : '')
        );
        var tipW = $tip.outerWidth(), tipH = $tip.outerHeight() + 12;
        var left = e.clientX - tipW / 2;
        var top  = e.clientY - tipH;
        if (left < 10) { left = 10; }
        if (left + tipW > $(window).width() - 10) { left = $(window).width() - tipW - 10; }
        if (top < 10) { top = e.clientY + 14; }
        $tip.css({left: left+'px', top: top+'px'}).show();
      } else {
        $tip.hide();
      }
    }).on('mouseleave', function () { $tip.hide(); });
  }

  // ─────────────────────────────────────────────────────────────────────────
  // PANEL 2 — Trajectoires Produits (multi-line SVG chart)
  // ─────────────────────────────────────────────────────────────────────────
  function buildProductCheckboxes(products) {
    var $list = $('#oc-traj-product-list');
    $list.empty();
    if (!products || !products.length) {
      $list.html('<em style="color:#999;font-size:12px;">Aucun produit disponible</em>');
      return;
    }
    products.slice(0, 50).forEach(function (p, idx) {
      var color = LINE_COLORS[idx % LINE_COLORS.length];
      var $label = $('<label class="oc-traj-check-label"></label>');
      var $cb = $('<input type="checkbox">').attr('data-pid', p.id_product);
      var $dot = $('<span class="oc-traj-cb-dot"></span>').css('background', color);
      $label.append($cb).append($dot).append(document.createTextNode(esc(p.name || ('#'+p.id_product))));
      $list.append($label);
    });
  }

  function renderTrajChart(payload, metric) {
    var $chartDiv  = $('#oc-traj-chart');
    var $xaxis     = $('#oc-traj-xaxis');
    var $legend    = $('#oc-traj-legend');
    var $wrap      = $('#oc-traj-chart-wrap');
    var $noData    = $('#oc-traj-no-data');

    $chartDiv.empty(); $xaxis.empty(); $legend.empty();

    var weeks  = payload.weeks || [];
    var series = payload.series || {};
    var names  = payload.products || {};

    if (!weeks.length || !Object.keys(series).length) {
      $wrap.hide(); $noData.show(); return;
    }

    $wrap.show(); $noData.hide();

    // Collect all values for the chosen metric
    var allVals = [];
    var pidList = Object.keys(series);
    pidList.forEach(function (pid) {
      (series[pid] || []).forEach(function (pt) {
        var v = metric === 'revenue' ? pt.revenue : (metric === 'volume' ? pt.volume : pt.orders);
        allVals.push(v);
      });
    });

    var maxVal = Math.max.apply(null, allVals);
    if (maxVal <= 0) { maxVal = 1; }

    // SVG geometry
    var W = $chartDiv.width() || 700;
    var H = 320;
    var ML = 48, MR = 16, MT = 16, MB = 30;
    var CW = W - ML - MR;
    var CH = H - MT - MB;
    var svgNS = 'http://www.w3.org/2000/svg';

    function scaleX(i) { return ML + (i / Math.max(weeks.length - 1, 1)) * CW; }
    function scaleY(v) { return MT + CH - (v / maxVal) * CH; }

    var svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    svg.setAttribute('width', W);
    svg.setAttribute('height', H);

    function el(tag, attrs, text) {
      var e = document.createElementNS(svgNS, tag);
      for (var k in attrs) { e.setAttribute(k, attrs[k]); }
      if (text != null) { e.textContent = text; }
      return e;
    }

    // Y grid lines (5 levels)
    for (var gi = 0; gi <= 5; gi++) {
      var gv = (maxVal / 5) * gi;
      var gy = scaleY(gv);
      svg.appendChild(el('line', {x1:ML,y1:gy,x2:ML+CW,y2:gy,stroke:'#e8e8e8','stroke-width':1}));
      svg.appendChild(el('text', {x:ML-6,y:gy+4,'text-anchor':'end','font-size':9,fill:'#aaa'},
        metric === 'revenue' ? fmt(gv,0) : fmt(gv,1)));
    }

    // Threshold lines from PS config (scaling vol, under vol)
    if (metric === 'orders' || metric === 'volume') {
      var thSc  = parseFloat($('#oc-matrix-th-vol').val() || 1.0);
      var thUnd = 0.2; // default
      var thScV = metric === 'volume' ? thSc : thSc * 7;  // approximate
      var thUnV = metric === 'volume' ? thUnd : thUnd * 7;

      if (thScV <= maxVal) {
        var thScY = scaleY(thScV);
        svg.appendChild(el('line', {x1:ML,y1:thScY,x2:ML+CW,y2:thScY,stroke:'#28a745','stroke-width':1,'stroke-dasharray':'5,4','opacity':0.5}));
        svg.appendChild(el('text', {x:ML+CW-2,y:thScY-3,'text-anchor':'end','font-size':9,fill:'#28a745','opacity':0.7}, 'seuil scaling'));
      }
      if (thUnV <= maxVal) {
        var thUnY = scaleY(thUnV);
        svg.appendChild(el('line', {x1:ML,y1:thUnY,x2:ML+CW,y2:thUnY,stroke:'#dc3545','stroke-width':1,'stroke-dasharray':'5,4','opacity':0.5}));
        svg.appendChild(el('text', {x:ML+CW-2,y:thUnY-3,'text-anchor':'end','font-size':9,fill:'#dc3545','opacity':0.7}, 'seuil sous-perf'));
      }
    }

    // X axis ticks (sparse)
    var tickStep = Math.max(1, Math.floor(weeks.length / 8));
    weeks.forEach(function (w, i) {
      if (i % tickStep !== 0 && i !== weeks.length - 1) { return; }
      var x = scaleX(i);
      svg.appendChild(el('line', {x1:x,y1:MT+CH,x2:x,y2:MT+CH+4,stroke:'#bbb','stroke-width':1}));
    });

    // Dot data storage for tooltip
    var dotData = [];

    // Draw one polyline + dots per product
    pidList.forEach(function (pid, pidIdx) {
      var pts = series[pid] || [];
      var color = LINE_COLORS[pidIdx % LINE_COLORS.length];
      var pathPts = [];

      pts.forEach(function (pt, i) {
        var v = metric === 'revenue' ? pt.revenue : (metric === 'volume' ? pt.volume : pt.orders);
        var x = scaleX(i);
        var y = scaleY(v);
        pathPts.push(x + ',' + y);
        dotData.push({x:x, y:y, week: weeks[i], pid:pid, name:names[pid]||pid, val:v, color:color});
      });

      if (pathPts.length >= 2) {
        svg.appendChild(el('polyline', {
          points: pathPts.join(' '),
          fill: 'none',
          stroke: color,
          'stroke-width': 2.5,
          'stroke-linejoin': 'round',
          'stroke-linecap': 'round',
        }));
      }

      // Dots
      pts.forEach(function (pt, i) {
        var v = metric === 'revenue' ? pt.revenue : (metric === 'volume' ? pt.volume : pt.orders);
        svg.appendChild(el('circle', {
          cx: scaleX(i), cy: scaleY(v), r: 4,
          fill: color, stroke: '#fff', 'stroke-width': 1.5,
          style: 'cursor:pointer'
        }));
      });

      // Endpoint label
      if (pts.length) {
        var last = pts[pts.length - 1];
        var lv = metric === 'revenue' ? last.revenue : (metric === 'volume' ? last.volume : last.orders);
        var lx = scaleX(pts.length - 1) + 5;
        var ly = scaleY(lv);
        var name = names[pid] || ('#' + pid);
        svg.appendChild(el('text', {
          x: lx, y: ly + 4,
          'font-size': 9, fill: color, 'font-weight': 700,
          'pointer-events': 'none'
        }, name.length > 14 ? name.substring(0,12)+'…' : name));
      }

      // Legend item
      var $li = $('<span class="oc-traj-legend-item"></span>');
      $('<span class="oc-traj-legend-line"></span>').css('background', color).appendTo($li);
      $li.append(document.createTextNode(esc(names[pid] || ('#'+pid))));
      $legend.append($li);
    });

    $chartDiv.append(svg);

    // X axis labels via separate div
    $xaxis.empty();
    var labelStep = Math.max(1, Math.ceil(weeks.length / 10));
    weeks.forEach(function (w, i) {
      var shown = (i % labelStep === 0 || i === weeks.length - 1);
      $xaxis.append($('<span></span>').text(shown ? (w.label || '') : ''));
    });

    // Tooltip
    var $tip = $('#oc-traj-tooltip');
    $(svg).on('mousemove', function (e) {
      var rect = svg.getBoundingClientRect();
      var mx = e.clientX - rect.left;
      var my = e.clientY - rect.top;
      var hit = null;
      var bestDist = Infinity;
      dotData.forEach(function (d) {
        var dist = Math.sqrt(Math.pow(d.x-mx,2) + Math.pow(d.y-my,2));
        if (dist < 20 && dist < bestDist) { bestDist = dist; hit = d; }
      });
      if (hit) {
        var metricLabel = metric === 'revenue' ? 'Revenue' : (metric === 'volume' ? 'Vol. cmd/j' : 'Commandes');
        $tip.html(
          '<strong>' + esc(hit.name) + '</strong><br>' +
          '<span style="font-size:10px;opacity:0.8">' + esc((hit.week || {}).label || '') + '</span>' +
          '<hr style="margin:4px 0;border-color:rgba(255,255,255,0.2)">' +
          metricLabel + '&nbsp;: <strong>' + fmt(hit.val, metric === 'orders' ? 0 : 2) + '</strong>'
        );
        var tipW = $tip.outerWidth(), tipH = $tip.outerHeight() + 12;
        var left = e.clientX - tipW / 2;
        var top  = e.clientY - tipH;
        if (left < 10) { left = 10; }
        if (left + tipW > $(window).width() - 10) { left = $(window).width() - tipW - 10; }
        if (top < 10) { top = e.clientY + 14; }
        $tip.css({left:left+'px', top:top+'px'}).show();
      } else {
        $tip.hide();
      }
    }).on('mouseleave', function () { $tip.hide(); });
  }

  // ─────────────────────────────────────────────────────────────────────────
  // PANEL 3 — Digest & Alertes
  // ─────────────────────────────────────────────────────────────────────────
  var ALERT_DEFS = [
    { key: 'scaling',      icon: '📈', title: 'Produits à scaler',          cls: 'oc-dc-scaling' },
    { key: 'decline',      icon: '📉', title: 'En déclin',                   cls: 'oc-dc-decline' },
    { key: 'inconsistency',icon: '⚠️',  title: 'Incohérences statut',        cls: 'oc-dc-incon'   },
    { key: 'hidden_rev',   icon: '💰', title: 'Sous-perf à fort CA',         cls: 'oc-dc-hidden'  },
    { key: 'top_rev',      icon: '🏆', title: 'Top revenue',                 cls: 'oc-dc-top'     },
    { key: 'worst_growth', icon: '🔻', title: 'Pire déclin de croissance',   cls: 'oc-dc-worst'   },
  ];

  function buildDigest(products, cfg) {
    var $cards  = $('#oc-digest-cards');
    var $noData = $('#oc-digest-no-data');
    $cards.empty();

    if (!products || !products.length) { $noData.show(); return; }
    $noData.hide();

    var revThreshold = parseFloat($('#oc-dc-rev-threshold').val() || 100);
    var enabledKeys  = {};
    ALERT_DEFS.forEach(function (d) { enabledKeys[d.key] = true; });
    if (cfg && cfg.enabled) {
      Object.keys(enabledKeys).forEach(function (k) {
        enabledKeys[k] = (cfg.enabled[k] !== false);
      });
    }
    if (cfg && cfg.revThreshold != null) {
      revThreshold = parseFloat(cfg.revThreshold) || 100;
      $('#oc-dc-rev-threshold').val(revThreshold);
    }

    // Compute each alert bucket
    var buckets = {
      scaling:       products.filter(function (p) { return p.status_category === 'scaling'; }),
      decline:       products.filter(function (p) { return p.status_category === 'under' && p.auto_status_label && p.auto_status_label.toLowerCase().indexOf('d') !== -1; }),
      inconsistency: products.filter(function (p) { return !!p.inconsistency; }),
      hidden_rev:    products.filter(function (p) { return p.status_category === 'under' && parseFloat(p.revenue || 0) >= revThreshold; }),
      top_rev:       [],
      worst_growth:  [],
    };

    // Top 3 by revenue
    var byRev = products.slice().sort(function (a,b) { return parseFloat(b.revenue||0) - parseFloat(a.revenue||0); });
    buckets.top_rev = byRev.slice(0, 3);

    // Bottom 3 by growth (most negative)
    var byGrowth = products.filter(function (p) { return p.orders_growth_pct != null; })
      .sort(function (a,b) { return parseFloat(a.orders_growth_pct||0) - parseFloat(b.orders_growth_pct||0); });
    buckets.worst_growth = byGrowth.slice(0, 3);

    var rendered = 0;
    ALERT_DEFS.forEach(function (def) {
      if (!enabledKeys[def.key]) { return; }
      var items = buckets[def.key] || [];
      if (!items.length) { return; }
      rendered++;

      var $card = $('<div class="oc-digest-card ' + def.cls + '"></div>');
      var $hdr  = $('<div class="oc-dc-header"></div>');
      $hdr.append('<span class="oc-dc-icon">' + def.icon + '</span>');
      $hdr.append('<span class="oc-dc-title">' + esc(def.title) + '</span>');
      $hdr.append('<span class="oc-dc-count">' + items.length + '</span>');
      $card.append($hdr);

      var $ul = $('<ul class="oc-dc-list"></ul>');
      items.slice(0, 5).forEach(function (p) {
        var extra = '';
        if (def.key === 'scaling') {
          extra = ' — ' + fmt(p.volume_7d_per_day, 2) + ' cmd/j';
        } else if (def.key === 'decline') {
          extra = p.orders_growth_pct != null ? ' — ' + (parseFloat(p.orders_growth_pct) >= 0 ? '+' : '') + fmt(p.orders_growth_pct, 1) + '%' : '';
        } else if (def.key === 'hidden_rev' || def.key === 'top_rev') {
          extra = ' — ' + fmt(p.revenue, 0) + ' DH';
        } else if (def.key === 'worst_growth') {
          extra = p.orders_growth_pct != null ? ' — ' + fmt(p.orders_growth_pct, 1) + '%' : '';
        }
        $ul.append('<li><span>' + esc(p.name || ('#'+p.id_product)) + '</span>' + esc(extra) + '</li>');
      });
      if (items.length > 5) {
        $ul.append('<li style="opacity:0.6">… et ' + (items.length - 5) + ' autre(s)</li>');
      }
      $card.append($ul);
      $cards.append($card);
    });

    if (!rendered) { $noData.show(); }
  }

  // ─────────────────────────────────────────────────────────────────────────
  // INIT — called once when the Radar tab is first activated
  // ─────────────────────────────────────────────────────────────────────────
  function initRadar(ajaxUrl) {
    if (radarReady) { return; }
    radarReady = true;

    // Prefer the richer payload from Stats. Produits tab (may span a wider date range)
    var candidate = window.psorderchartLastProductPayload || window.psorderchartInitialProductData || null;
    if (candidate && Array.isArray(candidate.products) && candidate.products.length > 0) {
      productPayload = candidate;
      afterProductLoad(ajaxUrl);
      return;
    }

    // Fallback: fetch last 30 days so the matrix always has data on first open
    var today = new Date();
    var dfDate = new Date(today.getTime() - 29 * 86400 * 1000);
    function pad(n) { return n < 10 ? '0' + n : n; }
    function fmtDate(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }

    $.ajax({
      url:      ajaxUrl,
      method:   'POST',
      dataType: 'json',
      data: {
        ajax:      1,
        action:    'getProductStats',
        date_from: fmtDate(dfDate),
        date_to:   fmtDate(today),
      }
    }).done(function (resp) {
      if (resp && resp.success && resp.data) {
        productPayload = resp.data;
        window.psorderchartLastProductPayload = productPayload;
      }
      afterProductLoad(ajaxUrl);
    }).fail(function () {
      afterProductLoad(ajaxUrl);
    });
  }

  function afterProductLoad(ajaxUrl) {
    var products = (productPayload && productPayload.products) ? productPayload.products : [];

    // Panel 1 — initial render
    var thVol    = parseFloat($('#oc-matrix-th-vol').val()    || 1.0);
    var thGrowth = parseFloat($('#oc-matrix-th-growth').val() || 25.0);
    var minRev   = parseFloat($('#oc-matrix-min-rev').val()   || 0);
    renderMatrix(products, thVol, thGrowth, minRev);

    // Panel 2 — build checkbox list
    buildProductCheckboxes(products);

    // Panel 3 — build digest
    var cfg = loadConfig();
    buildDigest(products, cfg);
    // Sync checkboxes from saved config
    if (cfg && cfg.enabled) {
      Object.keys(cfg.enabled).forEach(function (k) {
        $('[data-alert="' + k + '"]').prop('checked', cfg.enabled[k] !== false);
      });
    }
  }

  // ─────────────────────────────────────────────────────────────────────────
  // EVENT WIRING
  // ─────────────────────────────────────────────────────────────────────────
  $(document).ready(function () {
    var $root = $('#psorderchart-dashboard');
    if (!$root.length) { return; }
    var ajaxUrl = $root.data('ajax-url');

    // ── Tab activation ────────────────────────────────────────────────────
    $('#oc-tabs a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
      if ($(e.target).data('oc-tab') === 'radar') {
        initRadar(ajaxUrl);
      }
    });

    // ── Help panel toggle ────────────────────────────────────────────────
    $('#oc-tab-radar').on('click', '#oc-radar-help-toggle', function () {
      var $btn   = $(this);
      var $panel = $('#oc-radar-help-panel');
      var open   = $btn.attr('aria-expanded') === 'true';
      if (open) {
        $panel.slideUp(160);
        $btn.attr('aria-expanded', 'false').find('.oc-pht-caret').html('&#9660;');
      } else {
        $panel.slideDown(160);
        $btn.attr('aria-expanded', 'true').find('.oc-pht-caret').html('&#9650;');
      }
    });

    // ── Panel 1: re-render on "Actualiser" ───────────────────────────────
    $('#oc-tab-radar').on('click', '#oc-matrix-apply', function () {
      if (!productPayload) { return; }
      var products = productPayload.products || [];
      var thVol    = parseFloat($('#oc-matrix-th-vol').val()    || 1.0);
      var thGrowth = parseFloat($('#oc-matrix-th-growth').val() || 25.0);
      var minRev   = parseFloat($('#oc-matrix-min-rev').val()   || 0);
      renderMatrix(products, thVol, thGrowth, minRev);
    });

    // ── Panel 2: week/metric toggle buttons ──────────────────────────────
    $('#oc-tab-radar').on('click', '.oc-week-btn', function () {
      $('#oc-tab-radar .oc-week-btn').removeClass('active');
      $(this).addClass('active');
      activeWeeks = parseInt($(this).data('weeks'), 10) || 8;
    });
    $('#oc-tab-radar').on('click', '.oc-metric-btn', function () {
      $('#oc-tab-radar .oc-metric-btn').removeClass('active');
      $(this).addClass('active');
      activeMetric = $(this).data('metric') || 'orders';
      // Re-render if we already have data
      if (trajPayload) { renderTrajChart(trajPayload, activeMetric); }
    });

    // Enforce max 5 product checkboxes
    $('#oc-tab-radar').on('change', '.oc-traj-check-label input[type="checkbox"]', function () {
      var $checked = $('#oc-traj-product-list input[type="checkbox"]:checked');
      if ($checked.length > 5) {
        $(this).prop('checked', false);
      }
    });

    // ── Panel 2: Appliquer trajectory fetch ──────────────────────────────
    $('#oc-tab-radar').on('click', '#oc-traj-apply', function () {
      var $checked = $('#oc-traj-product-list input[type="checkbox"]:checked');
      if (!$checked.length) {
        $('#oc-traj-no-data').show();
        $('#oc-traj-chart-wrap').hide();
        return;
      }
      var pids = [];
      $checked.each(function () { pids.push($(this).data('pid')); });

      $('#oc-traj-loading').show();
      $('#oc-traj-chart-wrap').hide();
      $('#oc-traj-no-data').hide();

      var dateTo = $('#oc-date-to').val() || (function () {
        var d = new Date(); return d.toISOString().slice(0,10);
      }());

      $.ajax({
        url:      ajaxUrl,
        method:   'POST',
        dataType: 'json',
        data: {
          ajax:        1,
          action:      'getProductTrends',
          product_ids: pids.join(','),
          weeks:       activeWeeks,
          date_to:     dateTo,
        }
      }).done(function (resp) {
        $('#oc-traj-loading').hide();
        if (resp && resp.success && resp.data) {
          trajPayload = resp.data;
          renderTrajChart(trajPayload, activeMetric);
        } else {
          $('#oc-traj-no-data').show();
        }
      }).fail(function () {
        $('#oc-traj-loading').hide();
        $('#oc-traj-no-data').show();
      });
    });

    // ── Panel 3: config panel toggle ─────────────────────────────────────
    $('#oc-tab-radar').on('click', '#oc-digest-config-toggle', function () {
      $('#oc-digest-config').slideToggle(160);
    });

    // ── Panel 3: save config ─────────────────────────────────────────────
    $('#oc-tab-radar').on('click', '#oc-digest-config-save', function () {
      var enabled = {};
      ALERT_DEFS.forEach(function (d) {
        enabled[d.key] = $('[data-alert="' + d.key + '"]').is(':checked');
      });
      var cfg = {
        enabled:      enabled,
        revThreshold: parseFloat($('#oc-dc-rev-threshold').val() || 100),
      };
      saveConfig(cfg);
      if (productPayload) {
        buildDigest(productPayload.products || [], cfg);
      }
      $('#oc-digest-config').slideUp(160);
    });

    // Re-render matrix on window resize (debounced)
    var resizeTimer;
    $(window).on('resize', function () {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(function () {
        if (!radarReady || !productPayload) { return; }
        var products = productPayload.products || [];
        renderMatrix(products,
          parseFloat($('#oc-matrix-th-vol').val() || 1.0),
          parseFloat($('#oc-matrix-th-growth').val() || 25.0),
          parseFloat($('#oc-matrix-min-rev').val() || 0));
        if (trajPayload) { renderTrajChart(trajPayload, activeMetric); }
      }, 300);
    });
  });

}(jQuery));
