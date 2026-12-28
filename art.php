<?php
require_once __DIR__ . '/db.php';

/**
 * art.php - Extracts embedded ID3v2 / MP4 cover art with disk-cache,
 * and falls back to Okum's deterministic procedural vinyl gradient sleeve PNG/SVG.
 * Publicly readable without session cookies so Firefox/Chrome C++ MediaSession
 * (LOAD_ANONYMOUS) and Linux MPRIS desktop applets can fetch artwork directly.
 */

$cacheDir = __DIR__ . '/cache/art';
$filePath = false;
$seedKey  = 'okum';

if (!empty($_GET['id'])) {
    $id = trim((string)$_GET['id']);
    $seedKey = $id;
    $pdo = getMSpotDB();
    $stmt = $pdo->prepare("SELECT filepath FROM music_tracks WHERE id = ?");
    $stmt->execute([$id]);
    $fp = $stmt->fetchColumn();
    if ($fp && is_file($fp)) {
        $filePath = realpath($fp) ?: $fp;
        $seedKey  = $filePath;
    }
} elseif (!empty($_GET['file'])) {
    $requested = ltrim(rawurldecode((string)$_GET['file']), '/\\');
    $seedKey   = $requested;
    if (strpos($requested, '..') === false) {
        foreach (getMusicDirs() as $dir) {
            $candidate = realpath($dir . '/' . $requested);
            if ($candidate && strpos($candidate, $dir) === 0 && is_file($candidate)) {
                $filePath = $candidate;
                $seedKey  = $candidate;
                break;
            }
        }
    }
}

if (!$filePath || !is_file($filePath)) {
    serveProceduralVinylSvg($seedKey);
    exit;
}

$hash      = md5($filePath);
$cacheBase = $cacheDir . '/' . $hash;

foreach (['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'] as $ext => $mime) {
    $cachePath = $cacheBase . '.' . $ext;
    if (is_file($cachePath)) {
        sendCached($cachePath, $mime);
        exit;
    }
}

if (is_file($cacheBase . '.none')) {
    serveProceduralVinylSvg($filePath);
    exit;
}

$image = extractCoverArt($filePath);
if ($image === null) {
    @mkdir($cacheDir, 0777, true);
    @touch($cacheBase . '.none');
    serveProceduralVinylSvg($filePath);
    exit;
}

@mkdir($cacheDir, 0777, true);
$ext      = ($image['mime'] === 'image/png') ? 'png' : (($image['mime'] === 'image/webp') ? 'webp' : 'jpg');
$savePath = $cacheBase . '.' . $ext;
@file_put_contents($savePath, $image['data']);
if (is_file($savePath)) {
    sendCached($savePath, $image['mime']);
} else {
    header('Content-Type: ' . $image['mime']);
    echo $image['data'];
}
exit;

// ── Helpers ───────────────────────────────────────────────────────────────────
function sendCached(string $path, string $mime): void {
    $size = filesize($path);
    $etag = '"' . md5($path . $size) . '"';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $size);
    header('Cache-Control: public, max-age=604800, immutable');
    header('ETag: ' . $etag);
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag) {
        http_response_code(304);
        return;
    }
    readfile($path);
}

/**
 * Generates the exact Okum-style procedural vinyl sleeve (CoverArtCache.get_default_pixmap)
 * as an ultra-lightweight, infinitely scalable SVG.
 */
function serveProceduralVinylSvg(string $seed): void {
    $hashInt = hexdec(substr(md5($seed), 0, 8));
    $h1 = $hashInt % 360;
    $hBucket = (int)(floor($h1 / 10) * 10) % 360;
    $rasterVinyl = __DIR__ . '/cache/art/vinyl/vinyl_' . $hBucket . '.png';
    if (is_file($rasterVinyl)) {
        sendCached($rasterVinyl, 'image/png');
        return;
    }

    $etag = '"vinyl-' . substr(md5($seed), 0, 16) . '"';
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=604800, immutable');
    header('ETag: ' . $etag);
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag) {
        http_response_code(304);
        return;
    }

    $h2 = ($h1 + 42) % 360;

    echo <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" width="200" height="200">
  <defs>
    <linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="hsl({$h1}, 72%, 52%)"/>
      <stop offset="100%" stop-color="hsl({$h2}, 78%, 32%)"/>
    </linearGradient>
    <radialGradient id="s" cx="30%" cy="25%" r="70%">
      <stop offset="0%" stop-color="rgba(255,255,255,0.22)"/>
      <stop offset="100%" stop-color="rgba(0,0,0,0.25)"/>
    </radialGradient>
  </defs>
  <rect width="200" height="200" rx="22" fill="url(#g)"/>
  <rect width="200" height="200" rx="22" fill="url(#s)"/>
  <circle cx="100" cy="100" r="70" fill="none" stroke="rgba(255,255,255,0.2)" stroke-width="2.5"/>
  <circle cx="100" cy="100" r="54" fill="none" stroke="rgba(255,255,255,0.12)" stroke-width="1.5"/>
  <circle cx="100" cy="100" r="40" fill="none" stroke="rgba(255,255,255,0.22)" stroke-width="2.2"/>
  <circle cx="100" cy="100" r="17" fill="rgba(15,23,42,0.88)" stroke="rgba(255,255,255,0.25)" stroke-width="1.5"/>
  <circle cx="100" cy="100" r="5" fill="hsl({$h1}, 80%, 65%)"/>
