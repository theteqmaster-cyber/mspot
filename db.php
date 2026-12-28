<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'db.php') {
    require_once('/var/www/html/ci_guard.php');
}

/**
 * db.php - SQLite + Okum-parity Music Library Engine for MSpot.
 * Independent database at: /var/www/html/mspot/data/mspot.db
 * Also maintains backwards-compatible getStats()/saveStats() helpers.
 */

define('MSPOT_DATA_DIR', __DIR__ . '/data');
define('MSPOT_DB_FILE', MSPOT_DATA_DIR . '/mspot.db');
define('MSPOT_SYNC_LOCK_FILE', MSPOT_DATA_DIR . '/sync.lock');
define('STATS_FILE', MSPOT_DATA_DIR . '/stats.json');
define('OKUM_DB_FILE', '/home/mphatic/.local/share/okum/okum.db');
define('MSPOT_SANITIZER_VERSION', 3);
define('MSPOT_CATEGORIES', ['pop', 'hiphop', 'trap', 'gospel', 'amapiano', 'country', 'traditional zimbabwe', 'other']);

define('VALID_AUDIO_EXTS', ['mp3', 'm4a', 'opus', 'aac', 'wav', 'flac', 'ogg', 'wma']);

/**
 * Discover active music directories across the local system and Second SSD,
 * filtering out redundant parent/child subdirectories.
 */
function getMusicDirs(): array {
    $candidates = [
        '/mnt/ssd_e/mspot',
        '/home/mphatic/Music',
        '/home/mphatic/music',
        '/home/mphatic/Downloads',
        '/home/mphatic/downloads',
        '/home/mphatic/.local/share/Euro Truck Simulator 2/music',
        '/home/mphatic/.local/share/ets2/music/songs',
    ];
    $found = [];
    foreach ($candidates as $dir) {
        $real = @realpath($dir);
        if (!$real || !is_dir($real) || !is_readable($real)) {
            continue;
        }
        $isDuplicateOrChild = false;
        foreach ($found as $existing) {
            if ($real === $existing || strpos($real, rtrim($existing, '/') . '/') === 0) {
                $isDuplicateOrChild = true;
                break;
            }
        }
        if (!$isDuplicateOrChild) {
            $found[] = $real;
        }
    }
    return $found;
}

/**
 * Verify whether the Second SSD mount (/mnt/ssd_e) is currently active.
 */
function isSecondSsdMountedMSpot(): bool {
    $mounts = @file_get_contents('/proc/mounts');
    if ($mounts === false) {
        return is_dir('/mnt/ssd_e/mspot');
    }
    return strpos($mounts, ' /mnt/ssd_e ') !== false;
}

/**
 * Map a file's actual leading header bytes + filename extension to real container ext & MIME.
 */
function detectAudioFormatFromHead(string $head, string $filepath): array {
    $fallbackExt = strtolower(pathinfo($filepath, PATHINFO_EXTENSION)) ?: 'mp3';
    $mimeMap = [
        'mp3'  => 'audio/mpeg',
        'm4a'  => 'audio/mp4',
        'opus' => 'audio/ogg; codecs=opus',
        'aac'  => 'audio/aac',
        'wav'  => 'audio/wav',
        'flac' => 'audio/flac',
        'ogg'  => 'audio/ogg',
        'wma'  => 'audio/x-ms-wma',
        'webm' => 'audio/webm',
    ];

    if (strlen($head) >= 4 && substr($head, 0, 4) === "\x1a\x45\xdf\xa3") {
        return ['ext' => 'webm', 'mime' => 'audio/webm'];
    }
    if (strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp') {
        return ['ext' => 'm4a', 'mime' => 'audio/mp4'];
    }
    if (strlen($head) >= 4 && substr($head, 0, 4) === 'OggS') {
        $ext = ($fallbackExt === 'opus') ? 'opus' : 'ogg';
        return ['ext' => $ext, 'mime' => $mimeMap[$ext]];
    }
    if (strlen($head) >= 4 && substr($head, 0, 4) === 'fLaC') {
        return ['ext' => 'flac', 'mime' => 'audio/flac'];
    }
    if (strlen($head) >= 4 && substr($head, 0, 4) === 'RIFF') {
        return ['ext' => 'wav', 'mime' => 'audio/wav'];
    }
    if (strlen($head) >= 4 && substr($head, 0, 4) === "\x30\x26\xb2\x75") {
        return ['ext' => 'wma', 'mime' => 'audio/x-ms-wma'];
    }

    return [
        'ext'  => $fallbackExt,
        'mime' => $mimeMap[$fallbackExt] ?? 'application/octet-stream',
    ];
}

