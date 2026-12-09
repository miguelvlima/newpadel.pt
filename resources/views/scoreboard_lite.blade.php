{{-- Scoreboard lite p/ TVs antigas (Hisense): sem ES modules / supabase-js --}}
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
  <link rel="stylesheet" href="/css/scoreboard/lite.css?v=1" />
</head>
<body>
  <div id="app" data-court="{{ $courtN }}" data-screen="{{ $screenKey }}" data-api="/api/scoreboard/lite/{{ $screenKey }}">
    <header id="hdr">
      <div id="court">{{ $courtLabel }}</div>
      <div id="status">A carregar…</div>
    </header>

    <main id="board">
      <div id="empty" class="msg">Sem jogos configurados para este ecrã.</div>
      <div id="match" class="hidden">
        <div class="teams">
          <div class="team" id="team1">
            <div class="name" id="t1a">—</div>
            <div class="name" id="t1b">—</div>
            <span class="serve" id="s1"></span>
          </div>
          <div class="team" id="team2">
            <div class="name" id="t2a">—</div>
            <div class="name" id="t2b">—</div>
            <span class="serve" id="s2"></span>
          </div>
        </div>
        <div class="scores" id="scores"></div>
      </div>
      <div id="err" class="msg hidden"></div>
    </main>
  </div>

  <script src="/js/scoreboard/lite.js?v=1"></script>
</body>
</html>
