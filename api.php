<?php
require_once('/var/www/html/ci_guard.php');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/qlinker_db.php';

header('Content-Type: application/json');

$pdo    = getMSpotDB();
$action = $_GET['action'] ?? $_POST['action'] ?? 'library';

function buildTrackFilterSql(string $query, string $filter, array &$params): string {
    $where = [];
    $q = trim($query);
    if ($q !== '') {
        $where[] = "(title LIKE :q OR artist LIKE :q OR filename LIKE :q OR album LIKE :q OR category LIKE :q)";
        $params[':q'] = '%' . $q . '%';
    }

    if (strpos($filter, 'cat:') === 0) {
        $catVal = strtolower(trim(substr($filter, 4)));
        if ($catVal !== '') {
            $where[] = "LOWER(COALESCE(NULLIF(category, ''), 'other')) = :cat";
            $params[':cat'] = $catVal;
        }
    } else {
        switch ($filter) {
            case 'favorites':
                $where[] = "is_favorite = 1";
                break;
            case 'most_played':
                $where[] = "play_count > 0";
                break;
            case 'recent':
                $where[] = "last_played_at IS NOT NULL AND last_played_at != ''";
                break;
            case 'ssd':
                $where[] = "source = 'ssd'";
                break;
            case 'ets2':
                $where[] = "source = 'ets2'";
                break;
            case 'downloads':
                $where[] = "source = 'downloads'";
                break;
            case 'music':
                $where[] = "source = 'music'";
                break;
        }
    }

    return empty($where) ? '' : (' WHERE ' . implode(' AND ', $where));
}

function buildTrackOrderBySql(string $filter): string {
    if ($filter === 'recent') {
        return " ORDER BY COALESCE(last_played_at, updated_at) DESC, play_count DESC, title COLLATE NOCASE ASC";
    }
    if ($filter === 'most_played') {
        return " ORDER BY play_count DESC, COALESCE(last_played_at, updated_at) DESC, title COLLATE NOCASE ASC";
    }
    return " ORDER BY play_count DESC, COALESCE(last_played_at, '') DESC, updated_at DESC, title COLLATE NOCASE ASC";
}