/**
 * Inspect an audio file on disk to reject empty, truncated, text/HTML, or all-null files
 * and compute a deterministic content signature (filesize + head/mid/tail hash) for dedup.
 */
function inspectPlayableAudioFile(string $filepath, bool $quickOnly = false): ?array {
    if (!is_file($filepath) || !is_readable($filepath)) {
        return null;
    }
    $sz = @filesize($filepath);
    if ($sz === false || $sz < 4096) {
        return null;
    }
    $fh = @fopen($filepath, 'rb');
    if (!$fh) {
        return null;
    }

    $head = fread($fh, 16384);
    if ($head === false || strlen($head) < 64) {
        fclose($fh);
        return null;
    }

    $trimmedHead = ltrim($head);
    if (
        $trimmedHead !== '' && (
            stripos($trimmedHead, '<html') === 0 ||
            stripos($trimmedHead, '<!doc') === 0 ||
            stripos($trimmedHead, '<?xml') === 0 ||
            $trimmedHead[0] === '{'
        )
    ) {
        fclose($fh);
        return null;
    }

    $isHeadNulls = ($head === str_repeat("\0", strlen($head)));
    if ($quickOnly && !$isHeadNulls) {
        fclose($fh);
        return [
            'size'  => $sz,
            'mtime' => (int)(@filemtime($filepath) ?: 0),
            'sig'   => '',
            'fmt'   => detectAudioFormatFromHead($head, $filepath),
        ];
    }

    @fseek($fh, max(0, intdiv($sz, 2) - 8192));
    $mid = (string)fread($fh, 16384);
    $isMidNulls = ($mid !== '' && $mid === str_repeat("\0", strlen($mid)));
    if ($isHeadNulls && $isMidNulls) {
        fclose($fh);
        return null;
    }

    if ($quickOnly) {
        fclose($fh);
        return [
            'size'  => $sz,
            'mtime' => (int)(@filemtime($filepath) ?: 0),
            'sig'   => '',
            'fmt'   => detectAudioFormatFromHead($head, $filepath),
        ];
    }

    @fseek($fh, max(0, $sz - 16384));
    $tail = (string)fread($fh, 16384);
    fclose($fh);

    return [
        'size'  => $sz,
        'mtime' => (int)(@filemtime($filepath) ?: 0),
        'sig'   => $sz . ':' . md5($head . $mid . $tail),
        'fmt'   => detectAudioFormatFromHead($head, $filepath),
    ];
}

function isPlayableAudioFile(string $filepath): bool {
    return inspectPlayableAudioFile($filepath, true) !== null;
}

/**
 * Score duplicate copies of the same audio content so the cleanest canonical file wins.
 */
function canonicalTrackScore(string $filepath, string $source, int $playCount, int $isFavorite): int {
    $lower = strtolower($filepath);
    $base  = strtolower(pathinfo($filepath, PATHINFO_FILENAME));

    $score = match ($source) {
        'ssd'       => 4000,
        'music'     => 3000,
        'downloads' => 2000,
        default     => 1000,
    };

    if (strpos($lower, '/mnt/ssd_e/mspot/songs/') === 0) {
        $score -= 150;
    }
    if (strpos($lower, ' - copy') !== false) {
        $score -= 2200;
    }
    if (preg_match('/\(\d+\)$/', $base)) {
        $score -= 900;
    }
    if (preg_match('/_\d+$/', $base) && preg_match('/(?:128k|160k|256k|320k)_\d+$/i', $base)) {
        $score -= 700;
    }
    if (strpos($base, 'copy of ') === 0) {
        $score -= 1200;
    }

    $score += ($isFavorite * 50) + min($playCount, 40);
    $score += max(0, 500 - min(strlen($filepath), 500));
    return $score;
}

