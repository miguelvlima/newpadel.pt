<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Scoreboard minimal para TVs antigas (Hisense): dados via REST no servidor,
 * sem ES modules / supabase-js no browser.
 */
class ScoreboardLite
{
    /** @var array<string, array{key:string,label:string}> */
    public const COURTS = [
        '1' => ['key' => 'REMAX', 'label' => 'REMAX'],
        '2' => ['key' => 'PERMEDIA', 'label' => 'PERMEDIA'],
        '3' => ['key' => 'AURA', 'label' => 'AURA EVENT LAB'],
        '4' => ['key' => 'HEINEKEN', 'label' => 'HEINEKEN'],
    ];

    public static function court(string $n): ?array
    {
        return self::COURTS[$n] ?? null;
    }

    public static function livePayload(string $screenKey): array
    {
        $key = strtoupper(trim($screenKey));

        return Cache::remember('sb_lite_live_'.$key, 2, function () use ($key) {
            return self::fetchLivePayload($key);
        });
    }

    private static function fetchLivePayload(string $key): array
    {
        $label = $key;
        foreach (self::COURTS as $c) {
            if ($c['key'] === $key) {
                $label = $c['label'];
                break;
            }
        }

        $empty = [
            'ok' => true,
            'screen' => $key,
            'court' => $label,
            'category' => '',
            'group' => '',
            'empty' => true,
            'game' => null,
            'ts' => time(),
        ];

        $sbUrl = rtrim((string) config('services.supabase.url'), '/');
        $sbAnon = (string) config('services.supabase.anon');
        if ($sbUrl === '' || $sbAnon === '') {
            return array_merge($empty, ['ok' => false, 'error' => 'supabase_config']);
        }

        $headers = [
            'apikey' => $sbAnon,
            'Authorization' => 'Bearer '.$sbAnon,
            'Accept' => 'application/json',
        ];

        try {
            $board = Http::withHeaders($headers)->timeout(4)->get($sbUrl.'/rest/v1/scoreboards', [
                'select' => 'id,key,title,positions',
                'key' => 'eq.'.$key,
                'limit' => 1,
            ])->json();

            $board = is_array($board) && isset($board[0]) ? $board[0] : null;
            if (! $board || empty($board['id'])) {
                return array_merge($empty, ['error' => 'screen_not_found']);
            }

            if (! empty($board['title'])) {
                $label = (string) $board['title'];
            }

            $sels = Http::withHeaders($headers)->timeout(4)->get($sbUrl.'/rest/v1/scoreboard_selections', [
                'select' => 'position,game_id',
                'scoreboard_id' => 'eq.'.$board['id'],
                'order' => 'position.asc',
            ])->json();

            $gameId = null;
            foreach ($sels ?: [] as $s) {
                if (! empty($s['game_id'])) {
                    $gameId = $s['game_id'];
                    break;
                }
            }

            if (! $gameId) {
                return array_merge($empty, [
                    'court' => $label,
                    'screen' => $key,
                ]);
            }

            $games = Http::withHeaders($headers)->timeout(4)->get($sbUrl.'/rest/v1/games', [
                'select' => 'id,player1,player2,player3,player4,format,score,server,court_id,tournament_match_id',
                'id' => 'eq.'.$gameId,
                'limit' => 1,
            ])->json();

            $game = is_array($games) && isset($games[0]) ? $games[0] : null;
            if (! $game) {
                return array_merge($empty, [
                    'court' => $label,
                    'screen' => $key,
                    'error' => 'game_missing',
                ]);
            }

            $meta = self::matchMeta($game['tournament_match_id'] ?? null);

            return [
                'ok' => true,
                'screen' => $key,
                'court' => $label,
                'category' => $meta['category'],
                'group' => $meta['group'],
                'empty' => false,
                'game' => self::normalizeGame($game),
                'ts' => time(),
            ];
        } catch (\Throwable $e) {
            report($e);

            return array_merge($empty, [
                'ok' => false,
                'error' => 'fetch_failed',
                'message' => $e->getMessage(),
            ]);
        }
    }

