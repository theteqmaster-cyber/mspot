<?php
/**
 * okum_bridge.php — Loopback-Only Real-Time Play & Favorite Sync Bridge
 * between Okum Desktop (~/.local/share/okum/okum.db) and MSpot (/var/www/html/mspot/data/mspot.db).
 *
 * Why a localhost HTTP bridge?
 *   Apache (`www-data`) owns mspot.db's SQLite WAL/SHM files, while Okum Desktop runs as `mphatic`.
 *   Routing all Okum -> MSpot writes through Apache guarantees single-writer WAL safety with zero
 *   file-permission or readonly-database collisions, while keeping MSpot's unified SQLite DB as the
 *   single source of truth for MSpot Web, Mobile APK, Master Pi, Smart Recommender, Wrapped, and Okum.
 */

require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Strictly loopback-only: deny LAN, Cloudflare Tunnel, or proxied external clients.
$remoteAddr = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$isLoopback = ($remoteAddr === '127.0.0.1' || $remoteAddr === '::1');
$hasProxy   = !empty($_SERVER['HTTP_CF_CONNECTING_IP']) || !empty($_SERVER['HTTP_X_FORWARDED_FOR']);
if (!$isLoopback || $hasProxy) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Loopback only']);
    exit;
}

$pdo    = getMSpotDB();
$action = (string)($_GET['action'] ?? $_POST['action'] ?? 'ping');
$rawIn  = file_get_contents('php://input');
$body   = is_string($rawIn) && trim($rawIn) !== '' ? (json_decode($rawIn, true) ?: []) : $_POST;
if (!is_array($body)) {
    $body = [];
}

/**
 * Normalize an incoming ISO timestamp to UTC ISO-8601 (`Y-m-d\TH:i:s+00:00`)
 * matching MSpot's `date('c')` convention so chronological sorting across surfaces is exact.
 */
function bridgeNormalizeIsoUtc(?string $raw, string $fallbackTz = 'Africa/Harare'): string {
    $s = trim((string)$raw);
    if ($s === '') {
        return gmdate('Y-m-d\TH:i:s+00:00');
    }
    try {
        // Detect explicit offset (Z, +HH:MM, -HH:MM) vs naive local timestamp from Okum Desktop
        if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $s)) {
            $dt = new DateTimeImmutable($s);
        } else {
            $dt = new DateTimeImmutable($s, new DateTimeZone($fallbackTz));
        }
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s+00:00');
    } catch (Throwable $e) {
        return gmdate('Y-m-d\TH:i:s+00:00');
    }
}

/**
 * Idempotently ingest a single Okum play event into mspot.db.play_events and (optionally)
 * increment music_tracks.play_count & update last_played_at / updated_at.
 *
 * Deduplicates on (surface, filepath, played_at) so retries or reconciliations NEVER double-count.
 */