function getFilterCounts(PDO $pdo): array {
    $row = $pdo->query("
        SELECT
            COUNT(*) AS total_all,
            SUM(CASE WHEN is_favorite = 1 THEN 1 ELSE 0 END) AS total_favorites,
            SUM(CASE WHEN play_count > 0 THEN 1 ELSE 0 END) AS total_most_played,
            SUM(CASE WHEN last_played_at IS NOT NULL AND last_played_at != '' THEN 1 ELSE 0 END) AS total_recent,
            SUM(CASE WHEN source = 'ssd' THEN 1 ELSE 0 END) AS total_ssd,
            SUM(CASE WHEN source = 'ets2' THEN 1 ELSE 0 END) AS total_ets2,
            SUM(CASE WHEN source = 'downloads' THEN 1 ELSE 0 END) AS total_downloads,
            SUM(CASE WHEN source = 'music' THEN 1 ELSE 0 END) AS total_music
        FROM music_tracks
    ")->fetch();

    $catCounts = [];
    foreach (MSPOT_CATEGORIES as $c) {
        $catCounts[$c] = 0;
    }
    try {
        foreach ($pdo->query("SELECT LOWER(COALESCE(NULLIF(category, ''), 'other')) AS c, COUNT(*) AS n FROM music_tracks GROUP BY c") as $cr) {
            $catCounts[$cr['c']] = (int)$cr['n'];
        }
    } catch (Throwable $e) {
    }

    return [
        'all'         => (int)($row['total_all'] ?? 0),
        'favorites'   => (int)($row['total_favorites'] ?? 0),
        'most_played' => (int)($row['total_most_played'] ?? 0),
        'recent'      => (int)($row['total_recent'] ?? 0),
        'ssd'         => (int)($row['total_ssd'] ?? 0),
        'ets2'        => (int)($row['total_ets2'] ?? 0),
        'downloads'   => (int)($row['total_downloads'] ?? 0),
        'music'       => (int)($row['total_music'] ?? 0),
        'categories'  => $catCounts,
    ];
}

if ($action === 'library') {
    // Auto-detect brand-new songs dropped in ~/Downloads/Kiri/Music, ~/Downloads, ~/Music, or /mnt/ssd_e/mspot
    // via cheap stat() check so MSpot Player always picks up new Kiri downloads ASAP!
    $lastSync = (int)getMSpotMeta($pdo, 'last_sync_at', '0');
    if ((time() - $lastSync) >= 3) {
        $watchDirs = [
            '/home/mphatic/Downloads/Kiri/Music',
            '/home/mphatic/Downloads',
            '/home/mphatic/Music',
            '/mnt/ssd_e/mspot',
        ];
        $newestMtime = 0;
        foreach ($watchDirs as $wd) {
            if (is_dir($wd)) {
                $mt = (int)@filemtime($wd);
                if ($mt > $newestMtime) {
                    $newestMtime = $mt;
                }
            }
        }
        if ($newestMtime > $lastSync) {
            syncMusicLibrary($pdo, false, false);
        }
    }

    $query  = (string)($_GET['q'] ?? '');
    $filter = (string)($_GET['filter'] ?? 'all');
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = (int)($_GET['limit'] ?? 50);
    if ($limit <= 0 || $limit > 5000) {
        $limit = 50;
    }

    $params   = [];
    $whereSql = buildTrackFilterSql($query, $filter, $params);
    $orderSql = buildTrackOrderBySql($filter);

    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM music_tracks" . $whereSql);
    $cntStmt->execute($params);
    $total = (int)$cntStmt->fetchColumn();

    $pages = max(1, (int)ceil($total / $limit));
    if ($page > $pages) {
        $page = $pages;
    }
    $offset = ($page - 1) * $limit;

    $sql = "SELECT * FROM music_tracks" . $whereSql . $orderSql . " LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $tracks = [];
    while ($r = $stmt->fetch()) {
        $tracks[] = formatTrackForApi($r);
    }

    // Recent tracks for the side panel
    $recStmt = $pdo->query("
        SELECT * FROM music_tracks
        WHERE last_played_at IS NOT NULL AND last_played_at != ''
        ORDER BY last_played_at DESC
        LIMIT 25
    ");
    $recentTracks = [];
    while ($rr = $recStmt->fetch()) {
        $recentTracks[] = formatTrackForApi($rr);
    }

    echo json_encode([
        'ok'     => true,
        'tracks' => $tracks,
        'recent' => $recentTracks,
        'total'  => $total,
        'page'   => $page,
        'pages'  => $pages,
        'limit'  => $limit,
        'counts' => getFilterCounts($pdo),
    ]);
    exit;
}

if ($action === 'pool') {
    $query  = (string)($_GET['q'] ?? '');
    $filter = (string)($_GET['filter'] ?? 'all');

    $params   = [];
    $whereSql = buildTrackFilterSql($query, $filter, $params);
    $orderSql = buildTrackOrderBySql($filter);

    $stmt = $pdo->prepare("SELECT * FROM music_tracks" . $whereSql . $orderSql);
    $stmt->execute($params);

    $pool = [];
    while ($r = $stmt->fetch()) {
        $pool[] = formatTrackForApi($r);
    }

    echo json_encode([
        'ok'     => true,
        'tracks' => $pool,
        'total'  => count($pool),
    ]);
    exit;
}

if ($action === 'play') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id   = trim((string)($body['id'] ?? ''));

    if ($id === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Missing track id']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM music_tracks WHERE id = ?");
    $stmt->execute([$id]);
    $track = $stmt->fetch();

    if (!$track) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'missing' => true, 'error' => 'Track not found in library']);
        exit;
    }

    // Safety Check (Okum parity + playable audio integrity): Verify playable file on disk; prune if deleted or corrupt
    if (!isPlayableAudioFile($track['filepath'])) {
        pruneTrackById($pdo, $id);
        echo json_encode([
            'ok'      => false,
            'missing' => true,
            'error'   => "Unavailable or corrupted audio: '{$track['title']}' (removed from library)."
        ]);
        exit;
    }

    $now = date('c');
    $pdo->prepare("
        UPDATE music_tracks
        SET play_count = COALESCE(play_count, 0) + 1,
            last_played_at = ?,
            updated_at = ?
        WHERE id = ?
    ")->execute([$now, $now, $id]);

    $stmt->execute([$id]);
    $updated = $stmt->fetch();
    if (is_array($updated)) {
        recordPlayEvent($pdo, $updated, 'web', 'mspot_web', 'MSpot Web', $now);
    }

    echo json_encode([
        'ok'         => true,
        'track'      => formatTrackForApi($updated),
        'play_count' => (int)$updated['play_count'],
        'counts'     => getFilterCounts($pdo),
    ]);
    exit;
}

