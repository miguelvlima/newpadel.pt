{{-- Scoreboard lite: MESMO CSS do scoreboard normal; JS clássico p/ Hisense --}}
@php
  $courtN = $courtN ?? '1';
  $screenKey = $screenKey ?? 'REMAX';
  $courtLabel = $courtLabel ?? $screenKey;
@endphp
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
  <meta http-equiv="X-UA-Compatible" content="IE=edge" />
  <title>Campo {{ $courtN }} — {{ $courtLabel }}</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="/css/scoreboard/scoreboard.css?v=5.8" />
  <link rel="stylesheet" href="/css/scoreboard/lite.css?v=4" />
</head>
<body>
  <main id="grid"
        data-court="{{ $courtN }}"
        data-screen="{{ $screenKey }}"
        data-api="/api/scoreboard/lite/{{ $screenKey }}">
    <div id="empty" class="tile placeholder">Sem jogos configurados para este ecrã.</div>
    <div id="err" class="tile placeholder hidden"></div>
    <div id="tile" class="tile is-live hidden">
      <header class="tile-bar">
        <span class="tile-bar-court" id="court">CAMPO {{ $courtLabel }}</span>
        <span class="tile-bar-meta" id="meta" hidden>
          <span class="tile-bar-cat" id="cat" hidden></span>
          <span class="tile-bar-sep" aria-hidden="true" hidden>·</span>
          <span class="tile-bar-group" id="group" hidden></span>
        </span>
      </header>
      <div class="tile-content">
        <table class="scoretable" id="scoretable" aria-label="Scoreboard do jogo">
          <thead>
            <tr id="head-row">
              <th class="names"></th>
              <th class="flexfill"></th>
            </tr>
          </thead>
          <tbody>
            <tr id="row1">
              <td class="names">
                <div class="line" id="t1a">—</div>
                <div class="line" id="t1b">—</div>
              </td>
              <td class="flexfill"></td>
            </tr>
            <tr id="row2">
              <td class="names">
                <div class="line" id="t2a">—</div>
                <div class="line" id="t2b">—</div>
              </td>
              <td class="flexfill"></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </main>
  <script src="/js/scoreboard/lite.js?v=4"></script>
</body>
</html>
