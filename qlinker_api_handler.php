<?php
/**
 * qlinker_api_handler.php — Fast Server-Side QLinker Bot Engine for MSpot PC Web UI.
 *
 * Mirrors the offline Android QLinker Bot 1-to-1 while writing directly into the shared
 * `/var/www/html/mspot/data/mspot_qlinker.db` (unified chats, telemetry, and Mphathisias Wishlist).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/qlinker_db.php';
require_once __DIR__ . '/smart_recommender.php';

function qlNewId(string $prefix): string {
    return $prefix . '_' . base_convert((string)(int)(microtime(true) * 1000000), 10, 36) . '_' . bin2hex(random_bytes(3));
}

function qlCategoryLabel(string $cat): string {
    switch (strtolower(trim($cat))) {
        case 'pop': return 'Pop';
        case 'hiphop': return 'Hip-Hop';
        case 'trap': return 'Trap';
        case 'gospel': return 'Gospel';
        case 'amapiano': return 'Amapiano';
        case 'country': return 'Country';
        case 'traditional zimbabwe': return 'Trad. Zim';
        default: return 'Other';
    }
}

function qlRootChips(): array {
    return [
        ['command' => 'cmd:search', 'label' => 'Quick Search', 'icon_key' => 'search'],
        ['command' => 'cmd:recommend', 'label' => 'Recommend Flow', 'icon_key' => 'recommend'],
        ['command' => 'cmd:random', 'label' => 'Random Song', 'icon_key' => 'random'],
        ['command' => 'cmd:categories', 'label' => 'By Category', 'icon_key' => 'category'],
        ['command' => 'cmd:wishlist_add', 'label' => 'Add Wishlist', 'icon_key' => 'wishlist_add'],
        ['command' => 'cmd:wishlist_view', 'label' => 'My Wishlist', 'icon_key' => 'wishlist'],
    ];
}

function qlMatchCategoryKeyword(string $lower): ?string {
    switch ($lower) {
        case 'pop': return 'pop';
        case 'hiphop':
        case 'hip-hop':
        case 'hip hop':
        case 'rap': return 'hiphop';
        case 'trap': return 'trap';
        case 'gospel':
        case 'worship': return 'gospel';
        case 'amapiano':
        case 'piano': return 'amapiano';
        case 'country': return 'country';
        case 'traditional zimbabwe':
        case 'trad zim':
        case 'zim':
        case 'zimdancehall':
        case 'sungura': return 'traditional zimbabwe';
        case 'other': return 'other';
        default: return null;
    }
}

function qlInsertTelemetry(PDO $qdb, array $ev): string {
    $id = $ev['id'] ?? qlNewId('tel');
    $now = new DateTimeImmutable('now');
    $stmt = $qdb->prepare("
        INSERT INTO qlinker_telemetry (
            id, session_id, device_id, device_name, event_type, intent, query_text,
            category, track_id, track_title, track_artist, result_count, played,
            play_latency_ms, is_offline, hour_of_day, weekday, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $id,
        (string)($ev['session_id'] ?? ''),
        'mspot_web_pc',
        'MSpot PC',
        (string)($ev['event_type'] ?? 'query'),
        (string)($ev['intent'] ?? ''),
        (string)($ev['query_text'] ?? ''),
        (string)($ev['category'] ?? ''),
        (string)($ev['track_id'] ?? ''),
        (string)($ev['track_title'] ?? ''),
        (string)($ev['track_artist'] ?? ''),
        (int)($ev['result_count'] ?? 0),
        !empty($ev['played']) ? 1 : 0,
        (int)($ev['play_latency_ms'] ?? 0),
        0,
        (int)$now->format('G'),
        (int)$now->format('N'),
        $now->format('c'),
    ]);
    return $id;
}

function qlTrackToCard(array $apiTrack, string $sourceIntent, string $telId, int $shownAtMs, ?string $badge = null): array {
    $cat = strtolower(trim((string)($apiTrack['category'] ?? 'other'))) ?: 'other';
    $plays = (int)($apiTrack['play_count'] ?? 0);
    $playsTag = $plays > 0 ? " • {$plays}p" : '';
    return [
        'kind'               => 'track',
        'entity_id'          => (string)$apiTrack['id'],
        'title'              => (string)($apiTrack['title'] ?? $apiTrack['name'] ?? 'Unknown Title'),
        'subtitle'           => (string)($apiTrack['artist'] ?? 'Local Music') . ' • ' . qlCategoryLabel($cat) . $playsTag,
        'category'           => $cat,
        'badge'              => $badge ?: strtoupper(qlCategoryLabel($cat)),
        'source_intent'      => $sourceIntent,
        'telemetry_event_id' => $telId,
        'shown_at_ms'        => $shownAtMs,
        'art_url'            => (string)($apiTrack['artUrl'] ?? ('art.php?id=' . urlencode((string)$apiTrack['id']))),
        'is_favorite'        => (int)($apiTrack['is_favorite'] ?? 0),
        'play_count'         => $plays,
    ];
}

function qlTruncate(string $str, int $max): string {
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($str, 'UTF-8') > $max ? (mb_substr($str, 0, $max, 'UTF-8') . '…') : $str;
    }
    return strlen($str) > $max ? (substr($str, 0, $max) . '…') : $str;
}

function qlPersistTurn(PDO $qdb, string $sessionId, array $userMsg, array $botMsg): void {
    $nowIso = date('c');
    $check = $qdb->prepare("SELECT message_count FROM qlinker_sessions WHERE id = ? LIMIT 1");
    $check->execute([$sessionId]);
    $existing = $check->fetch(PDO::FETCH_ASSOC);

    $snippet = qlTruncate(trim((string)preg_replace('/\s+/', ' ', (string)($botMsg['text'] ?? ''))), 90);

    if (!$existing) {
        $rawTitle = trim((string)($userMsg['text'] ?? 'QLinker Chat'));
        $title = $rawTitle !== '' ? qlTruncate($rawTitle, 44) : 'QLinker Chat';
        $qdb->prepare("
            INSERT INTO qlinker_sessions (id, device_id, device_name, title, message_count, last_snippet, created_at, updated_at)
            VALUES (?, 'mspot_web_pc', 'MSpot PC', ?, 2, ?, ?, ?)
        ")->execute([$sessionId, $title, $snippet, $nowIso, $nowIso]);
    } else {
        $newCount = ((int)$existing['message_count']) + 2;
        $qdb->prepare("
            UPDATE qlinker_sessions
            SET message_count = ?, last_snippet = ?, updated_at = ?
            WHERE id = ?
        ")->execute([$newCount, $snippet, $nowIso, $sessionId]);
    }

    $mStmt = $qdb->prepare("
        INSERT OR REPLACE INTO qlinker_messages
            (id, session_id, device_id, role, text, intent, cards_json, chips_json, is_offline, created_at)
        VALUES (?, ?, 'mspot_web_pc', ?, ?, ?, ?, ?, 0, ?)
    ");
    foreach ([$userMsg, $botMsg] as $m) {
        $mStmt->execute([
            (string)$m['id'],
            $sessionId,
            (string)$m['role'],
            (string)$m['text'],
            (string)($m['intent'] ?? ''),
            json_encode($m['cards'] ?? [], JSON_UNESCAPED_UNICODE),
            json_encode($m['chips'] ?? [], JSON_UNESCAPED_UNICODE),
            (string)$m['created_at'],
        ]);
    }
}

function handleQLinkerPcAction(PDO $pdo, string $action): void {
    $qdb = getQLinkerDB();

    // ── 1. LOG TELEMETRY EVENT (open / card_played / queue_add) ──
    if ($action === 'qlinker_event') {
        $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        if (!is_array($body)) $body = [];
        $eventType = trim((string)($body['event_type'] ?? 'open'));
        $sessionId = trim((string)($body['session_id'] ?? ''));
        $telEventId = trim((string)($body['telemetry_event_id'] ?? ''));
        $latencyMs = max(0, min(600000, (int)($body['play_latency_ms'] ?? 0)));

        if ($eventType === 'card_played' && $telEventId !== '') {
            $qdb->prepare("
                UPDATE qlinker_telemetry
                SET played = 1,
                    play_latency_ms = CASE WHEN ? > 0 THEN ? ELSE play_latency_ms END
                WHERE id = ?
            ")->execute([$latencyMs, $latencyMs, $telEventId]);
        }

        $id = qlInsertTelemetry($qdb, [
            'session_id'      => $sessionId,
            'event_type'      => $eventType,
            'intent'          => (string)($body['intent'] ?? ''),
            'query_text'      => (string)($body['query_text'] ?? ''),
            'category'        => (string)($body['category'] ?? ''),
            'track_id'        => (string)($body['track_id'] ?? ''),
            'track_title'     => (string)($body['track_title'] ?? ''),
            'track_artist'    => (string)($body['track_artist'] ?? ''),
            'result_count'    => (int)($body['result_count'] ?? 0),
            'played'          => ($eventType === 'card_played') ? 1 : 0,
            'play_latency_ms' => $latencyMs,
        ]);

        echo json_encode(['ok' => true, 'id' => $id]);
        exit;
    }

    // ── 2. CHAT HISTORY LIST / LOAD / DELETE ──
    if ($action === 'qlinker_history') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $sub = (string)($body['sub'] ?? '');
            $sid = trim((string)($body['session_id'] ?? ''));
            if ($sub === 'delete' && $sid !== '') {
                $qdb->prepare("DELETE FROM qlinker_messages WHERE session_id = ?")->execute([$sid]);
                $qdb->prepare("DELETE FROM qlinker_sessions WHERE id = ?")->execute([$sid]);
                echo json_encode(['ok' => true, 'deleted' => true]);
                exit;
            }
            echo json_encode(['ok' => false, 'error' => 'Invalid history request']);
            exit;
        }

        $sid = trim((string)($_GET['session_id'] ?? ''));
        if ($sid !== '') {
            $stmt = $qdb->prepare("
                SELECT id, session_id, role, text, intent, cards_json, chips_json, is_offline, created_at
                FROM qlinker_messages
                WHERE session_id = ?
                ORDER BY created_at ASC
            ");
            $stmt->execute([$sid]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $messages = [];
            $trackIds = [];
            foreach ($rows as $r) {
                $cards = json_decode((string)($r['cards_json'] ?? '[]'), true);
                $chips = json_decode((string)($r['chips_json'] ?? '[]'), true);
                if (!is_array($cards)) $cards = [];
                if (!is_array($chips)) $chips = [];
                foreach ($cards as &$c) {
                    if (($c['kind'] ?? 'track') === 'track' && !empty($c['entity_id'])) {
                        $trackIds[] = (string)$c['entity_id'];
                        if (empty($c['art_url'])) {
                            $c['art_url'] = 'art.php?id=' . urlencode((string)$c['entity_id']);
                        }
                    }
                }
                unset($c);
                $messages[] = [
                    'id'         => $r['id'],
                    'session_id' => $r['session_id'],
                    'role'       => $r['role'],
                    'text'       => $r['text'],
                    'intent'     => $r['intent'],
                    'cards'      => $cards,
                    'chips'      => $chips,
                    'is_offline' => (int)$r['is_offline'] === 1,
                    'created_at' => $r['created_at'],
                ];
            }

            $tracksById = [];
            $uniqueIds = array_values(array_unique($trackIds));
            if (!empty($uniqueIds)) {
                $ph = implode(',', array_fill(0, count($uniqueIds), '?'));
                $tStmt = $pdo->prepare("SELECT * FROM music_tracks WHERE id IN ($ph)");
                $tStmt->execute($uniqueIds);
                while ($tr = $tStmt->fetch(PDO::FETCH_ASSOC)) {
                    $tracksById[$tr['id']] = formatTrackForApi($tr);
                }
            }

            echo json_encode([
                'ok'           => true,
                'session_id'   => $sid,
                'messages'     => $messages,
                'tracks_by_id' => $tracksById,
            ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $sessions = $qdb->query("
            SELECT id, device_name, title, message_count, last_snippet, created_at, updated_at
            FROM qlinker_sessions
            ORDER BY updated_at DESC
            LIMIT 60
        ")->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'ok'       => true,
            'sessions' => $sessions,
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ── 3. MAIN QLINKER CHAT QUERY ROUTER (`action=qlinker_query`) ──
    if ($action === 'qlinker_query') {
        $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        if (!is_array($body)) $body = [];

        $sessionId = trim((string)($body['session_id'] ?? '')) ?: qlNewId('sess');
        $raw = trim((string)($body['command'] ?? $body['text'] ?? ''));
        $displayLabel = trim((string)($body['display_label'] ?? ''));
        $step = trim((string)($body['step'] ?? 'root'));
        $currentTrackId = trim((string)($body['current_track_id'] ?? '')) ?: null;
        $excludeIds = is_array($body['exclude_ids'] ?? null)
            ? array_values(array_filter(array_map('strval', $body['exclude_ids'])))
            : [];

        $totalLibrary = (int)$pdo->query("SELECT COUNT(*) FROM music_tracks")->fetchColumn();
        $nowIso = date('c');
        $nowMs = (int)round(microtime(true) * 1000);

        // Initial greeting without persisting an empty user turn
        if ($raw === 'init:greeting') {
            $pendingWl = (int)$qdb->query("SELECT COUNT(*) FROM music_wishlist WHERE status = 'pending'")->fetchColumn();
            $wlNote = $pendingWl > 0 ? " • {$pendingWl} in Wishlist" : '';
            $greeting = [
                'id'         => qlNewId('msg'),
                'session_id' => $sessionId,
                'role'       => 'bot',
                'text'       => "MSpot QLinker ready on PC • " . number_format($totalLibrary) . " songs indexed{$wlNote}.\nPick a quick action below or type any song, artist, or genre for 1-click InstaPlay.",
                'intent'     => 'menu',
                'cards'      => [],
                'chips'      => qlRootChips(),
                'created_at' => $nowIso,
            ];
            echo json_encode([
                'ok'           => true,
                'session_id'   => $sessionId,
                'next_step'    => 'root',
                'bot_message'  => $greeting,
                'tracks_by_id' => new stdClass(),
            ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($raw === '') {
            echo json_encode(['ok' => false, 'error' => 'Empty command']);
            exit;
        }

        $userMsg = [
            'id'         => qlNewId('msg'),
            'session_id' => $sessionId,
            'role'       => 'user',
            'text'       => $displayLabel !== '' ? $displayLabel : $raw,
            'intent'     => str_starts_with($raw, 'cmd:') ? $raw : 'text',
            'cards'      => [],
            'chips'      => [],
            'created_at' => $nowIso,
        ];

        $lower = strtolower($raw);
        $nextStep = 'root';
        $tracksById = [];
        $botText = '';
        $botIntent = '';
        $botCards = [];
        $botChips = qlRootChips();
        $suggestedIds = [];

        $buildBot = function (string $text, string $intent, array $cards = [], array $chips = []) use ($sessionId): array {
            return [
                'id'         => qlNewId('msg'),
                'session_id' => $sessionId,
                'role'       => 'bot',
                'text'       => $text,
                'intent'     => $intent,
                'cards'      => $cards,
                'chips'      => $chips,
                'created_at' => date('c'),
            ];
        };

        $doCategoryMenu = function () use ($pdo, &$botText, &$botIntent, &$botChips) {
            $counts = [];
            foreach (MSPOT_CATEGORIES as $c) $counts[$c] = 0;
            foreach ($pdo->query("SELECT LOWER(COALESCE(NULLIF(category, ''), 'other')) AS c, COUNT(*) AS n FROM music_tracks GROUP BY c") as $r) {
                $counts[$r['c']] = (int)$r['n'];
            }
            $chips = [];
            foreach (MSPOT_CATEGORIES as $c) {
                if (($counts[$c] ?? 0) > 0) {
                    $chips[] = [
                        'command'  => 'cmd:cat:' . $c,
                        'label'    => qlCategoryLabel($c) . ' (' . $counts[$c] . ')',
                        'icon_key' => 'category',
                    ];
                }
            }
            $chips[] = ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'];
            $botText = 'Pick any of the 8 music categories for instant playable tracks:';
            $botIntent = 'category';
            $botChips = $chips;
        };

        $doCategoryPicks = function (string $cat) use ($pdo, $qdb, $sessionId, $nowMs, &$botText, &$botIntent, &$botCards, &$botChips, &$tracksById) {
            $normCat = strtolower(trim($cat));
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM music_tracks WHERE LOWER(COALESCE(NULLIF(category, ''), 'other')) = ?");
            $cntStmt->execute([$normCat]);
            $totalCat = (int)$cntStmt->fetchColumn();

            qlInsertTelemetry($qdb, [
                'session_id'   => $sessionId,
                'event_type'   => 'query',
                'intent'       => 'category',
                'category'     => $normCat,
                'result_count' => $totalCat,
            ]);

            if ($totalCat === 0) {
                $botText = 'No tracks found in ' . qlCategoryLabel($normCat) . '.';
                $botIntent = 'category';
                $botChips = [
                    ['command' => 'cmd:categories', 'label' => 'Other Categories', 'icon_key' => 'category'],
                    ['command' => 'cmd:random', 'label' => 'Random Song', 'icon_key' => 'random'],
                    ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
                ];
                return;
            }

            // 3 top played/favorited + 3 randomized fresh picks
            $topStmt = $pdo->prepare("
                SELECT * FROM music_tracks
                WHERE LOWER(COALESCE(NULLIF(category, ''), 'other')) = ?
                ORDER BY play_count DESC, is_favorite DESC, RANDOM()
                LIMIT 10
            ");
            $topStmt->execute([$normCat]);
            $topPool = $topStmt->fetchAll(PDO::FETCH_ASSOC);
            shuffle($topPool);
            $picks = array_slice($topPool, 0, 3);
            $pickedIds = array_column($picks, 'id');

            $freshStmt = $pdo->prepare("
                SELECT * FROM music_tracks
                WHERE LOWER(COALESCE(NULLIF(category, ''), 'other')) = ?
                ORDER BY RANDOM()
                LIMIT 10
            ");
            $freshStmt->execute([$normCat]);
            foreach ($freshStmt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                if (count($picks) >= 6) break;
                if (!in_array($fr['id'], $pickedIds, true)) {
                    $picks[] = $fr;
                    $pickedIds[] = $fr['id'];
                }
            }

            $cards = [];
            foreach ($picks as $row) {
                $apiT = formatTrackForApi($row);
                $tracksById[$apiT['id']] = $apiT;
                $telId = qlInsertTelemetry($qdb, [
                    'session_id'   => $sessionId,
                    'event_type'   => 'card_shown',
                    'intent'       => 'category',
                    'category'     => $normCat,
                    'track_id'     => $apiT['id'],
                    'track_title'  => $apiT['title'],
                    'track_artist' => $apiT['artist'],
                    'result_count' => count($picks),
                ]);
                $cards[] = qlTrackToCard($apiT, 'category', $telId, $nowMs, qlCategoryLabel($normCat));
            }

            $botText = qlCategoryLabel($normCat) . " • " . number_format($totalCat) . " tracks ready. Click any song for InstaPlay:";
            $botIntent = 'category';
            $botCards = $cards;
            $botChips = [
                ['command' => 'cmd:cat:' . $normCat, 'label' => 'More ' . qlCategoryLabel($normCat), 'icon_key' => 'random'],
                ['command' => 'cmd:categories', 'label' => 'All Categories', 'icon_key' => 'category'],
                ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
            ];
        };

        $doRecommend = function () use ($pdo, $qdb, $sessionId, $nowMs, $excludeIds, $currentTrackId, &$botText, &$botIntent, &$botCards, &$botChips, &$tracksById, &$suggestedIds) {
            $smart = srBuildSmartFlow($pdo, $qdb, $excludeIds, $currentTrackId, 3);
            $flow = $smart['flow'] ?? [];
            if (empty($flow)) {
                $botText = 'Library is empty.';
                $botIntent = 'recommend';
                return;
            }

            $firstCat = strtolower(trim((string)($flow[0]['track']['category'] ?? 'other'))) ?: 'other';
            qlInsertTelemetry($qdb, [
                'session_id'   => $sessionId,
                'event_type'   => 'query',
                'intent'       => 'recommend',
                'category'     => $firstCat,
                'result_count' => count($flow),
            ]);

            $cards = [];
            foreach ($flow as $item) {
                $apiT = formatTrackForApi($item['track']);
                $cat = strtolower(trim((string)($apiT['category'] ?? 'other'))) ?: 'other';
                $tracksById[$apiT['id']] = $apiT;
                $suggestedIds[] = $apiT['id'];

                $telId = qlInsertTelemetry($qdb, [
                    'session_id'   => $sessionId,
                    'event_type'   => 'card_shown',
                    'intent'       => 'recommend',
                    'category'     => $cat,
                    'track_id'     => $apiT['id'],
                    'track_title'  => $apiT['title'],
                    'track_artist' => $apiT['artist'],
                    'result_count' => count($flow),
                ]);

                $card = qlTrackToCard($apiT, 'recommend', $telId, $nowMs, $item['role_label'] . ' • ' . $item['confidence'] . '%');
                $card['flow_step'] = (int)$item['step'];
                $card['confidence'] = (int)$item['confidence'];
                $card['flow_reason'] = (string)$item['reason'];
                $cards[] = $card;
            }

            $winLabel = (string)($smart['window_label'] ?? 'Smart');
            $botText = "{$winLabel} Smart Flow — predicted from your session transitions, top genres & QLinker habits:";
            $botIntent = 'recommend';
            $botCards = $cards;
            $botChips = [
                ['command' => 'cmd:recommend', 'label' => 'Re-predict Flow', 'icon_key' => 'recommend'],
                ['command' => 'cmd:random', 'label' => 'Pure Random', 'icon_key' => 'random'],
                ['command' => 'cmd:categories', 'label' => 'By Category', 'icon_key' => 'category'],
                ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
            ];
        };

        $doRandom = function () use ($pdo, $qdb, $sessionId, $nowMs, $excludeIds, $totalLibrary, &$botText, &$botIntent, &$botCards, &$botChips, &$tracksById, &$suggestedIds) {
            $candidates = $pdo->query("SELECT * FROM music_tracks ORDER BY RANDOM() LIMIT 15")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($candidates)) {
                $botText = 'Library is empty.';
                $botIntent = 'random';
                return;
            }
            $filtered = array_values(array_filter($candidates, fn($r) => !in_array($r['id'], $excludeIds, true)));
            $pool = !empty($filtered) ? $filtered : $candidates;
            $pickedRow = $pool[array_rand($pool)];
            $apiT = formatTrackForApi($pickedRow);
            $tracksById[$apiT['id']] = $apiT;
            $suggestedIds[] = $apiT['id'];

            $cat = strtolower(trim((string)($apiT['category'] ?? 'other'))) ?: 'other';

            qlInsertTelemetry($qdb, [
                'session_id'   => $sessionId,
                'event_type'   => 'query',
                'intent'       => 'random',
                'category'     => $cat,
                'result_count' => 1,
            ]);
            $telId = qlInsertTelemetry($qdb, [
                'session_id'   => $sessionId,
                'event_type'   => 'card_shown',
                'intent'       => 'random',
                'category'     => $cat,
                'track_id'     => $apiT['id'],
                'track_title'  => $apiT['title'],
                'track_artist' => $apiT['artist'],
                'result_count' => 1,
            ]);

            $botText = "Surprise pick from your " . qlCategoryLabel($cat) . " vault (" . number_format($totalLibrary) . " songs):";
            $botIntent = 'random';
            $botCards = [qlTrackToCard($apiT, 'random', $telId, $nowMs, 'RANDOM')];
            $botChips = [
                ['command' => 'cmd:random', 'label' => 'Roll Again', 'icon_key' => 'random'],
                ['command' => 'cmd:recommend', 'label' => 'Recommend Song', 'icon_key' => 'recommend'],
                ['command' => 'cmd:search', 'label' => 'Quick Search', 'icon_key' => 'search'],
                ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
            ];
        };

        $doSearch = function (string $q) use ($pdo, $qdb, $sessionId, $nowMs, &$botText, &$botIntent, &$botCards, &$botChips, &$tracksById) {
            $cleanQ = trim($q);
            $lowerQ = strtolower($cleanQ);
            $tokens = array_values(array_filter(
                preg_split('/[\s\-_,.\'\/]+/', $lowerQ) ?: [],
                fn($tok) => strlen($tok) >= 2
            ));
            if (empty($tokens)) $tokens = [$lowerQ];

            $whereParts = [];
            $params = [];
            foreach ($tokens as $idx => $tok) {
                $k = ":t{$idx}";
                $whereParts[] = "(LOWER(title) LIKE {$k} OR LOWER(artist) LIKE {$k} OR LOWER(filename) LIKE {$k} OR LOWER(COALESCE(category,'')) LIKE {$k})";
                $params[$k] = '%' . $tok . '%';
            }

            $sql = "SELECT * FROM music_tracks WHERE " . implode(' AND ', $whereParts) . " ORDER BY play_count DESC, is_favorite DESC LIMIT 60";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Rank matches cleanly (exact title > prefix > substring > artist > play count)
            $scored = [];
            foreach ($rows as $r) {
                $tL = strtolower((string)($r['title'] ?? ''));
                $aL = strtolower((string)($r['artist'] ?? ''));
                $cL = strtolower((string)($r['category'] ?? ''));
                $score = 0;
                if ($tL === $lowerQ) $score += 200;
                if (str_starts_with($tL, $lowerQ)) $score += 110;
                if (strpos($tL, $lowerQ) !== false) $score += 75;
                if (strpos($aL, $lowerQ) !== false) $score += 55;
                if ($cL === $lowerQ) $score += 35;
                $score += min(30, ((int)($r['play_count'] ?? 0)) * 2);
                if ((int)($r['is_favorite'] ?? 0) === 1) $score += 12;
                $scored[] = ['score' => $score, 'row' => $r];
            }
            usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

            $totalMatches = count($scored);
            qlInsertTelemetry($qdb, [
                'session_id'   => $sessionId,
                'event_type'   => 'query',
                'intent'       => 'search',
                'query_text'   => $cleanQ,
                'result_count' => $totalMatches,
            ]);

            if ($totalMatches === 0) {
                $botText = "No song matched \"{$cleanQ}\" in your local library.\nSave it to your Wishlist so you can grab it later in Mphathisias Agents:";
                $botIntent = 'search';
                $botCards = [];
                $botChips = [
                    ['command' => 'cmd:wishlist_save:' . $cleanQ, 'label' => "Save \"{$cleanQ}\" to Wishlist", 'icon_key' => 'wishlist_add'],
                    ['command' => 'cmd:recommend', 'label' => 'Smart Recommend', 'icon_key' => 'recommend'],
                    ['command' => 'cmd:random', 'label' => 'Random Song', 'icon_key' => 'random'],
                    ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
                ];
                return;
            }

            $top = array_slice($scored, 0, 8);
            $cards = [];
            foreach ($top as $item) {
                $apiT = formatTrackForApi($item['row']);
                $tracksById[$apiT['id']] = $apiT;
                $telId = qlInsertTelemetry($qdb, [
                    'session_id'   => $sessionId,
                    'event_type'   => 'card_shown',
                    'intent'       => 'search',
                    'query_text'   => $cleanQ,
                    'category'     => (string)($apiT['category'] ?? 'other'),
                    'track_id'     => $apiT['id'],
                    'track_title'  => $apiT['title'],
                    'track_artist' => $apiT['artist'],
                    'result_count' => $totalMatches,
                ]);
                $cards[] = qlTrackToCard($apiT, 'search', $telId, $nowMs, 'INSTAPLAY');
            }

            $moreNote = $totalMatches >= 60 ? '60+' : (string)$totalMatches;
            $botText = "Found {$moreNote} matches for \"{$cleanQ}\". Click any song for instant playback:";
            $botIntent = 'search';
            $botCards = $cards;
            $botChips = [
                ['command' => 'cmd:wishlist_save:' . $cleanQ, 'label' => "Not here? Save \"{$cleanQ}\" to Wishlist", 'icon_key' => 'wishlist_add'],
                ['command' => 'cmd:search', 'label' => 'New Search', 'icon_key' => 'search'],
                ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
            ];
        };

        $doSaveWishlist = function (string $songQuery) use ($qdb, $sessionId, &$botText, &$botIntent, &$botCards, &$botChips) {
            $clean = trim($songQuery);
            if ($clean === '') {
                $botText = 'Type the song & artist you want to save to your Wishlist.';
                $botIntent = 'wishlist';
                return;
            }
            $res = qlinkerUpsertWishlistItem($qdb, [
                'query_text'    => $clean,
                'source_device' => 'MSpot PC',
                'status'        => 'pending',
            ]);
            $entry = $res['item'] ?? ['id' => '', 'query_text' => $clean, 'status' => 'pending', 'requested_count' => 1];
            qlInsertTelemetry($qdb, [
                'session_id'   => $sessionId,
                'event_type'   => 'wishlist_add',
                'intent'       => 'wishlist',
                'query_text'   => $clean,
                'result_count' => 1,
            ]);
            $reqNote = ((int)($entry['requested_count'] ?? 1)) > 1
                ? ('Wishlist • Requested ×' . (int)$entry['requested_count'])
                : 'Wishlist • Saved for manual MSpot Engine fetch';
            $botText = "Recorded \"{$entry['query_text']}\" in your Music Wishlist.\nIt is now viewable in Mphathisias Agents -> Music Wishlist (strictly manual capture — never auto-fetched).";
            $botIntent = 'wishlist';
            $botCards = [[
                'kind'            => 'wishlist',
                'entity_id'       => (string)$entry['id'],
                'title'           => (string)$entry['query_text'],
                'subtitle'        => $reqNote,
                'badge'           => 'PENDING',
                'source_intent'   => 'wishlist',
                'wishlist_status' => (string)($entry['status'] ?? 'pending'),
            ]];
            $botChips = [
                ['command' => 'cmd:wishlist_view', 'label' => 'View Wishlist', 'icon_key' => 'wishlist'],
                ['command' => 'cmd:wishlist_add', 'label' => 'Add Another', 'icon_key' => 'wishlist_add'],
                ['command' => 'cmd:random', 'label' => 'Random Song', 'icon_key' => 'random'],
                ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
            ];
        };

        $doViewWishlist = function () use ($qdb, &$botText, &$botIntent, &$botCards, &$botChips) {
            $items = qlinkerListWishlist($qdb, 'all');
            if (empty($items)) {
                $botText = 'Your Music Wishlist is empty. Search for a missing song or click Add Wishlist to record songs for Mphathisias Agents.';
                $botIntent = 'wishlist';
                $botCards = [];
                $botChips = [
                    ['command' => 'cmd:wishlist_add', 'label' => 'Add Wishlist', 'icon_key' => 'wishlist_add'],
                    ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
                ];
                return;
            }
            $pendingCount = count(array_filter($items, fn($r) => ($r['status'] ?? '') === 'pending'));
            $cards = [];
            foreach (array_slice($items, 0, 14) as $w) {
                $reqStr = ((int)$w['requested_count'] > 1) ? (' • ×' . (int)$w['requested_count']) : '';
                $cards[] = [
                    'kind'            => 'wishlist',
                    'entity_id'       => (string)$w['id'],
                    'title'           => (string)$w['query_text'],
                    'subtitle'        => strtoupper((string)$w['status']) . ' • ' . (string)($w['source_device'] ?: 'MSpot') . $reqStr,
                    'badge'           => ($w['status'] === 'fetched') ? 'FETCHED' : 'WISHLIST',
                    'source_intent'   => 'wishlist',
                    'wishlist_status' => (string)$w['status'],
                ];
            }
            $botText = "Music Wishlist: {$pendingCount} pending (" . count($items) . " total). Ready to fetch manually anytime on Mphathisias Agents (:9292/wishlist.php):";
            $botIntent = 'wishlist';
            $botCards = $cards;
            $botChips = [
                ['command' => 'cmd:wishlist_add', 'label' => 'Add Another', 'icon_key' => 'wishlist_add'],
                ['command' => 'cmd:stats', 'label' => 'QLinker Stats', 'icon_key' => 'stats'],
                ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
            ];
        };

        $doStats = function () use ($qdb, &$botText, &$botIntent, &$botCards, &$botChips) {
            $s = qlinkerGetAnalyticsStats($qdb);
            $t = $s['totals'];
            $c = $s['conversion'];
            $w = $s['wishlist'];
            $botText = "QLinker Telemetry Snapshot (PC + Mobile unified in mspot_qlinker.db):\n"
                . "• Opens: {$t['opens']}  |  InstaPlays: {$t['instaplays']}  |  Avg Latency: {$t['avg_play_latency_ms']}ms\n"
                . "• Random Song Play Likelihood: {$c['random_play_rate_pct']}% ({$c['random_played']}/{$c['random_shown']})\n"
                . "• Recommendation Hit Rate: {$c['recommend_play_rate_pct']}% ({$c['recommend_played']}/{$c['recommend_shown']})\n"
                . "• Wishlist: {$w['pending']} pending / {$w['fetched']} fetched ({$w['total']} total)";
            $botIntent = 'stats';
            $botCards = [];
            $botChips = qlRootChips();
        };

        // ── DISPATCH COMMANDS & NATURAL LANGUAGE ──
        if (in_array($lower, ['menu:root', 'menu', 'cancel', 'cmd:cancel'], true)) {
            $botText = 'MSpot QLinker ready. Pick a shortcut below or type any song, artist, or genre for instant playback:';
            $botIntent = 'menu';
            $botChips = qlRootChips();
        } elseif ($lower === 'cmd:search') {
            $nextStep = 'await_search';
            $botText = 'Type any song title, artist, or keyword to search all ' . number_format($totalLibrary) . ' songs instantly:';
            $botIntent = 'search';
            $botChips = [
                ['command' => 'cmd:recommend', 'label' => 'Recommend Flow', 'icon_key' => 'recommend'],
                ['command' => 'cmd:random', 'label' => 'Random Song', 'icon_key' => 'random'],
                ['command' => 'menu:root', 'label' => 'Main Menu', 'icon_key' => 'menu'],
            ];
        } elseif ($lower === 'cmd:categories' || in_array($lower, ['categories', 'genres', 'category'], true)) {
            $doCategoryMenu();
        } elseif (str_starts_with($lower, 'cmd:cat:')) {
            $doCategoryPicks(substr($raw, 8));
        } elseif ($lower === 'cmd:recommend' || in_array($lower, ['recommend', 'recommend song', 'recommend flow', 'smart flow', 'suggest', 'rec', 'what should i play'], true)) {
            $doRecommend();
        } elseif ($lower === 'cmd:random' || in_array($lower, ['random', 'random song', 'surprise', 'surprise me'], true)) {
            $doRandom();
        } elseif ($lower === 'cmd:wishlist_add') {
            $nextStep = 'await_wishlist';
            $botText = 'Type the song & artist to record in your Wishlist (e.g. "Jah Prayzah - Chiremerera").\nSaved straight to Mphathisias Agents Wishlist — never auto-fetched.';
            $botIntent = 'wishlist';
            $botChips = [
                ['command' => 'cmd:wishlist_view', 'label' => 'View Wishlist', 'icon_key' => 'wishlist'],
                ['command' => 'menu:root', 'label' => 'Cancel', 'icon_key' => 'menu'],
            ];
        } elseif (str_starts_with($lower, 'cmd:wishlist_save:')) {
            $doSaveWishlist(substr($raw, strlen('cmd:wishlist_save:')));
        } elseif (str_starts_with($lower, 'cmd:wishlist_delete:')) {
            $delId = trim(substr($raw, strlen('cmd:wishlist_delete:')));
            if ($delId !== '') {
                $qdb->prepare("DELETE FROM music_wishlist WHERE id = ?")->execute([$delId]);
            }
            $doViewWishlist();
        } elseif ($lower === 'cmd:wishlist_view' || in_array($lower, ['wishlist', 'my wishlist'], true)) {
            $doViewWishlist();
        } elseif ($lower === 'cmd:stats' || in_array($lower, ['stats', 'telemetry'], true)) {
            $doStats();
        } elseif ($step === 'await_wishlist') {
            $doSaveWishlist($raw);
        } elseif ($step === 'await_search') {
            $doSearch($raw);
        } elseif (
            str_starts_with($lower, 'wish ') ||
            str_starts_with($lower, 'wish:') ||
            str_starts_with($lower, 'wishlist ') ||
            str_starts_with($lower, 'wishlist:')
        ) {
            $sep = strpos($raw, ':') !== false ? strpos($raw, ':') : strpos($raw, ' ');
            $song = $sep !== false ? trim(substr($raw, $sep + 1)) : '';
            $doSaveWishlist($song);
        } elseif (($matchedCat = qlMatchCategoryKeyword($lower)) !== null) {
            $doCategoryPicks($matchedCat);
        } else {
            $doSearch($raw);
        }

        $botMsg = $buildBot($botText, $botIntent, $botCards, $botChips);
        qlPersistTurn($qdb, $sessionId, $userMsg, $botMsg);

        echo json_encode([
            'ok'            => true,
            'session_id'    => $sessionId,
            'next_step'     => $nextStep,
            'user_message'  => $userMsg,
            'bot_message'   => $botMsg,
            'tracks_by_id'  => empty($tracksById) ? new stdClass() : $tracksById,
            'suggested_ids' => $suggestedIds,
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