if ($action === 'favorite') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id   = trim((string)($body['id'] ?? ''));

    if ($id === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Missing track id']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT is_favorite FROM music_tracks WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Track not found']);
        exit;
    }

    $newVal = ((int)$row['is_favorite'] === 1) ? 0 : 1;
    $pdo->prepare("UPDATE music_tracks SET is_favorite = ?, updated_at = ? WHERE id = ?")
        ->execute([$newVal, date('c'), $id]);

    echo json_encode([
        'ok'          => true,
        'id'          => $id,
        'is_favorite' => $newVal,
        'counts'      => getFilterCounts($pdo),
    ]);
    exit;
}

if ($action === 'duration') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id   = trim((string)($body['id'] ?? ''));
    $dur  = (int)($body['duration'] ?? 0);

    if ($id !== '' && $dur > 0) {
        $pdo->prepare("UPDATE music_tracks SET duration = ? WHERE id = ? AND (duration IS NULL OR duration = 0)")
            ->execute([$dur, $id]);
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'top10') {
    $fetchList = function (string $sql, array $params = []) use ($pdo): array {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $out = [];
        while ($r = $st->fetch()) {
            $out[] = formatTrackForApi($r);
        }
        return $out;
    };

    // Dynamic weighted picks for genre shelves (top plays mixed with fresh rotation so never static)
    $shelfCap = max(10, min(100, (int)($_GET['limit'] ?? 60)));
    $genreTop = function (string $cat) use ($fetchList, $shelfCap): array {
        $anchorCount = max(6, (int)round($shelfCap * 0.35));
        $top = $fetchList("SELECT * FROM music_tracks WHERE LOWER(category) = ? ORDER BY play_count DESC, is_favorite DESC, RANDOM() LIMIT {$anchorCount}", [$cat]);
        $ids = array_column($top, 'id');
        $fresh = $fetchList("SELECT * FROM music_tracks WHERE LOWER(category) = ? ORDER BY RANDOM() LIMIT " . ($shelfCap + 15), [$cat]);
        foreach ($fresh as $f) {
            if (count($top) >= $shelfCap) break;
            if (!in_array($f['id'], $ids, true)) {
                $top[] = $f;
                $ids[] = $f['id'];
            }
        }
        return array_slice($top, 0, $shelfCap);
    };

    // Top Category: balanced flagship picks cycling across all 8 baseline categories up to $shelfCap (60)
    $topCategory = [];
    $seenCatIds = [];
    $catsShuffled = MSPOT_CATEGORIES;
    shuffle($catsShuffled);
    $catPools = [];
    $perCatSlice = max(10, (int)ceil($shelfCap / max(1, count($catsShuffled))) + 4);
    foreach ($catsShuffled as $c) {
        $catPools[$c] = $fetchList("SELECT * FROM music_tracks WHERE LOWER(category) = ? ORDER BY play_count DESC, is_favorite DESC, RANDOM() LIMIT {$perCatSlice}", [$c]);
    }
    $round = 0;
    while (count($topCategory) < $shelfCap) {
        $addedInRound = false;
        foreach ($catsShuffled as $c) {
            if (count($topCategory) >= $shelfCap) break;
            if (isset($catPools[$c][$round])) {
                $p = $catPools[$c][$round];
                if (!in_array($p['id'], $seenCatIds, true)) {
                    $topCategory[] = $p;
                    $seenCatIds[] = $p['id'];
                    $addedInRound = true;
                }
            }
        }
        if (!$addedInRound) break;
        $round++;
    }

    $shelves = [
        ['id' => 'top_played',   'title' => 'Top Played',   'subtitle' => 'Your most played anthems', 'tracks' => $fetchList("SELECT * FROM music_tracks ORDER BY play_count DESC, COALESCE(last_played_at,'') DESC, RANDOM() LIMIT {$shelfCap}")],
        ['id' => 'least_played', 'title' => 'Least Played', 'subtitle' => 'Buried gems waiting to be heard', 'tracks' => $fetchList("SELECT * FROM music_tracks ORDER BY play_count ASC, RANDOM() LIMIT {$shelfCap}")],
        ['id' => 'top_category', 'title' => 'Top Category', 'subtitle' => 'Best picks across all 8 genres', 'tracks' => array_slice($topCategory, 0, $shelfCap)],
        ['id' => 'top_pop',      'title' => 'Top Pop',      'subtitle' => 'Pop favorites & fresh picks', 'tracks' => $genreTop('pop')],
        ['id' => 'top_hiphop',   'title' => 'Top Hip-Hop',  'subtitle' => 'Bars, classics & rotation', 'tracks' => $genreTop('hiphop')],
        ['id' => 'top_gospel',   'title' => 'Top Gospel',   'subtitle' => 'Praise, worship & inspiration', 'tracks' => $genreTop('gospel')],
        ['id' => 'top_amapiano', 'title' => 'Top Amapiano', 'subtitle' => 'Log drums & South African grooves', 'tracks' => $genreTop('amapiano')],
        ['id' => 'top_random',   'title' => 'Top Random',   'subtitle' => 'Unpredictable discovery mix', 'tracks' => $fetchList("SELECT * FROM music_tracks ORDER BY RANDOM() LIMIT {$shelfCap}")],
    ];
    shuffle($shelves);

    echo json_encode([
        'ok'      => true,
        'limit'   => $shelfCap,
        'shelves' => $shelves,
        'counts'  => getFilterCounts($pdo),
    ]);
    exit;
}