function bridgeIngestPlayEvent(PDO $pdo, array $ev, bool $incrementCount = true): array {
    $filepath = trim((string)($ev['filepath'] ?? ''));
    if ($filepath === '') {
        return ['ok' => false, 'inserted' => false, 'reason' => 'missing_filepath'];
    }

    $surface    = trim((string)($ev['surface'] ?? 'okum_desktop')) ?: 'okum_desktop';
    $deviceId   = trim((string)($ev['device_id'] ?? 'okum_desktop')) ?: 'okum_desktop';
    $deviceName = trim((string)($ev['device_name'] ?? 'Okum Desktop')) ?: 'Okum Desktop';
    $playedAt   = bridgeNormalizeIsoUtc(isset($ev['played_at']) ? (string)$ev['played_at'] : null);
    $nowUtc     = gmdate('Y-m-d\TH:i:s+00:00');

    // Check dedup key (surface, filepath, played_at)
    $dupStmt = $pdo->prepare("
        SELECT id FROM play_events
        WHERE surface = ? AND filepath = ? AND played_at = ?
        LIMIT 1
    ");
    $dupStmt->execute([$surface, $filepath, $playedAt]);
    $alreadyLogged = (bool)$dupStmt->fetchColumn();

    // Lookup canonical track in mspot.db
    $trStmt = $pdo->prepare("SELECT * FROM music_tracks WHERE filepath = ? LIMIT 1");
    $trStmt->execute([$filepath]);
    $track = $trStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    // If newly downloaded track on disk hasn't been scanned into mspot.db yet, do a fast non-forced sync once
    if (!$track && is_file($filepath)) {
        syncMusicLibrary($pdo, false, false);
        $trStmt->execute([$filepath]);
        $track = $trStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $trackId  = $track ? (string)$track['id'] : substr(md5($filepath), 0, 16);
    $title    = trim((string)($ev['title'] ?? '')) ?: ($track['title'] ?? basename($filepath));
    $artist   = trim((string)($ev['artist'] ?? '')) ?: ($track['artist'] ?? 'Local Music');
    $duration = max((int)($ev['duration'] ?? 0), (int)($track['duration'] ?? 0));

    $inserted = false;
    $incremented = false;

    if (!$alreadyLogged) {
        $ins = $pdo->prepare("
            INSERT INTO play_events (
                track_id, filepath, title, artist, duration,
                surface, device_id, device_name, client_ip, played_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '127.0.0.1', ?)
        ");
        $ins->execute([
            $trackId, $filepath, $title, $artist, $duration,
            $surface, $deviceId, $deviceName, $playedAt
        ]);
        $inserted = true;

        if ($incrementCount && $track) {
            $curLast = (string)($track['last_played_at'] ?? '');
            $newLast = ($curLast === '' || $playedAt > $curLast) ? $playedAt : $curLast;
            $pdo->prepare("
                UPDATE music_tracks
                SET play_count = COALESCE(play_count, 0) + 1,
                    last_played_at = ?,
                    updated_at = ?
                WHERE id = ?
            ")->execute([$newLast, $nowUtc, $trackId]);
            $incremented = true;
            $trStmt->execute([$filepath]);
            $track = $trStmt->fetch(PDO::FETCH_ASSOC) ?: $track;
        }
    }

    return [
        'ok'          => true,
        'inserted'    => $inserted,
        'incremented' => $incremented,
        'duplicate'   => $alreadyLogged,
        'played_at'   => $playedAt,
        'track'       => $track ? [
            'id'             => $track['id'],
            'filepath'       => $track['filepath'],
            'play_count'     => (int)$track['play_count'],
            'last_played_at' => $track['last_played_at'],
            'is_favorite'    => (int)$track['is_favorite'],
            'updated_at'     => $track['updated_at'],
        ] : null,
    ];
}

if ($action === 'ping') {
    $row = $pdo->query("
        SELECT COUNT(*) AS tracks,
               SUM(COALESCE(play_count, 0)) AS total_plays,
               SUM(CASE WHEN is_favorite = 1 THEN 1 ELSE 0 END) AS favorites
        FROM music_tracks
    ")->fetch(PDO::FETCH_ASSOC);
    $evCount = (int)$pdo->query("SELECT COUNT(*) FROM play_events")->fetchColumn();
    echo json_encode([
        'ok'          => true,
        'tracks'      => (int)($row['tracks'] ?? 0),
        'total_plays' => (int)($row['total_plays'] ?? 0),
        'favorites'   => (int)($row['favorites'] ?? 0),
        'play_events' => $evCount,
        'server_time' => gmdate('Y-m-d\TH:i:s+00:00'),
    ]);
    exit;
}

if ($action === 'record_play') {
    $inc = array_key_exists('increment_count', $body) ? (bool)$body['increment_count'] : true;
    $res = bridgeIngestPlayEvent($pdo, $body, $inc);
    echo json_encode($res);
    exit;
}

if ($action === 'set_favorite') {
    $filepath = trim((string)($body['filepath'] ?? ''));
    if ($filepath === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Missing filepath']);
        exit;
    }
    $isFav  = !empty($body['is_favorite']) ? 1 : 0;
    $nowUtc = gmdate('Y-m-d\TH:i:s+00:00');
    $stmt = $pdo->prepare("UPDATE music_tracks SET is_favorite = ?, updated_at = ? WHERE filepath = ?");
    $stmt->execute([$isFav, $nowUtc, $filepath]);
    echo json_encode([
        'ok'          => true,
        'filepath'    => $filepath,
        'is_favorite' => $isFav,
        'updated'     => $stmt->rowCount(),
        'updated_at'  => $nowUtc,
    ]);
    exit;
}

if ($action === 'reconcile' || $action === 'one_time_backfill') {
    $events   = is_array($body['events'] ?? null) ? $body['events'] : [];
    $fullPull = !empty($body['full']) || empty($body['since']);
    $since    = trim((string)($body['since'] ?? ''));

    $ackedIds    = [];
    $insertedCnt = 0;
    $incCnt      = 0;
    $dupCnt      = 0;

    $pdo->beginTransaction();
    try {
        foreach ($events as $ev) {
            if (!is_array($ev)) continue;
            $evId = $ev['okum_event_id'] ?? $ev['id'] ?? null;
            $doInc = ($action === 'one_time_backfill' && array_key_exists('increment_count', $ev))
                ? (bool)$ev['increment_count']
                : true;
            $r = bridgeIngestPlayEvent($pdo, $ev, $doInc);
            if (!empty($r['ok'])) {
                if ($evId !== null) $ackedIds[] = $evId;
                if (!empty($r['inserted'])) $insertedCnt++;
                if (!empty($r['incremented'])) $incCnt++;
                if (!empty($r['duplicate'])) $dupCnt++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        exit;
    }

    // Pull unified track state from mspot.db back to Okum Desktop
    if ($fullPull) {
        $pullStmt = $pdo->query("
            SELECT filepath, play_count, last_played_at, is_favorite, updated_at
            FROM music_tracks
            WHERE COALESCE(play_count, 0) > 0
               OR COALESCE(is_favorite, 0) = 1
               OR (last_played_at IS NOT NULL AND last_played_at != '')
        ");
        $tracks = $pullStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $pullStmt = $pdo->prepare("
            SELECT filepath, play_count, last_played_at, is_favorite, updated_at
            FROM music_tracks
            WHERE updated_at >= ? OR (last_played_at IS NOT NULL AND last_played_at >= ?)
        ");
        $pullStmt->execute([$since, $since]);
        $tracks = $pullStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    foreach ($tracks as &$t) {
        $t['play_count']  = (int)$t['play_count'];
        $t['is_favorite'] = (int)$t['is_favorite'];
    }
    unset($t);

    echo json_encode([
        'ok'                 => true,
        'acked_event_ids'    => $ackedIds,
        'events_inserted'    => $insertedCnt,
        'plays_incremented'  => $incCnt,
        'events_duplicate'   => $dupCnt,
        'full_pull'          => $fullPull,
        'tracks'             => $tracks,
        'server_time'        => gmdate('Y-m-d\TH:i:s+00:00'),
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action']);

