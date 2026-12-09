<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Support\ScoreboardLite;

Route::get('/', function () {

    $rankLinks = [
        "M2" => "https://www.tiepadel.com/Rankings/514f428f-d845-49d1-8b9e-28e6cab2d7b0",
        "M3" => "https://www.tiepadel.com/Rankings/033580d9-777f-4f95-8e02-bc1d494e6614",
        "M4" => "https://www.tiepadel.com/Rankings/e566b977-9ce2-485d-ae3e-a966c86b297d",
        "M5" => "https://www.tiepadel.com/Rankings/7ebfc2c2-eeda-40a1-8f8d-5c14694d3a4e",
        "F3" => "https://www.tiepadel.com/Rankings/2d59a44e-aa80-4f07-97cb-5714bba2f2d8",
        "F4" => "https://www.tiepadel.com/Rankings/ff77831e-9fe3-4b1a-b62a-0a5ee1650922",
        "F5" => "https://www.tiepadel.com/Rankings/eaac73f1-3381-4e72-bf4f-f32a24a68bc9",
        "MX3" => "https://www.tiepadel.com/Rankings/b8696ed2-4974-4a7a-9418-e0a83477be8b",
        "MX4" => "https://www.tiepadel.com/Rankings/d11e5723-7213-44c7-a49a-740d5ec84370",
    ];

    return view('welcome', [
        'rankLinks' => $rankLinks,
    ]);
});

/** Preview homepage 2027 — live a 1 Jan 2027; entretanto só em /2027 */
Route::get('/2027', function () {
    return view('welcome-2027');
});

Route::get('/ementa', function () {
    return view('ementa');
});

/**
 * Proxy academy → match-context (avatars).
 * O Bearer fica só no servidor; o totem chama esta rota local.
 */
Route::get('/api/scoreboard/match-context', function (Request $request) {
    $matchId = trim((string) $request->query('matchId', ''));
    if ($matchId === '' || ! preg_match('/^[0-9a-fA-F-]{36}$/', $matchId)) {
        return response()->json(['error' => 'matchId inválido'], 422);
    }

    $base = rtrim((string) config('services.academy.base_url'), '/');
    $secret = (string) config('services.academy.bridge_secret');
    if ($base === '' || $secret === '') {
        return response()->json(['error' => 'Academy bridge não configurada'], 503);
    }

    try {
        $res = Http::withToken($secret)
            ->acceptJson()
            ->timeout(8)
            ->get($base.'/api/scoreboard/match-context', [
                'matchId' => $matchId,
            ]);
    } catch (\Throwable $e) {
        report($e);

        return response()->json(['error' => 'Falha ao contactar academy'], 502);
    }

    if (! $res->ok()) {
        return response()->json([
            'error' => 'Academy error',
            'status' => $res->status(),
        ], $res->serverError() ? 502 : $res->status());
    }

    return response()->json($res->json());
});

/**
 * Proxy academy → parceiros publicados do festival (LED).
 */
Route::get('/api/scoreboard/partners', function (Request $request) {
    $slug = trim((string) $request->query('slug', '3-open-dos-ouricos'));
    if ($slug === '' || ! preg_match('/^[a-z0-9-]{3,80}$/i', $slug)) {
        return response()->json(['error' => 'slug inválido'], 422);
    }

    $base = rtrim((string) config('services.academy.base_url'), '/');
    $secret = (string) config('services.academy.bridge_secret');
    if ($base === '' || $secret === '') {
        return response()->json(['error' => 'Academy bridge não configurada'], 503);
    }

    try {
        $res = Http::withToken($secret)
            ->acceptJson()
            ->timeout(10)
            ->get($base.'/api/scoreboard/partners', [
                'slug' => $slug,
            ]);
    } catch (\Throwable $e) {
        report($e);

        return response()->json(['error' => 'Falha ao contactar academy'], 502);
    }

    if (! $res->ok()) {
        return response()->json([
            'error' => 'Academy error',
            'status' => $res->status(),
        ], $res->serverError() ? 502 : $res->status());
    }

    return response()->json($res->json());
});

/** Redirect legado DIETMED → AURA (key Supabase scoreboards). */
Route::get('/scoreboard/DIETMED/{rest?}', function (?string $rest = null) {
    $target = '/scoreboard/AURA' . ($rest !== null && $rest !== '' ? '/' . ltrim($rest, '/') : '');
    return redirect($target, 301);
})->where('rest', '.*');

Route::get('/scoreboard/dietmed/{rest?}', function (?string $rest = null) {
    $target = '/scoreboard/AURA' . ($rest !== null && $rest !== '' ? '/' . ltrim($rest, '/') : '');
    return redirect($target, 301);
})->where('rest', '.*');

