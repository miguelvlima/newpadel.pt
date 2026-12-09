/* Scoreboard lite — visual = scoreboard.css; JS ES5 p/ Hisense. */
(function () {
  var grid = document.getElementById('grid');
  if (!grid) return;

  var api = grid.getAttribute('data-api') || '';
  var emptyEl = document.getElementById('empty');
  var errEl = document.getElementById('err');
  var tileEl = document.getElementById('tile');
  var courtEl = document.getElementById('court');
  var metaEl = document.getElementById('meta');
  var catEl = document.getElementById('cat');
  var groupEl = document.getElementById('group');
  var sepEl = metaEl ? metaEl.querySelector('.tile-bar-sep') : null;
  var headRow = document.getElementById('head-row');
  var row1 = document.getElementById('row1');
  var row2 = document.getElementById('row2');
  var t1a = document.getElementById('t1a');
  var t1b = document.getElementById('t1b');
  var t2a = document.getElementById('t2a');
  var t2b = document.getElementById('t2b');

  var lastJson = '';
  var failCount = 0;

  function setText(el, text) {
    if (el) el.innerHTML = text == null ? '' : String(text);
  }

  function show(el, on) {
    if (!el) return;
    if (on) {
      el.className = String(el.className || '').replace(/\bhidden\b/g, ' ').replace(/\s+/g, ' ').replace(/^\s+|\s+$/g, '');
      try { el.removeAttribute('hidden'); } catch (e) {}
    } else {
      if ((' ' + el.className + ' ').indexOf(' hidden ') === -1) {
        el.className += (el.className ? ' ' : '') + 'hidden';
      }
      try { el.setAttribute('hidden', ''); } catch (e2) {}
    }
  }

  function xhrGet(url, cb) {
    var x;
    try { x = new XMLHttpRequest(); } catch (e) { cb(e, null); return; }
    x.open('GET', url, true);
    try { x.setRequestHeader('Accept', 'application/json'); } catch (e2) {}
    x.onreadystatechange = function () {
      if (x.readyState !== 4) return;
      if (x.status >= 200 && x.status < 300) {
        try { cb(null, JSON.parse(x.responseText)); }
        catch (e3) { cb(e3, null); }
      } else {
        cb(new Error('http ' + x.status), null);
      }
    };
    try { x.send(null); } catch (e4) { cb(e4, null); }
  }

  function clearDynamicCells() {
    var nodes = document.querySelectorAll('.scoretable .dyn');
    var i;
    for (i = 0; i < nodes.length; i++) {
      if (nodes[i].parentNode) nodes[i].parentNode.removeChild(nodes[i]);
    }
  }

  function addHead(cls, text) {
    var th = document.createElement('th');
    th.className = cls + ' dyn';
    th.innerHTML = text;
    headRow.appendChild(th);
  }

  function addCell(row, cls, innerHtml) {
    var td = document.createElement('td');
    td.className = cls + ' dyn';
    td.innerHTML = innerHtml;
    row.appendChild(td);
  }

  function applyServe(server) {
    var lines = [t1a, t1b, t2a, t2b];
    var i, s = Number(server || 0);
    for (i = 0; i < lines.length; i++) {
      if (!lines[i]) continue;
      lines[i].className = 'line' + (s === (i + 1) ? ' is-serving' : '');
    }
  }

  /* ---- sizing (ES5 port de sizing.js; não importa modules) ---- */
  function clamp(v, min, max) {
    return Math.max(min, Math.min(max, v));
  }

  function ensureNumWrappers(root) {
    var cells = root.querySelectorAll('td.set .cell, td.now .cell-now');
    var i, cell, num, text, span;
    for (i = 0; i < cells.length; i++) {
      cell = cells[i];
      if (!cell || cell.querySelector('.num')) continue;
      text = cell.textContent;
      cell.innerHTML = '';
      span = document.createElement('span');
      span.className = 'num';
      span.innerHTML = text;
      cell.appendChild(span);
    }
  }

  function setRowHeights(tile) {
    var table = tile.querySelector('.scoretable');
    if (!table) return;
    var box = tile.querySelector('.tile-content') || tile;
    var csBox = window.getComputedStyle(box);
    var padTop = parseFloat(csBox.paddingTop) || 0;
    var padBot = parseFloat(csBox.paddingBottom) || 0;
    var boxH = box.clientHeight - padTop - padBot;
    var csTable = window.getComputedStyle(table);
    var mt = parseFloat(csTable.marginTop) || 0;
    var mb = parseFloat(csTable.marginBottom) || 0;
    var theadH = table.tHead ? table.tHead.getBoundingClientRect().height : 0;
    var tbodyUsable = Math.max(0, boxH - mt - mb - theadH - 24);
    var rowsEl = table.tBodies[0] ? table.tBodies[0].rows : null;
    var rows = rowsEl && rowsEl.length ? rowsEl.length : 2;
    var rowH = Math.max(44, Math.floor(tbodyUsable / rows));
    tile.style.setProperty('--row-h', rowH + 'px');
    if (rowsEl) {
      var i;
      for (i = 0; i < rowsEl.length; i++) rowsEl[i].style.height = rowH + 'px';
    }
  }

  function fitNames(tile) {
    var namesCell = tile.querySelector('td.names');
    if (!namesCell) return;
    var lines = namesCell.querySelectorAll('.line');
    if (!lines.length) return;
    var csTile = window.getComputedStyle(tile);
    var rowH = parseFloat(csTile.getPropertyValue('--row-h')) || namesCell.clientHeight || 0;
    var maxFsByRow = Math.max(12, rowH * 0.48);
    var fs = parseFloat(csTile.getPropertyValue('--fs-name')) || 22;
    fs = Math.min(fs, maxFsByRow);
    tile.style.setProperty('--fs-name', fs + 'px');
    var tries = 0;
    function tooWide() {
      var i;
      for (i = 0; i < lines.length; i++) {
        if (lines[i].scrollWidth > namesCell.clientWidth - 1) return true;
      }
      return false;
    }
    function tooTall() {
      return namesCell.scrollHeight > namesCell.clientHeight + 0.5;
    }
    while ((tooWide() || tooTall()) && fs > 12 && tries < 100) {
      fs -= 1;
      tile.style.setProperty('--fs-name', fs + 'px');
      tries++;
    }
  }

  function fitHeadings(tile) {
    var thead = tile.querySelector('.scoretable thead');
    if (!thead) return;
    var fs = parseFloat(window.getComputedStyle(tile).getPropertyValue('--fs-head')) || 12;
    var tries = 0;
    function overflow() {
      var ths = thead.querySelectorAll('th');
      var i;
      for (i = 0; i < ths.length; i++) {
        if (ths[i].scrollWidth > ths[i].clientWidth || ths[i].scrollHeight > ths[i].clientHeight) return true;
      }
      return false;
    }
    while (overflow() && fs > 10 && tries < 40) {
      fs -= 1;
      tile.style.setProperty('--fs-head', fs + 'px');
      tries++;
    }
  }

  function scaleNumbersToFit(root, rerun) {
    var cells = root.querySelectorAll('td.set .cell, td.now .cell-now');
    if (!cells.length) return;
    var SAFE = 0.94;
    var css = window.getComputedStyle(root);
    var setW = parseFloat(css.getPropertyValue('--set-w')) || 0;
    if (!setW) {
      var sample = root.querySelector('td.set .cell, td.now .cell-now');
      if (sample) setW = sample.clientWidth || 0;
    }
    var tileW = root.getBoundingClientRect().width || 0;
    var thSet = root.querySelectorAll('thead th.set').length;
    var thNow = root.querySelector('thead th.now') ? 1 : 0;
    var nRes = Math.max(1, thSet + thNow);
    var maxPerSet = Math.max(48, ((tileW * 0.6) - (tileW * 0.03)) / nRes);
    var ABS_MIN = 64;
    var ABS_MAX = 200;
    var scaleCap = 1.22;
    var neededW = setW;
    var uniformScale = scaleCap;
    var nums = [];
    var i, cell, num, cs, pl, pr, pt, pb, cw, ch, r, scaleByH, scaleByW, scale, widthAfter;
    for (i = 0; i < cells.length; i++) {
      cell = cells[i];
      num = cell.querySelector('.num');
      if (!num) continue;
      num.style.transform = 'none';
      cell.style.overflow = 'hidden';
      cs = window.getComputedStyle(cell);
      pl = parseFloat(cs.paddingLeft) || 0;
      pr = parseFloat(cs.paddingRight) || 0;
      pt = parseFloat(cs.paddingTop) || 0;
      pb = parseFloat(cs.paddingBottom) || 0;
      cw = Math.max(0, cell.clientWidth - pl - pr);
      ch = Math.max(0, cell.clientHeight - pt - pb);
      r = num.getBoundingClientRect();
      if (!cw || !ch || !r.width || !r.height) continue;
      scaleByH = SAFE * (ch / r.height);
      scaleByW = SAFE * (cw / r.width);
      scale = Math.min(scaleByH, scaleByW, scaleCap);
      uniformScale = Math.min(uniformScale, scale);
      widthAfter = r.width * scale;
      if (widthAfter > cw) {
        neededW = Math.max(neededW, Math.ceil(r.width * Math.min(scaleByH, scaleCap) + 2));
      }
      nums.push(num);
    }
    if (isFinite(uniformScale) && nums.length) {
      var s = Math.max(0.1, uniformScale);
      for (i = 0; i < nums.length; i++) {
        nums[i].style.transform = 'translateZ(0) scale(' + s + ')';
      }
    }
    var clampedNeeded = Math.max(ABS_MIN, Math.min(neededW, Math.min(maxPerSet, ABS_MAX)));
    var lastGrown = parseFloat(root.getAttribute('data-last-set-w') || '0');
    if (clampedNeeded > (setW || 0) + 1 && clampedNeeded > lastGrown + 1 && !rerun) {
      root.setAttribute('data-last-set-w', String(clampedNeeded));
      root.style.setProperty('--set-w', Math.round(clampedNeeded) + 'px');
      setTimeout(function () { scaleNumbersToFit(root, true); }, 0);
    } else if (rerun) {
      try { root.removeAttribute('data-last-set-w'); } catch (e) {}
    }
  }

  function applyBaseSizing(tile) {
    var rect = tile.getBoundingClientRect();
    var w = rect.width || 0;
    var h = rect.height || 0;
    var base = Math.max(0, Math.min(w, h));
    var css = window.getComputedStyle(tile);
    var fsName = clamp(base * 0.28, 36, 120);
    var fsSetMax = parseFloat(css.getPropertyValue('--fs-set-max')) || 220;
    var fsSet = clamp(base * 0.40, 36, fsSetMax);
    var fsHead = clamp(fsSet * 0.55, 12, 36);
    var padY = clamp(base * 0.045, 8, 26);
    var padX = clamp(base * 0.085, 10, 40);
    var thSet = tile.querySelectorAll('thead th.set').length;
    var thNow = tile.querySelector('thead th.now') ? 1 : 0;
    var nRes = Math.max(1, thSet + thNow);
    var fracPerSet = (nRes >= 4) ? 0.14 : (nRes === 3 ? 0.16 : 0.18);
    var desiredSetW = w * fracPerSet;
    var maxSetsArea = (w * 0.60) - (w * 0.03);
    var maxPerSet = maxSetsArea / nRes;
    var baseSetW = clamp(Math.floor(Math.min(desiredSetW, maxPerSet)), 72, 200);

    tile.style.setProperty('--fs-name', fsName + 'px');
    tile.style.setProperty('--fs-set', fsSet + 'px');
    tile.style.setProperty('--fs-now', fsSet + 'px');
    tile.style.setProperty('--fs-head', fsHead + 'px');
    tile.style.setProperty('--pad-cell-y', padY + 'px');
    tile.style.setProperty('--pad-cell-x', padX + 'px');
    tile.style.setProperty('--set-w', Math.round(baseSetW) + 'px');
  }

  function runSizing(tile) {
    if (!tile || tile.className.indexOf('hidden') >= 0) return;
    applyBaseSizing(tile);
    fitHeadings(tile);
    setRowHeights(tile);
    fitNames(tile);
    ensureNumWrappers(tile);
    scaleNumbersToFit(tile, false);
  }

  function scheduleSizing() {
    setTimeout(function () { runSizing(tileEl); }, 30);
    setTimeout(function () { runSizing(tileEl); }, 200);
  }

  function render(data) {
    var json = '';
    try { json = JSON.stringify(data); } catch (e) {}
    if (json && json === lastJson) return;
    lastJson = json;

    if (!data || !data.ok) {
      show(tileEl, false);
      show(emptyEl, false);
      show(errEl, true);
      setText(errEl, (data && (data.message || data.error)) || 'Erro ao carregar');
      return;
    }

    if (data.empty || !data.game) {
      show(tileEl, false);
      show(errEl, false);
      show(emptyEl, true);
      return;
    }

    var g = data.game;
    var court = data.court || grid.getAttribute('data-screen') || '';
    setText(courtEl, 'CAMPO ' + String(court).replace(/^campo\s+/i, '').toUpperCase());

    var cat = data.category || '';
    var group = data.group || '';
    if (cat || group) {
      show(metaEl, true);
      setText(catEl, cat);
      setText(groupEl, group);
      show(catEl, !!cat);
      show(groupEl, !!group);
      show(sepEl, !!(cat && group));
    } else {
      show(metaEl, false);
    }

    setText(t1a, (g.team1 && g.team1[0]) || '—');
    setText(t1b, (g.team1 && g.team1[1]) || '—');
    setText(t2a, (g.team2 && g.team2[0]) || '—');
    setText(t2b, (g.team2 && g.team2[1]) || '—');
    applyServe(g.server || 0);

    clearDynamicCells();
    var cols = g.cols || [];
    var i;
    for (i = 0; i < cols.length; i++) {
      addHead('set', cols[i].title || '');
      addCell(row1, 'set', '<div class="cell"><span class="num">' + (cols[i].t1 || '0') + '</span></div>');
      addCell(row2, 'set', '<div class="cell"><span class="num">' + (cols[i].t2 || '0') + '</span></div>');
    }
    if (g.live) {
      addHead('now', g.live.title || 'JOGO');
      addCell(row1, 'now', '<div class="cell-now"><span class="num">' + (g.live.t1 || '—') + '</span></div>');
      addCell(row2, 'now', '<div class="cell-now"><span class="num">' + (g.live.t2 || '—') + '</span></div>');
    }

    tileEl.className = 'tile' + (g.matchOver ? ' is-over' : ' is-live');
    if (g.live && (g.live.title === 'TB' || g.live.title === 'SUPER TB')) {
      tileEl.className += ' is-tb';
    }
    show(emptyEl, false);
    show(errEl, false);
    show(tileEl, true);
    scheduleSizing();
  }

  function tick() {
    if (!api) return;
    var url = api + (api.indexOf('?') >= 0 ? '&' : '?') + '_=' + new Date().getTime();
    xhrGet(url, function (err, data) {
      if (err) {
        failCount++;
        if (failCount >= 3) {
          show(tileEl, false);
          show(emptyEl, false);
          show(errEl, true);
          setText(errEl, 'Sem ligação ao servidor');
        }
        return;
      }
      failCount = 0;
      render(data);
    });
  }

  tick();
  setInterval(tick, 3000);

  if (window.addEventListener) {
    window.addEventListener('resize', function () { scheduleSizing(); });
  }

  document.onclick = function () {
    var el = document.documentElement;
    if (el.requestFullscreen) el.requestFullscreen();
    else if (el.webkitRequestFullscreen) el.webkitRequestFullscreen();
  };
})();