/**
 * Classify where a track lives (ssd / ets2 / downloads / music).
 */
function classifyTrackSource(string $filepath): string {
    $lower = strtolower($filepath);
    if (strpos($lower, '/mnt/ssd_e/') === 0) {
        return 'ssd';
    }
    if (strpos($lower, 'euro truck') !== false || strpos($lower, '/ets2/') !== false) {
        return 'ets2';
    }
    if (strpos($lower, '/downloads/') !== false) {
        return 'downloads';
    }
    return 'music';
}

function parseArtistAndTitle(string $filenameNoExt): array {
    // Clean common noisy suffixes for display while keeping original meaning
    $clean = preg_replace('/\((?:MP3|M4A)_\d+K\)/i', '', $filenameNoExt);
    $clean = trim($clean);
    if ($clean === '') {
        $clean = $filenameNoExt;
    }

    if (strpos($clean, ' - ') !== false) {
        $parts = explode(' - ', $clean, 2);
        $artist = trim(str_replace('_', ' ', $parts[0]));
        $title  = trim($parts[1]);
        if ($artist !== '' && $title !== '') {
            return [$artist, $title];
        }
    }
    if (strpos($clean, '_-_') !== false) {
        $parts = explode('_-_', $clean, 2);
        $artist = trim(str_replace('_', ' ', $parts[0]));
        $title  = trim(str_replace('_', ' ', $parts[1]));
        if ($artist !== '' && $title !== '') {
            return [$artist, $title];
        }
    }
    return ['Local Music', str_replace('_', ' ', $clean)];
}