/**
 * Scoreboard LITE p/ TVs antigas (Hisense): /scoreboard/1|2|3|4
 * 1=REMAX 2=PERMEDIA 3=AURA 4=HEINEKEN — JS clássico + poll no servidor.
 */
Route::get('/scoreboard/{court}', function (string $court) {
    if (app()->bound('debugbar')) {
        app('debugbar')->disable();
    }
    $meta = ScoreboardLite::court($court);
    abort_unless($meta, 404);

    return view('scoreboard_lite', [
        'courtN' => $court,
        'screenKey' => $meta['key'],
        'courtLabel' => $meta['label'],
    ]);
})->where('court', '[1-4]')->name('scoreboard.lite');

Route::get('/api/scoreboard/lite/{screen}', function (string $screen) {
    $payload = ScoreboardLite::livePayload($screen);

    return response()->json($payload)
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
})->where('screen', '[A-Za-z0-9_-]+')->name('scoreboard.lite.api');

/** Video LED 2048×1024 — 4 totems (REMAX/PERMEDIA/AURA/HEINEKEN) sem gaps. */
Route::get('/scoreboard/videoled', function () {
    if (app()->bound('debugbar')) {
        app('debugbar')->disable();
    }

    $screens = ['REMAX', 'PERMEDIA', 'AURA', 'HEINEKEN'];
    $gameIds = [];

    $sbUrl = rtrim((string) config('services.supabase.url'), '/');
    $sbAnon = (string) config('services.supabase.anon');

    if ($sbUrl && $sbAnon) {
        try {
            $boards = Http::withHeaders([
                'apikey' => $sbAnon,
                'Authorization' => 'Bearer '.$sbAnon,
            ])->get($sbUrl.'/rest/v1/scoreboards', [
                'select' => 'id,key',
                'key' => 'in.('.implode(',', $screens).')',
            ])->json();

            $boardByKey = [];
            foreach ($boards ?: [] as $b) {
                if (!empty($b['key']) && !empty($b['id'])) {
                    $boardByKey[strtoupper($b['key'])] = $b['id'];
                }
            }

            $boardIds = array_values($boardByKey);
            if ($boardIds) {
                $sels = Http::withHeaders([
                    'apikey' => $sbAnon,
                    'Authorization' => 'Bearer '.$sbAnon,
                ])->get($sbUrl.'/rest/v1/scoreboard_selections', [
                    'select' => 'scoreboard_id,game_id,position',
                    'scoreboard_id' => 'in.('.implode(',', $boardIds).')',
                    'order' => 'position.asc',
                ])->json();

                $gameByBoard = [];
                foreach ($sels ?: [] as $s) {
                    $bid = $s['scoreboard_id'] ?? null;
                    $gid = $s['game_id'] ?? null;
                    if ($bid && $gid && !isset($gameByBoard[$bid])) {
                        $gameByBoard[$bid] = $gid;
                    }
                }

                foreach ($screens as $key) {
                    $bid = $boardByKey[$key] ?? null;
                    if ($bid && isset($gameByBoard[$bid])) {
                        $gameIds[$key] = $gameByBoard[$bid];
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    return view('scoreboard_videoled', [
        'screens' => $screens,
        'gameIds' => $gameIds,
    ]);
})->name('scoreboard.videoled');

/** Video LED 2048×1024 — 4 blocos a rodar parceiros do festival. */
Route::get('/scoreboard/parceiros', function (Request $request) {
    if (app()->bound('debugbar')) {
        app('debugbar')->disable();
    }

    $slug = trim((string) $request->query('slug', '3-open-dos-ouricos'));
    if ($slug === '' || ! preg_match('/^[a-z0-9-]{3,80}$/i', $slug)) {
        $slug = '3-open-dos-ouricos';
    }

    $partners = [];
    $base = rtrim((string) config('services.academy.base_url'), '/');
    $secret = (string) config('services.academy.bridge_secret');
    if ($base !== '' && $secret !== '') {
        try {
            $res = Http::withToken($secret)
                ->acceptJson()
                ->timeout(10)
                ->get($base.'/api/scoreboard/partners', [
                    'slug' => $slug,
                ]);
            if ($res->ok()) {
                $partners = $res->json('partners') ?? [];
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    return view('scoreboard_parceiros', [
        'partners' => is_array($partners) ? $partners : [],
        'slug' => $slug,
    ]);
})->name('scoreboard.parceiros');

Route::get('/scoreboard/{screen?}', function (string $screen = 'default') {
    return view('scoreboard', ['screen' => $screen]); // o Blade já usa $screen
})->where('screen', '[A-Za-z0-9_-]+');

Route::get('/scoreboard/{screen}/gallery', function (string $screen) {
    return view('scoreboard_gallery', ['screen' => $screen]);
})->name('scoreboard.gallery');

Route::get('/scoreboard/{screen}/compact', function (string $screen) {
    return view('scoreboard_compact', ['screen' => $screen]);
})->name('scoreboard.compact');

/** Totem LED 256×512 — apresentação com fotos (não altera compact/gallery). */
Route::get('/scoreboard/{screen}/totem', function (string $screen) {
    if (app()->bound('debugbar')) {
        app('debugbar')->disable();
    }

    return view('scoreboard_totem', [
        'screen' => $screen,
    ]);
})->where('screen', '[A-Za-z0-9_-]+')->name('scoreboard.totem');

Route::get('/calendario', function (Request $request) {
    // Ano via ?events-year=2026 (igual ao exemplo)
    $year = (int)($request->query('events-year', now()->year));

    return view('calendario', [
        'year' => $year,
    ]);
});

Route::get('/api/calendario', function (Request $request) {
    $year = (int)($request->query('year', now()->year));
    $q = trim((string)$request->query('q', ''));

    $start = sprintf('%04d-01-01', $year);
    $end   = sprintf('%04d-12-31', $year);

    $base = rtrim(config('services.padel_calendar_supabase.url'), '/');
    $key  = config('services.padel_calendar_supabase.anon');

    $url = $base . '/rest/v1/v_torneios_com_categorias';

    // filtro por ano (data_inicio)
    $params = [
        'select' => 'id,nome,clube,data_inicio,data_fim,preco_publico,preco_socio,categorias,banner_path,url_inscricao',
        'data_inicio' => "gte.$start",
        'data_inicio' => "gte.$start", // placeholder (vai ser sobrescrito? não)
    ];

    // Em vez de params duplicados, vamos montar query manualmente (mais claro)
    $query = http_build_query([
        'select' => 'id,nome,clube,clube_logo_path,data_inicio,data_fim,preco_publico,preco_socio,categorias,banner_path,url_inscricao',
        'data_inicio' => "gte.$start",
        'data_inicio' => "gte.$start",
    ]);

    // Laravel não gosta de keys repetidas em arrays; fazemos query string manual:
    $query = 'select=' . rawurlencode('id,nome,clube,clube_logo_path,data_inicio,data_fim,preco_publico,preco_socio,categorias,banner_path,url_inscricao')
           . '&data_inicio=gte.' . rawurlencode($start)
           . '&data_inicio=lte.' . rawurlencode($end)
           . '&order=' . rawurlencode('data_inicio.asc');

    $res = Http::withHeaders([
        'apikey' => $key,
        'Authorization' => 'Bearer ' . $key,
        'Accept' => 'application/json',
    ])->get($url . '?' . $query);

    if (!$res->ok()) {
        return response()->json([
            'error' => 'Supabase error',
            'status' => $res->status(),
            'body' => $res->json(),
        ], 500);
    }

    $data = $res->json() ?? [];

    // buscar anos disponíveis (datas de todos os torneios)
    $yearsUrl = $base . '/rest/v1/torneios';
    $yearsQuery = 'select=' . rawurlencode('data_inicio') . '&limit=10000';

    $yearsRes = \Illuminate\Support\Facades\Http::withHeaders([
    'apikey' => $key,
    'Authorization' => 'Bearer ' . $key,
    'Accept' => 'application/json',
    ])->get($yearsUrl . '?' . $yearsQuery);

    $years = [];
    if ($yearsRes->ok()) {
    foreach (($yearsRes->json() ?? []) as $r) {
        $d = $r['data_inicio'] ?? null;
        if ($d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        $years[(int)substr($d, 0, 4)] = true;
        }
    }
    }
    $years = array_keys($years);
    sort($years);


    // Pesquisa simples no backend (opcional) — nome/clube/categorias
    if ($q !== '') {
        $qq = mb_strtolower($q);
        $data = array_values(array_filter($data, function ($ev) use ($qq) {
            $cats = '';
            if (isset($ev['categorias']) && is_array($ev['categorias'])) {
                foreach ($ev['categorias'] as $c) {
                    $cats .= ' ' . ($c['codigo'] ?? '') . ' ' . ($c['nome'] ?? '');
                }
            }
            $hay = mb_strtolower(($ev['nome'] ?? '') . ' ' . ($ev['clube'] ?? '') . ' ' . $cats);
            return str_contains($hay, $qq);
        }));
    }

    $base = $url . '/storage/v1/object/public/';
    foreach ($data as &$ev) {
        $path = $ev['banner_path'] ?? null;
        $ev['banner_url'] = $path ? $path : null;

        $logo = $ev['clube_logo_path'] ?? null;
        $ev['clube_logo_url'] = $logo ? $logo : null;
    }
    unset($ev);

    // devolve
    return response()->json([
        'year' => $year,
        'years' => $years,
        'count' => count($data),
        'events' => $data,
    ]);
});
