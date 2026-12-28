<?php
require_once('/var/www/html/ci_guard.php');
require_once __DIR__ . '/db.php';

/**
 * stream.php - Streams requested music track by ID (or relative path) across all
 * discovered music directories (~/Music, ~/Downloads, ETS2) with HTTP Range support.
 */

$realPath = false;
$requestedId = !empty($_GET['id']) ? trim((string)$_GET['id']) : '';

if ($requestedId !== '') {
    $pdo = getMSpotDB();
    $stmt = $pdo->prepare("SELECT filepath FROM music_tracks WHERE id = ?");
    $stmt->execute([$requestedId]);
    $fp = $stmt->fetchColumn();
    if ($fp && is_file($fp)) {
        $realPath = realpath($fp) ?: $fp;
    }
} elseif (!empty($_GET['file'])) {
    $requested = ltrim(rawurldecode((string)$_GET['file']), '/\\');
    if (strpos($requested, '..') === false) {
        foreach (getMusicDirs() as $dir) {
            $candidate = realpath($dir . '/' . $requested);
            if ($candidate && strpos($candidate, $dir) === 0 && is_file($candidate)) {
                $realPath = $candidate;
                break;
            }
        }
    }
}

$audioInfo = $realPath ? inspectPlayableAudioFile($realPath, true) : null;
if (!$realPath || $audioInfo === null) {
    if ($requestedId !== '' && isset($pdo)) {
        pruneTrackById($pdo, $requestedId);
    }
    http_response_code(404);
    echo 'Audio file unavailable';
    exit;
}

$mime = $audioInfo['fmt']['mime'];
$fileSize = $audioInfo['size'];

header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');

if (isset($_SERVER['HTTP_RANGE'])) {
    $rangeHeader = $_SERVER['HTTP_RANGE'];
    list(, $range) = explode('=', $rangeHeader, 2);
    if (strpos($range, ',') !== false) {
        $range = explode(',', $range, 2)[0];
    }
    list($startStr, $endStr) = explode('-', $range, 2);
    $start = ($startStr === '') ? 0 : intval($startStr);
    $end   = ($endStr === '') ? ($fileSize - 1) : min($fileSize - 1, intval($endStr));

    if ($start > $end || $start >= $fileSize) {
        header('HTTP/1.1 416 Requested Range Not Satisfiable');
        header("Content-Range: bytes */$fileSize");
        exit;
    }

    $length = $end - $start + 1;
    header('HTTP/1.1 206 Partial Content');
    header("Content-Range: bytes $start-$end/$fileSize");
    header('Content-Length: ' . $length);

    $fh = fopen($realPath, 'rb');
    fseek($fh, $start);
    $chunkSize = 16384;
    $remaining = $length;
    while ($remaining > 0 && !feof($fh)) {
        if (connection_aborted()) break;
        $toRead = min($chunkSize, $remaining);
        $data = fread($fh, $toRead);
        if ($data === false || $data === '') break;
        echo $data;
        if (ob_get_level() > 0) @ob_flush();
        flush();
        $remaining -= strlen($data);
    }
    fclose($fh);
    exit;
}

header('Content-Length: ' . $fileSize);
$fh = fopen($realPath, 'rb');
$chunkSize = 16384;
while (!feof($fh)) {
    if (connection_aborted()) break;
    $data = fread($fh, $chunkSize);
    if ($data === false || $data === '') break;
    echo $data;
    if (ob_get_level() > 0) @ob_flush();
    flush();
}
fclose($fh);