</svg>
SVG;
}

function extractCoverArt(string $filePath): ?array {
    $fh = @fopen($filePath, 'rb');
    if (!$fh) return null;

    $header = fread($fh, 12);
    if (strlen($header) < 10) {
        fclose($fh);
        return null;
    }

    // 1. Check ID3v2 (MP3 / AAC / FLAC with ID3 wrapper)
    if (substr($header, 0, 3) === 'ID3') {
        $majorVersion = ord($header[3]);
        $flags        = ord($header[5]);
        $hasExtHeader = ($flags & 0x40) !== 0;
        $tagSize      = synchsafeToInt(substr($header, 6, 4));

        fseek($fh, 10);
        $safeSize = min($tagSize, 16 * 1024 * 1024);
        $tagData  = ($safeSize > 0) ? fread($fh, $safeSize) : '';
        fclose($fh);
        if ($tagData === false || strlen($tagData) < 4) return null;

        $offset = 0;
        if ($majorVersion >= 3 && $hasExtHeader) {
            $extSize = ($majorVersion === 4)
                ? synchsafeToInt(substr($tagData, 0, 4))
                : unpack('N', substr($tagData, 0, 4))[1];
            $offset += $extSize;
        }

        $frameIdLen = ($majorVersion >= 3) ? 4 : 3;

        while ($offset < strlen($tagData) - ($frameIdLen + 6)) {
            $frameId = substr($tagData, $offset, $frameIdLen);
            if ($frameId === str_repeat("\x00", $frameIdLen)) break;
            $offset += $frameIdLen;

            if ($majorVersion >= 3) {
                $frameSize = ($majorVersion === 4)
                    ? synchsafeToInt(substr($tagData, $offset, 4))
                    : unpack('N', substr($tagData, $offset, 4))[1];
                $offset += 6;
            } else {
                $sz = substr($tagData, $offset, 3);
                $frameSize = (ord($sz[0]) << 16) | (ord($sz[1]) << 8) | ord($sz[2]);
                $offset += 3;
            }

            if ($frameSize <= 0 || $offset + $frameSize > strlen($tagData)) break;

            $frameData = substr($tagData, $offset, $frameSize);
            $offset   += $frameSize;

            if ($frameId !== 'APIC' && $frameId !== 'PIC') continue;

            $pos = 1;
            if ($frameId === 'APIC') {
                $nullPos = strpos($frameData, "\x00", $pos);
                if ($nullPos === false) continue;
                $mimeType = strtolower(substr($frameData, $pos, $nullPos - $pos));
                $pos = $nullPos + 2;
                $enc = ord($frameData[0]);
                $nullSeq = ($enc === 1 || $enc === 2) ? "\x00\x00" : "\x00";
                $descEnd = strpos($frameData, $nullSeq, $pos);
                if ($descEnd === false) continue;
                $pos = $descEnd + strlen($nullSeq);
            } else {
                $imgFmt   = strtolower(substr($frameData, $pos, 3));
                $mimeType = match($imgFmt) { 'jpg' => 'image/jpeg', 'png' => 'image/png', default => 'image/jpeg' };
                $pos += 4;
                $nullPos = strpos($frameData, "\x00", $pos);
                if ($nullPos === false) continue;
                $pos = $nullPos + 1;
            }

            if ($mimeType === 'image/jpg' || empty($mimeType)) $mimeType = 'image/jpeg';

            $imageData = substr($frameData, $pos);
            if (strlen($imageData) < 16) continue;

            return ['mime' => $mimeType, 'data' => $imageData];
        }
        return null;
    }

    // 2. Check MP4 / M4A ('ftyp' at byte 4, 'covr' atom)
    if (substr($header, 4, 4) === 'ftyp') {
        fseek($fh, 0);
        $chunk = fread($fh, 2 * 1024 * 1024); // Read up to 2MB for metadata atom
        fclose($fh);
        if ($chunk !== false) {
            $covrPos = strpos($chunk, 'covr');
            if ($covrPos !== false) {
                $dataPos = strpos($chunk, 'data', $covrPos);
                if ($dataPos !== false && $dataPos - $covrPos < 64 && $dataPos >= 4) {
                    $atomSize = unpack('N', substr($chunk, $dataPos - 4, 4))[1];
                    $flags    = unpack('N', substr($chunk, $dataPos + 4, 4))[1];
                    $imgStart = $dataPos + 12;
                    $imgLen   = $atomSize - 16;
                    if ($imgLen > 32 && $imgStart + $imgLen <= strlen($chunk)) {
                        $imgBytes = substr($chunk, $imgStart, $imgLen);
                        $mime = ($flags === 14 || substr($imgBytes, 0, 4) === "\x89PNG") ? 'image/png' : 'image/jpeg';
                        return ['mime' => $mime, 'data' => $imgBytes];
                    }
                }
            }
        }
        return null;
    }

    fclose($fh);
    return null;
}

function synchsafeToInt(string $bytes): int {
    $n = 0;
    for ($i = 0; $i < strlen($bytes); $i++) {
        $n = ($n << 7) | (ord($bytes[$i]) & 0x7F);
    }
    return $n;
}
