<?php
/**
 * qlinker_db.php — Shared SQLite storage for MSpot QLinker Bot:
 *   1. Music Wishlist (manual capture from offline/online QLinker -> viewable in Mphathisias Agents)
 *   2. QLinker Chat Sessions & Full Message Archive
 *   3. Structured QLinker Telemetry (random song play probability, recommendation hit rate,
 *      hourly/weekday access patterns, offline usage ratio, search conversion)
 *
 * Uses classic DELETE journal mode + 0666 permissions so both Apache (www-data) and
 * Mphathisias Agents OS (mphatic, port 9292) can safely read & write without WAL lock conflicts.
 */

if (!defined('MSPOT_QLINKER_DB_PATH')) {
    define('MSPOT_QLINKER_DB_PATH', '/var/www/html/mspot/data/mspot_qlinker.db');
}

function getQLinkerDB(): PDO {
    static $qdb = null;
    if ($qdb instanceof PDO) {
        return $qdb;
    }

    $dir = dirname(MSPOT_QLINKER_DB_PATH);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    $isNew = !file_exists(MSPOT_QLINKER_DB_PATH);
    $qdb = new PDO('sqlite:' . MSPOT_QLINKER_DB_PATH);
    $qdb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $qdb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $qdb->exec('PRAGMA busy_timeout = 10000');
    $qdb->exec('PRAGMA journal_mode = DELETE');
    $qdb->exec('PRAGMA synchronous = NORMAL');

    $qdb->exec("
        CREATE TABLE IF NOT EXISTS music_wishlist (
            id TEXT PRIMARY KEY,
            query_text TEXT NOT NULL,
            normalized_query TEXT NOT NULL,
            artist_hint TEXT DEFAULT '',
            title_hint TEXT DEFAULT '',
            notes TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'pending',
            source_device TEXT DEFAULT 'MSpot Mobile',
            requested_count INTEGER DEFAULT 1,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_wishlist_status_updated
            ON music_wishlist(status, updated_at DESC);
        CREATE INDEX IF NOT EXISTS idx_wishlist_norm
            ON music_wishlist(normalized_query);

        CREATE TABLE IF NOT EXISTS qlinker_sessions (
            id TEXT PRIMARY KEY,
            device_id TEXT DEFAULT '',
            device_name TEXT DEFAULT '',
            title TEXT NOT NULL,
            message_count INTEGER DEFAULT 0,
            last_snippet TEXT DEFAULT '',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_ql_sessions_updated
            ON qlinker_sessions(updated_at DESC);

        CREATE TABLE IF NOT EXISTS qlinker_messages (
            id TEXT PRIMARY KEY,
            session_id TEXT NOT NULL,
            device_id TEXT DEFAULT '',
            role TEXT NOT NULL,
            text TEXT NOT NULL,
            intent TEXT DEFAULT '',
            cards_json TEXT DEFAULT '[]',
            chips_json TEXT DEFAULT '[]',
            is_offline INTEGER DEFAULT 0,
            created_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_ql_messages_session_time
            ON qlinker_messages(session_id, created_at ASC);

        CREATE TABLE IF NOT EXISTS qlinker_telemetry (
            id TEXT PRIMARY KEY,
            session_id TEXT DEFAULT '',
            device_id TEXT DEFAULT '',
            device_name TEXT DEFAULT '',
            event_type TEXT NOT NULL,
            intent TEXT DEFAULT '',
            query_text TEXT DEFAULT '',
            category TEXT DEFAULT '',
            track_id TEXT DEFAULT '',
            track_title TEXT DEFAULT '',
            track_artist TEXT DEFAULT '',
            result_count INTEGER DEFAULT 0,
            played INTEGER DEFAULT 0,
            play_latency_ms INTEGER DEFAULT 0,
            is_offline INTEGER DEFAULT 0,
            hour_of_day INTEGER DEFAULT 0,
            weekday INTEGER DEFAULT 0,
            created_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_ql_tel_event_intent
            ON qlinker_telemetry(event_type, intent, created_at DESC);
        CREATE INDEX IF NOT EXISTS idx_ql_tel_created
            ON qlinker_telemetry(created_at DESC);

        CREATE TABLE IF NOT EXISTS app_reviews (
            id TEXT PRIMARY KEY,
            device_id TEXT DEFAULT '',
            device_name TEXT DEFAULT 'MSpot Mobile',
            rating INTEGER NOT NULL,
            topic TEXT DEFAULT 'General',
            message TEXT NOT NULL,
            app_version TEXT DEFAULT '',
            created_at TEXT NOT NULL,
            synced_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_app_reviews_created
            ON app_reviews(created_at DESC);
        CREATE INDEX IF NOT EXISTS idx_app_reviews_device
            ON app_reviews(device_id, created_at DESC);
    ");

    if ($isNew || (fileperms(MSPOT_QLINKER_DB_PATH) & 0666) !== 0666) {
        @chmod(MSPOT_QLINKER_DB_PATH, 0666);
    }

    return $qdb;
}

function qlinkerNormalizeQuery(string $text): string {
    $s = strtolower(trim($text));
    $s = preg_replace('/\s+/', ' ', $s);
    return trim((string)$s);
}

function qlinkerUpsertWishlistItem(PDO $qdb, array $item): array {
    $queryText = trim((string)($item['query_text'] ?? $item['query'] ?? ''));
    if ($queryText === '') {
        return ['ok' => false, 'error' => 'Query text is required.'];
    }
    $norm = qlinkerNormalizeQuery($queryText);
    $id = trim((string)($item['id'] ?? ''));
    if ($id === '') {
        $id = 'wl_' . substr(hash('sha256', $norm . '|' . microtime(true) . '|' . mt_rand()), 0, 16);
    }

    $artistHint = trim((string)($item['artist_hint'] ?? ''));
    $titleHint = trim((string)($item['title_hint'] ?? ''));
    if ($artistHint === '' && $titleHint === '' && strpos($queryText, ' - ') !== false) {
        [$a, $t] = explode(' - ', $queryText, 2);
        $artistHint = trim($a);
        $titleHint = trim($t);
    }
    $notes = trim((string)($item['notes'] ?? ''));
    $status = strtolower(trim((string)($item['status'] ?? 'pending')));
    if (!in_array($status, ['pending', 'fetched', 'dismissed'], true)) {
        $status = 'pending';
    }
    $sourceDevice = trim((string)($item['source_device'] ?? 'MSpot Mobile')) ?: 'MSpot Mobile';
    $createdAt = trim((string)($item['created_at'] ?? '')) ?: date('c');
    $updatedAt = trim((string)($item['updated_at'] ?? '')) ?: date('c');
    $deleted = !empty($item['deleted']);

    if ($deleted) {
        $del = $qdb->prepare("DELETE FROM music_wishlist WHERE id = ? OR normalized_query = ?");
        $del->execute([$id, $norm]);
        return ['ok' => true, 'deleted' => true, 'id' => $id];
    }

    // Check existing by exact ID or normalized query so duplicates merge cleanly
    $check = $qdb->prepare("SELECT * FROM music_wishlist WHERE id = ? OR normalized_query = ? LIMIT 1");
    $check->execute([$id, $norm]);
    $existing = $check->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $newStatus = $existing['status'];
        // Re-open dismissed items if explicitly re-requested, or honor explicit status updates from Agents UI
        if (!empty($item['explicit_status'])) {
            $newStatus = $status;
        } elseif ($existing['status'] === 'dismissed' && $status === 'pending') {
            $newStatus = 'pending';
        }
        $reqCount = (int)$existing['requested_count'];
        if ($existing['id'] !== $id) {
            $reqCount++;
        }
        $upd = $qdb->prepare("
            UPDATE music_wishlist
            SET query_text = ?,
                artist_hint = CASE WHEN ? != '' THEN ? ELSE artist_hint END,
                title_hint = CASE WHEN ? != '' THEN ? ELSE title_hint END,
                notes = CASE WHEN ? != '' THEN ? ELSE notes END,
                status = ?,
                requested_count = ?,
                updated_at = ?
            WHERE id = ?
        ");
        $upd->execute([
            $queryText,
            $artistHint, $artistHint,
            $titleHint, $titleHint,
            $notes, $notes,
            $newStatus,
            $reqCount,
            $updatedAt,
            $existing['id']
        ]);
        $row = $qdb->prepare("SELECT * FROM music_wishlist WHERE id = ?");
        $row->execute([$existing['id']]);
        return ['ok' => true, 'merged' => true, 'item' => $row->fetch(PDO::FETCH_ASSOC)];
    }

    $ins = $qdb->prepare("
        INSERT INTO music_wishlist (
            id, query_text, normalized_query, artist_hint, title_hint,
            notes, status, source_device, requested_count, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
    ");
    $ins->execute([
        $id, $queryText, $norm, $artistHint, $titleHint,
        $notes, $status, $sourceDevice, $createdAt, $updatedAt
    ]);

    $row = $qdb->prepare("SELECT * FROM music_wishlist WHERE id = ?");
    $row->execute([$id]);
    return ['ok' => true, 'created' => true, 'item' => $row->fetch(PDO::FETCH_ASSOC)];
}

function qlinkerListWishlist(PDO $qdb, string $statusFilter = 'all'): array {
    if (in_array($statusFilter, ['pending', 'fetched', 'dismissed'], true)) {
        $stmt = $qdb->prepare("
            SELECT * FROM music_wishlist
            WHERE status = ?
            ORDER BY CASE status WHEN 'pending' THEN 0 WHEN 'fetched' THEN 1 ELSE 2 END, updated_at DESC
        ");
        $stmt->execute([$statusFilter]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    return $qdb->query("
        SELECT * FROM music_wishlist
        ORDER BY CASE status WHEN 'pending' THEN 0 WHEN 'fetched' THEN 1 ELSE 2 END, updated_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

function qlinkerGetAnalyticsStats(PDO $qdb): array {
    $totalOpens = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'open'")->fetchColumn();
    $totalQueries = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'query'")->fetchColumn();
    $totalMessages = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_messages")->fetchColumn();
    $totalSessions = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_sessions")->fetchColumn();
    $totalEvents = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry")->fetchColumn();
    $offlineEvents = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE is_offline = 1")->fetchColumn();

    $randomShown = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_shown' AND intent = 'random'")->fetchColumn();
    $randomPlayed = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_shown' AND intent = 'random' AND played = 1")->fetchColumn();
    $randomDirectPlays = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_played' AND intent = 'random'")->fetchColumn();
    $effectiveRandomPlayed = max($randomPlayed, min($randomShown, $randomDirectPlays));

    $recShown = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_shown' AND intent = 'recommend'")->fetchColumn();
    $recPlayed = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_shown' AND intent = 'recommend' AND played = 1")->fetchColumn();
    $recDirectPlays = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_played' AND intent = 'recommend'")->fetchColumn();
    $effectiveRecPlayed = max($recPlayed, min($recShown, $recDirectPlays));

    $searchShown = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'query' AND intent = 'search'")->fetchColumn();
    $searchPlayed = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_played' AND intent = 'search'")->fetchColumn();

    $catPlayed = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_played' AND intent = 'category'")->fetchColumn();
    $totalInstaPlays = (int)$qdb->query("SELECT COUNT(*) FROM qlinker_telemetry WHERE event_type = 'card_played'")->fetchColumn();
    $avgLatency = (int)round((float)$qdb->query("SELECT COALESCE(AVG(play_latency_ms), 0) FROM qlinker_telemetry WHERE event_type = 'card_played' AND play_latency_ms > 0")->fetchColumn());

    $wlPending = (int)$qdb->query("SELECT COUNT(*) FROM music_wishlist WHERE status = 'pending'")->fetchColumn();
    $wlFetched = (int)$qdb->query("SELECT COUNT(*) FROM music_wishlist WHERE status = 'fetched'")->fetchColumn();
    $wlTotal = (int)$qdb->query("SELECT COUNT(*) FROM music_wishlist")->fetchColumn();

    // Hourly access distribution (0..23)
    $hourly = array_fill(0, 24, 0);
    $hRows = $qdb->query("
        SELECT hour_of_day, COUNT(*) AS cnt
        FROM qlinker_telemetry
        WHERE event_type IN ('open', 'query')
        GROUP BY hour_of_day
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($hRows as $r) {
        $h = (int)$r['hour_of_day'];
        if ($h >= 0 && $h < 24) {
            $hourly[$h] = (int)$r['cnt'];
        }
    }

    // Weekday access distribution (1=Mon..7=Sun)
    $weekdayMap = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $weekdays = [];
    foreach ($weekdayMap as $num => $label) {
        $weekdays[$label] = 0;
    }
    $wRows = $qdb->query("
        SELECT weekday, COUNT(*) AS cnt
        FROM qlinker_telemetry
        WHERE event_type IN ('open', 'query')
        GROUP BY weekday
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($wRows as $r) {
        $w = (int)$r['weekday'];
        if (isset($weekdayMap[$w])) {
            $weekdays[$weekdayMap[$w]] = (int)$r['cnt'];
        }
    }

    // Top categories requested via QLinker
    $catRows = $qdb->query("
        SELECT LOWER(category) AS category, COUNT(*) AS cnt
        FROM qlinker_telemetry
        WHERE category != ''
        GROUP BY LOWER(category)
        ORDER BY cnt DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Top missed queries (result_count = 0)
    $missedRows = $qdb->query("
        SELECT query_text, COUNT(*) AS cnt, MAX(created_at) AS last_at
        FROM qlinker_telemetry
        WHERE event_type = 'query' AND intent = 'search' AND result_count = 0 AND query_text != ''
        GROUP BY LOWER(query_text)
        ORDER BY cnt DESC, last_at DESC
        LIMIT 12
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Recent chat turns
    $recentChats = $qdb->query("
        SELECT id, session_id, role, text, intent, is_offline, created_at
        FROM qlinker_messages
        ORDER BY created_at DESC
        LIMIT 25
    ")->fetchAll(PDO::FETCH_ASSOC);

    return [
        'db_file' => MSPOT_QLINKER_DB_PATH,
        'totals' => [
            'opens' => $totalOpens,
            'queries' => $totalQueries,
            'sessions' => $totalSessions,
            'messages' => $totalMessages,
            'instaplays' => $totalInstaPlays,
            'offline_pct' => $totalEvents > 0 ? round(($offlineEvents / $totalEvents) * 100, 1) : 0,
            'avg_play_latency_ms' => $avgLatency,
        ],
        'conversion' => [
            'random_shown' => $randomShown,
            'random_played' => $effectiveRandomPlayed,
            'random_play_rate_pct' => $randomShown > 0 ? round(($effectiveRandomPlayed / $randomShown) * 100, 1) : 0,
            'recommend_shown' => $recShown,
            'recommend_played' => $effectiveRecPlayed,
            'recommend_play_rate_pct' => $recShown > 0 ? round(($effectiveRecPlayed / $recShown) * 100, 1) : 0,
            'search_queries' => $searchShown,
            'search_played' => $searchPlayed,
            'category_played' => $catPlayed,
        ],
        'wishlist' => [
            'pending' => $wlPending,
            'fetched' => $wlFetched,
            'total' => $wlTotal,
        ],
        'hourly_access' => $hourly,
        'weekday_access' => $weekdays,
        'top_categories' => $catRows,
        'top_missed_queries' => $missedRows,
        'recent_chats' => $recentChats,
    ];
}

/**
 * Saves an app review from MSpot Mobile with a single clean server-side cooldown
 * (120s between brand-new reviews per device) and idempotent UUID deduplication
 * so offline sync retries never trigger false cooldown blocks.
 */
function qlinkerSaveAppReview(
    PDO $qdb,
    array $item,
    string $deviceId = '',
    string $deviceName = 'MSpot Mobile',
    int $cooldownSeconds = 120
): array {
    $id = trim((string)($item['id'] ?? ''));
    $rating = (int)($item['rating'] ?? 0);
    $topic = trim((string)($item['topic'] ?? 'General')) ?: 'General';
    $message = trim((string)($item['message'] ?? ''));
    $appVersion = trim((string)($item['app_version'] ?? ''));
    $createdAt = trim((string)($item['created_at'] ?? '')) ?: date('c');
    $srcDevice = trim((string)($item['device_name'] ?? '')) ?: $deviceName;

    if ($rating < 1 || $rating > 5) {
        return ['ok' => false, 'code' => 'invalid_rating', 'error' => 'Rating must be between 1 and 5 stars.'];
    }
    if ($message === '') {
        return ['ok' => false, 'code' => 'empty_message', 'error' => 'Feedback message cannot be empty.'];
    }
    if (strlen($message) > 1200) {
        $message = substr($message, 0, 1200);
    }
    if ($id === '') {
        $id = 'rev_' . substr(hash('sha256', $deviceId . '|' . $createdAt . '|' . $message . '|' . mt_rand()), 0, 16);
    }

    // Idempotent check: if this exact review UUID already synced, treat as already accepted
    $existsStmt = $qdb->prepare("SELECT id FROM app_reviews WHERE id = ? LIMIT 1");
    $existsStmt->execute([$id]);
    if ($existsStmt->fetchColumn()) {
        return ['ok' => true, 'id' => $id, 'duplicate_id' => true];
    }

    // Single Cooldown check: compare created_at of incoming review against the device's previous review
    if ($cooldownSeconds > 0 && $deviceId !== '') {
        $prevStmt = $qdb->prepare("
            SELECT created_at FROM app_reviews
            WHERE device_id = ?
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $prevStmt->execute([$deviceId]);
        $prevCreated = $prevStmt->fetchColumn();
        if ($prevCreated) {
            $prevTs = strtotime((string)$prevCreated);
            $newTs = strtotime($createdAt) ?: time();
            if ($prevTs && abs($newTs - $prevTs) < $cooldownSeconds) {
                $wait = $cooldownSeconds - abs($newTs - $prevTs);
                return [
                    'ok' => false,
                    'code' => 'cooldown',
                    'retry_after_seconds' => max(1, (int)$wait),
                    'error' => 'Cooldown active — please wait before submitting another review.',
                ];
            }
        }
    }

    $ins = $qdb->prepare("
        INSERT INTO app_reviews (id, device_id, device_name, rating, topic, message, app_version, created_at, synced_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $ins->execute([
        $id,
        $deviceId,
        $srcDevice,
        $rating,
        $topic,
        $message,
        $appVersion,
        $createdAt,
        date('c'),
    ]);

    return ['ok' => true, 'id' => $id, 'created' => true];
}

function qlinkerListAppReviews(PDO $qdb, int $limit = 100): array {
    $lim = max(1, min(300, $limit));
    $stmt = $qdb->prepare("
        SELECT id, device_id, device_name, rating, topic, message, app_version, created_at, synced_at
        FROM app_reviews
        ORDER BY created_at DESC
        LIMIT ?
    ");
    $stmt->bindValue(1, $lim, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $summaryRow = $qdb->query("
        SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating
        FROM app_reviews
    ")->fetch(PDO::FETCH_ASSOC);

    $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    foreach ($qdb->query("SELECT rating, COUNT(*) AS cnt FROM app_reviews GROUP BY rating") as $dr) {
        $star = (int)$dr['rating'];
        if (isset($dist[$star])) {
            $dist[$star] = (int)$dr['cnt'];
        }
    }

    return [
        'total' => (int)($summaryRow['total'] ?? 0),
        'avg_rating' => round((float)($summaryRow['avg_rating'] ?? 0), 2),
        'distribution' => $dist,
        'reviews' => $rows,
    ];
}