function getMSpotMeta(PDO $pdo, string $key, string $default = ''): string {
    try {
        $stmt = $pdo->prepare("SELECT val FROM mspot_meta WHERE key = ? LIMIT 1");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== null) ? (string)$val : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function setMSpotMeta(PDO $pdo, string $key, string $val): void {
    $stmt = $pdo->prepare("
        INSERT INTO mspot_meta (key, val) VALUES (?, ?)
        ON CONFLICT(key) DO UPDATE SET val = excluded.val
    ");
    $stmt->execute([$key, $val]);
}

function pruneTrackById(PDO $pdo, string $id): void {
    if ($id === '') return;
    $pdo->prepare("DELETE FROM music_tracks WHERE id = ?")->execute([$id]);
}

/**
 * Append-only play event logger for MSpot Wrapped & longitudinal analytics.
 * Never throws or interrupts playback if logging fails.
 */
function recordPlayEvent(
    PDO $pdo,
    array $track,
    string $surface = 'web',
    string $deviceId = '',
    string $deviceName = '',
    ?string $playedAt = null
): void {
    try {
        $tid = (string)($track['id'] ?? '');
        if ($tid === '') return;
        $ts = ($playedAt !== null && trim($playedAt) !== '') ? trim($playedAt) : date('c');
        $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $stmt = $pdo->prepare("
            INSERT INTO play_events (
                track_id, filepath, title, artist, duration,
                surface, device_id, device_name, client_ip, played_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $tid,
            (string)($track['filepath'] ?? ''),
            (string)($track['title'] ?? ''),
            (string)($track['artist'] ?? ''),
            (int)($track['duration'] ?? 0),
            $surface,
            $deviceId,
            $deviceName,
            $clientIp,
            $ts,
        ]);
    } catch (Throwable $e) {
        // Non-fatal: playback must never fail due to telemetry logging
    }
}

function getMSpotDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    if (!is_dir(MSPOT_DATA_DIR)) {
        @mkdir(MSPOT_DATA_DIR, 0777, true);
    }

    $isNew = !file_exists(MSPOT_DB_FILE);
    $pdo = new PDO('sqlite:' . MSPOT_DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS music_tracks (
            id TEXT PRIMARY KEY,
            filepath TEXT UNIQUE NOT NULL,
            filename TEXT NOT NULL,
            title TEXT NOT NULL,
            artist TEXT NOT NULL,
            album TEXT DEFAULT '',
            duration INTEGER DEFAULT 0,
            ext TEXT DEFAULT '',
            source TEXT DEFAULT 'music',
            is_favorite INTEGER DEFAULT 0,
            play_count INTEGER DEFAULT 0,
            last_played_at TEXT,
            updated_at TEXT NOT NULL,
            content_sig TEXT DEFAULT '',
            file_size INTEGER DEFAULT 0,
            file_mtime INTEGER DEFAULT 0,
            real_mime TEXT DEFAULT '',
            category TEXT NOT NULL DEFAULT 'other'
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS mspot_meta (
            key TEXT PRIMARY KEY,
            val TEXT NOT NULL
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS play_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            track_id TEXT NOT NULL,
            filepath TEXT DEFAULT '',
            title TEXT DEFAULT '',
            artist TEXT DEFAULT '',
            duration INTEGER DEFAULT 0,
            surface TEXT NOT NULL DEFAULT 'web',
            device_id TEXT DEFAULT '',
            device_name TEXT DEFAULT '',
            client_ip TEXT DEFAULT '',
            played_at TEXT NOT NULL
        )
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_play_events_time ON play_events(played_at DESC)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_play_events_track ON play_events(track_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_play_events_surface ON play_events(surface, played_at DESC)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_play_events_dedup ON play_events(surface, filepath, played_at)");

    // Backward-compatible schema upgrade for existing mspot.db files
    $existingCols = [];
    foreach ($pdo->query("PRAGMA table_info(music_tracks)") as $colInfo) {
        $existingCols[$colInfo['name']] = true;
    }
    $migrations = [
        'content_sig' => "TEXT DEFAULT ''",
        'file_size'   => "INTEGER DEFAULT 0",
        'file_mtime'  => "INTEGER DEFAULT 0",
        'real_mime'   => "TEXT DEFAULT ''",
        'category'    => "TEXT NOT NULL DEFAULT 'other'",
    ];
    foreach ($migrations as $colName => $colDef) {
        if (!isset($existingCols[$colName])) {
            $pdo->exec("ALTER TABLE music_tracks ADD COLUMN $colName $colDef");
        }
    }

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_title ON music_tracks(title COLLATE NOCASE)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_artist ON music_tracks(artist COLLATE NOCASE)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_filename ON music_tracks(filename COLLATE NOCASE)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_fav ON music_tracks(is_favorite)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_source ON music_tracks(source)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_sig ON music_tracks(content_sig)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_category ON music_tracks(category)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_play_order ON music_tracks(play_count DESC, last_played_at DESC, updated_at DESC)");

    if ($isNew) {
        @chmod(MSPOT_DB_FILE, 0666);
        syncMusicLibrary($pdo, true, true);
    } else {
        $count = (int)$pdo->query("SELECT COUNT(*) FROM music_tracks")->fetchColumn();
        $curSanitizerVer = (int)getMSpotMeta($pdo, 'sanitizer_version', '0');
        if ($count === 0 || $curSanitizerVer < MSPOT_SANITIZER_VERSION) {
            syncMusicLibrary($pdo, true, true);
        }
    }

    return $pdo;
}

/**
 * Scans all music directories, rejects broken/empty/corrupt audio files,
 * deduplicates byte-identical copies across folders (preserving highest-priority path
 * and folding favorites/play counts), and prunes stale rows from mspot.db.
 */
function syncMusicLibrary(?PDO $pdo = null, bool $importExternalStats = true, bool $forceVerify = false): int {
    if ($pdo === null) {
        $pdo = getMSpotDB();
    }

    $lockFp = @fopen(MSPOT_SYNC_LOCK_FILE, 'c+');
    if ($lockFp) {
        @chmod(MSPOT_SYNC_LOCK_FILE, 0666);
        @flock($lockFp, LOCK_EX);
    }

    try {
        $now = date('c');

        // 1. Load existing tracks from mspot.db
        $existingByPath = [];
        $stmt = $pdo->query("
            SELECT id, filepath, filename, title, artist, album, duration, ext, source,
                   is_favorite, play_count, last_played_at, content_sig, file_size, file_mtime, real_mime, category
            FROM music_tracks
        ");
        while ($row = $stmt->fetch()) {
            $existingByPath[$row['filepath']] = $row;
        }

        // 2. Optionally load metadata & play counts from Okum DB (read-only)
        $okumByPath = [];
        if ($importExternalStats && is_file(OKUM_DB_FILE) && is_readable(OKUM_DB_FILE)) {
            try {
                $okumPdo = new PDO('sqlite:' . OKUM_DB_FILE, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT,
                    PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY
                ]);
                $q = $okumPdo->query("SELECT filepath, title, artist, album, duration, is_favorite, play_count, last_played_at FROM music_tracks");
                if ($q) {
                    while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
                        $okumByPath[$r['filepath']] = $r;
                    }
                }
                $okumPdo = null;
            } catch (Throwable $e) {
            }
        }

        // 3. Load legacy stats.json play counts by filename
        $legacyCountsByFilename = [];
        $legacyLastPlayedByFilename = [];
        if ($importExternalStats && is_file(STATS_FILE)) {
            $stats = getStats();
            foreach (($stats['counts'] ?? []) as $urlKey => $cnt) {
                $qPos = strpos($urlKey, 'file=');
                $rawFile = ($qPos !== false) ? rawurldecode(substr($urlKey, $qPos + 5)) : rawurldecode($urlKey);
                $base = basename($rawFile);
                if ($base !== '') {
                    $legacyCountsByFilename[$base] = max($legacyCountsByFilename[$base] ?? 0, (int)$cnt);
                }
            }
            foreach (($stats['tracks'] ?? []) as $urlKey => $meta) {
                $qPos = strpos($urlKey, 'file=');
                $rawFile = ($qPos !== false) ? rawurldecode(substr($urlKey, $qPos + 5)) : rawurldecode($urlKey);
                $base = basename($rawFile);
                if ($base !== '' && !empty($meta['last_played'])) {
                    $iso = date('c', (int)$meta['last_played']);
                    if (!isset($legacyLastPlayedByFilename[$base]) || $iso > $legacyLastPlayedByFilename[$base]) {
                        $legacyLastPlayedByFilename[$base] = $iso;
                    }
                }
            }
        }

        // 4. Scan directories and validate + group candidates by content signature
        $musicDirs = getMusicDirs();
        $seenDiskPaths = [];
        $candidatesBySig = [];

        foreach ($musicDirs as $dir) {
            try {
                $dirIt = new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS);
                $it = new RecursiveIteratorIterator($dirIt, RecursiveIteratorIterator::SELF_FIRST, RecursiveIteratorIterator::CATCH_GET_CHILD);
                foreach ($it as $fileInfo) {
                    if (!$fileInfo->isFile()) continue;
                    $ext = strtolower($fileInfo->getExtension());
                    if (!in_array($ext, VALID_AUDIO_EXTS, true)) continue;

                    $fullPath = $fileInfo->getRealPath() ?: $fileInfo->getPathname();
                    if (isset($seenDiskPaths[$fullPath])) continue;
                    $seenDiskPaths[$fullPath] = true;

                    $ex = $existingByPath[$fullPath] ?? null;
                    $sz = @filesize($fullPath);
                    $mt = @filemtime($fullPath);
                    if ($sz === false || $sz < 4096 || !is_readable($fullPath)) {
                        continue;
                    }

                    $sig = '';
                    $realExt = $ext;
                    $realMime = '';
                    $useCachedSig = (
                        !$forceVerify &&
                        $ex &&
                        !empty($ex['content_sig']) &&
                        (int)($ex['file_size'] ?? 0) === (int)$sz &&
                        (int)($ex['file_mtime'] ?? 0) === (int)$mt &&
                        !empty($ex['real_mime'])
                    );

                    if ($useCachedSig) {
                        $sig = (string)$ex['content_sig'];
                        $realExt = ltrim((string)($ex['ext'] ?: $ext), '.') ?: $ext;
                        $realMime = (string)$ex['real_mime'];
                    } else {
                        $info = inspectPlayableAudioFile($fullPath, false);
                        if ($info === null) {
                            continue;
                        }
                        $sig = $info['sig'];
                        $realExt = $info['fmt']['ext'];
                        $realMime = $info['fmt']['mime'];
                    }

                    $filename = $fileInfo->getFilename();
                    $nameNoExt = pathinfo($filename, PATHINFO_FILENAME);
                    [$parsedArtist, $parsedTitle] = parseArtistAndTitle($nameNoExt);
                    $okum = $okumByPath[$fullPath] ?? null;

                    $title = $parsedTitle;
                    if ($ex && !empty($ex['title']) && $ex['title'] !== $nameNoExt) {
                        $title = $ex['title'];
                    } elseif ($okum && !empty($okum['title']) && $okum['title'] !== $nameNoExt) {
                        $cleanOkum = preg_replace('/\((?:MP3|M4A)_\d+K\)/i', '', $okum['title']);
                        $title = trim($cleanOkum) ?: $okum['title'];
                    }

                    $artist = $parsedArtist;
                    if ($ex && !empty($ex['artist']) && $ex['artist'] !== 'Local Music') {
                        $artist = $ex['artist'];
                    } elseif ($okum && !empty($okum['artist']) && $okum['artist'] !== 'Local Music') {
                        $artist = str_replace('_', ' ', $okum['artist']);
                    }

                    $album = ($ex['album'] ?? '') ?: ($okum['album'] ?? '');
                    $duration = max((int)($ex['duration'] ?? 0), (int)($okum['duration'] ?? 0));
                    // mspot.db is the authoritative unified store; Okum live plays & favorites
                    // sync via okum_bridge.php (never re-merge okum.play_count with MAX()).
                    $isFav = $ex ? (int)($ex['is_favorite'] ?? 0) : (int)($okum['is_favorite'] ?? 0);
                    $exCount = (int)($ex['play_count'] ?? 0);
                    $okumCount = $ex ? 0 : (int)($okum['play_count'] ?? 0);
                    $legCount = (int)($legacyCountsByFilename[$filename] ?? 0);
                    $lastPlayed = $ex['last_played_at'] ?? null;
                    if (!$lastPlayed && $okum && !empty($okum['last_played_at'])) {
                        $lastPlayed = $okum['last_played_at'];
                    }
                    if (!$lastPlayed && isset($legacyLastPlayedByFilename[$filename])) {
                        $lastPlayed = $legacyLastPlayedByFilename[$filename];
                    }

                    $source = classifyTrackSource($fullPath);
                    $candidatesBySig[$sig][] = [
                        'id'             => substr(md5($fullPath), 0, 16),
                        'filepath'       => $fullPath,
                        'filename'       => $filename,
                        'title'          => $title,
                        'artist'         => $artist,
                        'album'          => $album,
                        'duration'       => $duration,
                        'ext'            => '.' . $realExt,
                        'source'         => $source,
                        'is_favorite'    => $isFav,
                        'ex_play_count'  => $exCount,
                        'okum_play_count'=> $okumCount,
                        'leg_play_count' => $legCount,
                        'last_played_at' => $lastPlayed,
                        'content_sig'    => $sig,
                        'file_size'      => (int)$sz,
                        'file_mtime'     => (int)$mt,
                        'real_mime'      => $realMime,
                        'category'       => (!empty($ex['category']) ? (string)$ex['category'] : 'other'),
                        'score'          => canonicalTrackScore($fullPath, $source, max($exCount, $okumCount), $isFav),
                        'ex_row'         => $ex,
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        // 5. Collapse each identical-audio signature group to one canonical winner
        $seenWinnerPaths = [];
        $toUpsert = [];

        foreach ($candidatesBySig as $sig => $group) {
            usort($group, fn($a, $b) => $b['score'] <=> $a['score']);
            $winner = $group[0];

            // Fold metadata across all duplicate copies in this group
            $sumExPlays = 0;
            $maxOkumPlays = 0;
            $maxLegPlays = 0;
            $mergedFav = 0;
            $mergedDur = 0;
            $mergedLast = null;

            foreach ($group as $cand) {
                $sumExPlays += (int)$cand['ex_play_count'];
                $maxOkumPlays = max($maxOkumPlays, (int)$cand['okum_play_count']);
                $maxLegPlays = max($maxLegPlays, (int)$cand['leg_play_count']);
                $mergedFav = max($mergedFav, (int)$cand['is_favorite']);
                $mergedDur = max($mergedDur, (int)$cand['duration']);
                if (!empty($cand['last_played_at']) && (!$mergedLast || $cand['last_played_at'] > $mergedLast)) {
                    $mergedLast = $cand['last_played_at'];
                }
            }
            $mergedPlayCount = max($sumExPlays, $maxOkumPlays, $maxLegPlays);

            $fp = $winner['filepath'];
            $seenWinnerPaths[$fp] = true;
            $ex = $winner['ex_row'];

            if (
                !$ex ||
                (int)$ex['play_count'] !== $mergedPlayCount ||
                (int)$ex['is_favorite'] !== $mergedFav ||
                (int)$ex['duration'] !== $mergedDur ||
                $ex['title'] !== $winner['title'] ||
                $ex['artist'] !== $winner['artist'] ||
                $ex['source'] !== $winner['source'] ||
                $ex['ext'] !== $winner['ext'] ||
                ($ex['last_played_at'] ?? null) !== $mergedLast ||
                ($ex['content_sig'] ?? '') !== $winner['content_sig'] ||
                (int)($ex['file_size'] ?? 0) !== $winner['file_size'] ||
                (int)($ex['file_mtime'] ?? 0) !== $winner['file_mtime'] ||
                ($ex['real_mime'] ?? '') !== $winner['real_mime']
            ) {
                $toUpsert[] = [
                    'id'             => $winner['id'],
                    'filepath'       => $fp,
                    'filename'       => $winner['filename'],
                    'title'          => $winner['title'],
                    'artist'         => $winner['artist'],
                    'album'          => $winner['album'],
                    'duration'       => $mergedDur,
                    'ext'            => $winner['ext'],
                    'source'         => $winner['source'],
                    'is_favorite'    => $mergedFav,
                    'play_count'     => $mergedPlayCount,
                    'last_played_at' => $mergedLast,
                    'updated_at'     => $now,
                    'content_sig'    => $winner['content_sig'],
                    'file_size'      => $winner['file_size'],
                    'file_mtime'     => $winner['file_mtime'],
                    'real_mime'      => $winner['real_mime'],
                    'category'       => $winner['category'] ?? 'other',
                ];
            }
        }

        // 6. Prune duplicate, broken, empty, and deleted rows (preserve unmounted SSD only when unmounted)
        $ssdMounted = isSecondSsdMountedMSpot();
        $stalePaths = [];
        foreach ($existingByPath as $fp => $_) {
            if (strpos($fp, '/mnt/ssd_e/') === 0 && !$ssdMounted) {
                continue;
            }
            if (!isset($seenWinnerPaths[$fp])) {
                $stalePaths[] = $fp;
            }
        }

        if (!empty($stalePaths) || !empty($toUpsert)) {
            $pdo->beginTransaction();
            try {
                if (!empty($stalePaths)) {
                    $delStmt = $pdo->prepare("DELETE FROM music_tracks WHERE filepath = ?");
                    foreach ($stalePaths as $sfp) {
                        $delStmt->execute([$sfp]);
                    }
                }

                if (!empty($toUpsert)) {
                    $upStmt = $pdo->prepare("
                        INSERT INTO music_tracks (
                            id, filepath, filename, title, artist, album, duration, ext, source,
                            is_favorite, play_count, last_played_at, updated_at,
                            content_sig, file_size, file_mtime, real_mime, category
                        ) VALUES (
                            :id, :filepath, :filename, :title, :artist, :album, :duration, :ext, :source,
                            :is_favorite, :play_count, :last_played_at, :updated_at,
                            :content_sig, :file_size, :file_mtime, :real_mime, :category
                        )
                        ON CONFLICT(filepath) DO UPDATE SET
                            id = excluded.id,
                            filename = excluded.filename,
                            title = excluded.title,
                            artist = excluded.artist,
                            album = excluded.album,
                            duration = MAX(music_tracks.duration, excluded.duration),
                            ext = excluded.ext,
                            source = excluded.source,
                            is_favorite = MAX(music_tracks.is_favorite, excluded.is_favorite),
                            play_count = MAX(music_tracks.play_count, excluded.play_count),
                            last_played_at = COALESCE(excluded.last_played_at, music_tracks.last_played_at),
                            updated_at = excluded.updated_at,
                            content_sig = excluded.content_sig,
                            file_size = excluded.file_size,
                            file_mtime = excluded.file_mtime,
                            real_mime = excluded.real_mime,
                            category = CASE
                                WHEN music_tracks.category IS NOT NULL AND music_tracks.category != '' AND music_tracks.category != 'other'
                                    THEN music_tracks.category
                                ELSE excluded.category
                            END
                    ");
                    foreach ($toUpsert as $item) {
                        $upStmt->execute($item);
                    }
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }

        setMSpotMeta($pdo, 'sanitizer_version', (string)MSPOT_SANITIZER_VERSION);
        setMSpotMeta($pdo, 'last_sync_at', (string)time());

        return (int)$pdo->query("SELECT COUNT(*) FROM music_tracks")->fetchColumn();
    } finally {
        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }
}

function formatTrackForApi(array $row): array {
    $id = $row['id'];
    return [
        'id'             => $id,
        'filepath'       => $row['filepath'],
        'filename'       => $row['filename'],
        'title'          => $row['title'],
        'artist'         => $row['artist'],
        'name'           => ($row['artist'] && $row['artist'] !== 'Local Music')
                            ? ($row['artist'] . ' - ' . $row['title'])
                            : $row['title'],
        'album'          => $row['album'] ?? '',
        'duration'       => (int)($row['duration'] ?? 0),
        'ext'            => strtoupper(ltrim($row['ext'] ?? '', '.')),
        'source'         => $row['source'] ?? 'music',
        'category'       => (!empty($row['category']) ? (string)$row['category'] : 'other'),
        'is_favorite'    => (int)($row['is_favorite'] ?? 0),
        'play_count'     => (int)($row['play_count'] ?? 0),
        'last_played_at' => $row['last_played_at'] ?? null,
        'url'            => 'stream.php?id=' . rawurlencode($id),
        'artUrl'         => 'art.php?id=' . rawurlencode($id),
    ];
}

// ── Backwards-Compatible Legacy JSON Helpers ──
function getStats(): array {
    $filePath = STATS_FILE;
    if (!file_exists($filePath)) {
        return ['counts' => [], 'tracks' => []];
    }
    $fp = @fopen($filePath, 'r');
    if (!$fp) return ['counts' => [], 'tracks' => []];
    flock($fp, LOCK_SH);
    $content = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $data = json_decode($content, true);
    return is_array($data) ? $data : ['counts' => [], 'tracks' => []];
}

function saveStats(array $data): bool {
    $filePath = STATS_FILE;
    $dir = dirname($filePath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    $fp = @fopen($filePath, 'c+');
    if (!$fp) return false;
    if (flock($fp, LOCK_EX)) {
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data, JSON_PRETTY_PRINT));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
        return true;
    }
    fclose($fp);
    return false;
}