if ($action === 'wishlist') {
    $qdb = getQLinkerDB();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        if (!is_array($body)) $body = [];
        if (empty($body['source_device'])) {
            $body['source_device'] = 'MSpot Web';
        }
        $res = qlinkerUpsertWishlistItem($qdb, $body);
        echo json_encode(array_merge($res, [
            'items' => qlinkerListWishlist($qdb, 'all'),
        ]), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        exit;
    }
    $status = (string)($_GET['status'] ?? 'all');
    echo json_encode([
        'ok'    => true,
        'items' => qlinkerListWishlist($qdb, $status),
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'qlinker_stats') {
    $qdb = getQLinkerDB();
    echo json_encode([
        'ok'    => true,
        'stats' => qlinkerGetAnalyticsStats($qdb),
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'reviews') {
    $qdb = getQLinkerDB();
    $limit = (int)($_GET['limit'] ?? 150);
    echo json_encode(
        array_merge(['ok' => true], qlinkerListAppReviews($qdb, $limit)),
        JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE
    );
    exit;
}

if (in_array($action, ['qlinker_query', 'qlinker_event', 'qlinker_history'], true)) {
    require_once __DIR__ . '/qlinker_api_handler.php';
    handleQLinkerPcAction($pdo, $action);
}

if ($action === 'rescan') {
    $total = syncMusicLibrary($pdo, true);
    echo json_encode([
        'ok'     => true,
        'total'  => $total,
        'counts' => getFilterCounts($pdo),
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action']);
