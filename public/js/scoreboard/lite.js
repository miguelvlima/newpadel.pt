/* Scoreboard lite — ES5, sem modules. Para TVs Hisense / browsers antigos. */
(function () {
  var app = document.getElementById('app');
  if (!app) return;

  var api = app.getAttribute('data-api') || '';
  var statusEl = document.getElementById('status');
  var courtEl = document.getElementById('court');
  var emptyEl = document.getElementById('empty');
  var matchEl = document.getElementById('match');
  var errEl = document.getElementById('err');
  var scoresEl = document.getElementById('scores');
  var t1a = document.getElementById('t1a');
  var t1b = document.getElementById('t1b');
  var t2a = document.getElementById('t2a');
  var t2b = document.getElementById('t2b');
  var s1 = document.getElementById('s1');
  var s2 = document.getElementById('s2');

  var lastJson = '';
  var failCount = 0;

  function setText(el, text) {
    if (el) el.innerHTML = text;
  }

  function show(el, on) {
    if (!el) return;
    if (on) el.className = el.className.replace(/\bhidden\b/g, '').replace(/\s+/g, ' ').replace(/^\s|\s$/g, '');
    else if ((' ' + el.className + ' ').indexOf(' hidden ') === -1) el.className += ' hidden';
  }

  function xhrGet(url, cb) {
    var x;
    try {
      x = new XMLHttpRequest();
    } catch (e) {
      cb(new Error('no xhr'), null);
      return;
    }
    x.open('GET', url, true);
    x.setRequestHeader('Accept', 'application/json');
    x.onreadystatechange = function () {
      if (x.readyState !== 4) return;
      if (x.status >= 200 && x.status < 300) {
        var data = null;
        try {
          data = JSON.parse(x.responseText);
        } catch (e2) {
          cb(e2, null);
          return;
        }
        cb(null, data);
      } else {
        cb(new Error('http ' + x.status), null);
      }
    };
    try {
      x.send(null);
    } catch (e3) {
      cb(e3, null);
    }
  }

  function serveOn(teamSide, server) {
    // server 1/2 = team1, 3/4 = team2
    var on1 = server === 1 || server === 2;
    var on2 = server === 3 || server === 4;
    if (s1) s1.className = 'serve' + (on1 ? ' on' : '');
    if (s2) s2.className = 'serve' + (on2 ? ' on' : '');
  }

  function render(data) {
    if (!data) return;
    var json = '';
    try {
      json = JSON.stringify(data);
    } catch (e) {}
    if (json && json === lastJson) return;
    lastJson = json;

    if (data.court && courtEl) setText(courtEl, data.court);

    if (!data.ok) {
      show(emptyEl, false);
      show(matchEl, false);
      show(errEl, true);
      setText(errEl, data.message || data.error || 'Erro ao carregar');
      setText(statusEl, 'Erro');
      return;
    }

    if (data.empty || !data.game) {
      show(matchEl, false);
      show(errEl, false);
      show(emptyEl, true);
      setText(statusEl, 'Sem jogo');
      document.body.className = '';
      return;
    }

    var g = data.game;
    show(emptyEl, false);
    show(errEl, false);
    show(matchEl, true);

    setText(t1a, (g.team1 && g.team1[0]) || '—');
    setText(t1b, (g.team1 && g.team1[1]) || '—');
    setText(t2a, (g.team2 && g.team2[0]) || '—');
    setText(t2b, (g.team2 && g.team2[1]) || '—');
    serveOn(1, g.server || 0);

    var html = '';
    var cols = g.cols || [];
    var i;
    for (i = 0; i < cols.length; i++) {
      var c = cols[i];
      html +=
        '<div class="col' +
        (c.done ? ' done' : '') +
        '">' +
        '<div class="col-title">' +
        (c.title || '') +
        '</div>' +
        '<div class="col-val">' +
        (c.t1 || '0') +
        '</div>' +
        '<div class="col-val">' +
        (c.t2 || '0') +
        '</div>' +
        '</div>';
    }
    if (g.live) {
      html +=
        '<div class="col live">' +
        '<div class="col-title">' +
        (g.live.title || 'Jogo') +
        '</div>' +
        '<div class="col-val">' +
        (g.live.t1 || '—') +
        '</div>' +
        '<div class="col-val">' +
        (g.live.t2 || '—') +
        '</div>' +
        '</div>';
    }
    setText(scoresEl, html);

    if (g.matchOver) {
      document.body.className = 'is-over';
      setText(statusEl, 'Terminado');
    } else {
      document.body.className = '';
      setText(statusEl, 'Ao vivo');
    }
  }

  function tick() {
    if (!api) return;
    xhrGet(api + (api.indexOf('?') >= 0 ? '&' : '?') + '_=' + new Date().getTime(), function (err, data) {
      if (err) {
        failCount++;
        setText(statusEl, 'A ligar… (' + failCount + ')');
        if (failCount >= 3) {
          show(emptyEl, false);
          show(matchEl, false);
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
  setInterval(tick, 1500);

  // Fullscreen no primeiro toque (se o browser permitir)
  document.onclick = function () {
    var el = document.documentElement;
    if (el.requestFullscreen) el.requestFullscreen();
    else if (el.webkitRequestFullscreen) el.webkitRequestFullscreen();
  };
})();