    /** @return array{category:string,group:string} */
    private static function matchMeta(mixed $matchId): array
    {
        $empty = ['category' => '', 'group' => ''];
        $id = is_string($matchId) ? trim($matchId) : '';
        if ($id === '' || ! preg_match('/^[0-9a-fA-F-]{36}$/', $id)) {
            return $empty;
        }

        $base = rtrim((string) config('services.academy.base_url'), '/');
        $secret = (string) config('services.academy.bridge_secret');
        if ($base === '' || $secret === '') {
            return $empty;
        }

        $cached = Cache::get('sb_lite_meta_'.$id);
        if (is_array($cached) && (($cached['category'] ?? '') !== '' || ($cached['group'] ?? '') !== '')) {
            return $cached;
        }

        try {
            $res = Http::withToken($secret)
                ->acceptJson()
                ->timeout(3)
                ->get($base.'/api/scoreboard/match-context', [
                    'matchId' => $id,
                ]);
            if (! $res->ok()) {
                return $empty;
            }
            $data = $res->json();
            $category = trim((string) ($data['categoryName'] ?? ''));
            $code = trim((string) ($data['groupCode'] ?? ''));
            $phase = strtolower(trim((string) ($data['phase'] ?? '')));
            $br = $data['bracketRound'] ?? null;
            $total = $data['bracketRoundCount'] ?? null;
            $group = trim((string) ($data['groupLabel'] ?? ''));

            if ($phase === 'eliminatorio' && is_numeric($br) && is_numeric($total) && (int) $total > 0) {
                $r = (int) $br;
                $t = (int) $total;
                if ($r === $t) {
                    $group = 'Final';
                } elseif ($r === $t - 1) {
                    $group = 'Meias-finais';
                } elseif ($r === $t - 2 && $t >= 3) {
                    $group = 'Quartos';
                } else {
                    $group = 'Ronda '.$r;
                }
            } elseif ($group === '' && $code !== '') {
                $group = preg_match('/^grupo\b/i', $code) ? $code : 'Grupo '.$code;
            }

            $out = [
                'category' => $category,
                'group' => $group,
            ];
            if ($category !== '' || $group !== '') {
                Cache::put('sb_lite_meta_'.$id, $out, 120);
            }

            return $out;
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    private static function normalizeGame(array $game): array
    {
        $format = strtolower((string) ($game['format'] ?? 'best_of_3'));
        $isGp = str_ends_with($format, '_gp');
        $isProset = str_starts_with($format, 'proset');
        $isSuper = str_starts_with($format, 'super_tiebreak');
        $gamesToWin = $isProset ? 9 : 6;
        $setsToWin = $isProset ? 1 : 2;

        $score = is_array($game['score'] ?? null) ? $game['score'] : [];
        $sets = isset($score['sets']) && is_array($score['sets']) ? array_slice($score['sets'], 0, 3) : [];
        $cur = isset($score['current']) && is_array($score['current']) ? $score['current'] : [];

        $setConcluded = [];
        for ($i = 0; $i < 3; $i++) {
            $setConcluded[$i] = self::isSetConcluded($sets[$i] ?? null, $gamesToWin, $isProset, $isSuper, $i);
        }

        $won = self::countWonSets($sets, $setConcluded);
        $matchOver = ($won[0] >= $setsToWin) || ($won[1] >= $setsToWin);
        $currentIndex = 0;
        foreach ($setConcluded as $done) {
            if ($done) {
                $currentIndex++;
            } else {
                break;
            }
        }

        $g1 = (int) ($cur['games_team1'] ?? 0);
        $g2 = (int) ($cur['games_team2'] ?? 0);
        $p1 = (int) ($cur['points_team1'] ?? 0);
        $p2 = (int) ($cur['points_team2'] ?? 0);
        $tb1 = (int) ($cur['tb_team1'] ?? 0);
        $tb2 = (int) ($cur['tb_team2'] ?? 0);
        $normalTb = (! $isProset) && $g1 === $gamesToWin && $g2 === $gamesToWin;
        $superTb = $isSuper && ! $matchOver && $won[0] === 1 && $won[1] === 1;

        $cols = [];
        for ($i = 0; $i < 3; $i++) {
            if ($isProset && $i > 0) {
                break;
            }
            $show = false;
            if ($isProset) {
                $show = true;
            } elseif ($setConcluded[$i]) {
                $show = true;
            } elseif (! $matchOver && $currentIndex === $i) {
                $show = true;
            }
            if (! $show) {
                continue;
            }

            $title = $isProset ? 'PROSET' : ($i === 0 ? '1º SET' : ($i === 1 ? '2º SET' : ($isSuper ? 'SUPER TB' : '3º SET')));
            if ($i === 2 && $isSuper) {
                $title = 'SUPER TB';
            }

            $t1 = '';
            $t2 = '';
            if ($isProset) {
                $ss = $sets[0] ?? null;
                if (self::isSetConcluded($ss, $gamesToWin, true, false, 0)) {
                    $t1 = (string) (int) ($ss['team1'] ?? $g1);
                    $t2 = (string) (int) ($ss['team2'] ?? $g2);
                } else {
                    $t1 = (string) $g1;
                    $t2 = (string) $g2;
                }
            } elseif ($normalTb && $i === $currentIndex) {
                $t1 = '6';
                $t2 = '6';
            } elseif (! $matchOver && $currentIndex === $i) {
                $t1 = (string) $g1;
                $t2 = (string) $g2;
            } else {
                $ss = $sets[$i] ?? null;
                if ($ss) {
                    $t1 = (string) (int) ($ss['team1'] ?? 0);
                    $t2 = (string) (int) ($ss['team2'] ?? 0);
                }
            }

            $cols[] = ['title' => $title, 't1' => $t1, 't2' => $t2, 'done' => (bool) ($setConcluded[$i] ?? false)];
        }

        $live = null;
        if (! $matchOver) {
            if ($superTb) {
                $live = [
                    'title' => 'SUPER TB',
                    't1' => (string) ($tb1 ?: $g1),
                    't2' => (string) ($tb2 ?: $g2),
                ];
            } elseif ($normalTb) {
                $live = [
                    'title' => 'TB',
                    't1' => (string) $tb1,
                    't2' => (string) $tb2,
                ];
            } else {
                $live = [
                    'title' => 'JOGO',
                    't1' => self::tennisPoint($p1, $isGp),
                    't2' => self::tennisPoint($p2, $isGp),
                ];
            }
        }

        return [
            'id' => $game['id'] ?? null,
            'team1' => [
                self::shortName((string) ($game['player1'] ?? '')),
                self::shortName((string) ($game['player2'] ?? '')),
            ],
            'team2' => [
                self::shortName((string) ($game['player3'] ?? '')),
                self::shortName((string) ($game['player4'] ?? '')),
            ],
            'cols' => $cols,
            'live' => $live,
            'server' => (int) ($game['server'] ?? 0),
            'matchOver' => $matchOver,
        ];
    }

    private static function tennisPoint(int $n, bool $gp): string
    {
        $map = [0, 15, 30, 40, 'AD'];
        if ($n < 0) {
            return '—';
        }

        return (string) $map[min($n, $gp ? 3 : 4)];
    }

    private static function isSetConcluded(?array $s, int $gamesToWin, bool $isProset, bool $isSuper, int $i): bool
    {
        if (! $s) {
            return false;
        }
        $t1 = (int) ($s['team1'] ?? 0);
        $t2 = (int) ($s['team2'] ?? 0);
        $maxV = max($t1, $t2);
        $minV = min($t1, $t2);
        $diff = abs($t1 - $t2);
        if ($isSuper && $i === 2) {
            return ($maxV >= 10) && ($diff >= 2);
        }
        if ($isProset) {
            return ($maxV >= 9) && ($diff >= 2);
        }
        if ($maxV === 7 && ($minV === 5 || $minV === 6)) {
            return true;
        }

        return ($maxV >= $gamesToWin) && ($diff >= 2);
    }

    /** @param array<int,bool> $setConcluded */
    private static function countWonSets(array $sets, array $setConcluded): array
    {
        $w1 = 0;
        $w2 = 0;
        for ($i = 0; $i < 3; $i++) {
            if (empty($setConcluded[$i])) {
                continue;
            }
            $s = $sets[$i] ?? [];
            $t1 = (int) ($s['team1'] ?? 0);
            $t2 = (int) ($s['team2'] ?? 0);
            if ($t1 > $t2) {
                $w1++;
            } elseif ($t2 > $t1) {
                $w2++;
            }
        }

        return [$w1, $w2];
    }

    private static function shortName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '') {
            return '—';
        }
        $parts = explode(' ', $name);
        if (count($parts) === 1) {
            return mb_strtoupper($parts[0]);
        }
        $first = $parts[0];
        $last = $parts[count($parts) - 1];
        $ini = mb_strtoupper(mb_substr($first, 0, 1)).'.';

        return mb_strtoupper($ini.' '.$last);
    }
}
