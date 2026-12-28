<?php
require_once('/var/www/html/ci_guard.php');
require_once __DIR__ . '/db.php';

header('Content-Type: application/json');
$pdo    = getMSpotDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query("SELECT id, play_count FROM music_tracks WHERE play_count > 0 ORDER BY play_count DESC");
    $map = [];
    while ($row = $stmt->fetch()) {
        $url = 'stream.php?id=' . rawurlencode($row['id']);
        $map[$url] = (int)$row['play_count'];
        $map[$row['id']] = (int)$row['play_count'];
    }
    echo json_encode(['counts' => $map]);
    exit;
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id   = trim((string)($body['id'] ?? ''));
    $url  = trim((string)($body['url'] ?? ''));

    if ($id === '' && $url !== '') {
        if (preg_match('/[?&]id=([^&]+)/', $url, $m)) {
            $id = rawurldecode($m[1]);
        }
    }

    if ($id === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Missing track id or url']);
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

    $stmt = $pdo->prepare("SELECT id, filepath, title, artist, duration, play_count FROM music_tracks WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $newCount = $row ? (int)$row['play_count'] : 0;
    if (is_array($row)) {
        recordPlayEvent($pdo, $row, 'web', 'mspot_web', 'MSpot Web', $now);
    }

    echo json_encode(['id' => $id, 'url' => $url ?: ('stream.php?id=' . $id), 'count' => $newCount]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
