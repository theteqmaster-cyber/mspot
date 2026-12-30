<?php
/**
 * mobile_api.php — Dedicated Local-Only Native Mobile Backend for MSpot Flutter APK.
 *
 * Features:
 *   1. Strictly Local-Network Only (rejects non-LAN/non-private requests to guarantee 0 mobile data usage).
 *   2. Zero-Config Auto-Discovery Beacon (`action=beacon`) so the APK can discover the laptop
 *      even when the router DHCP IP changes.
 *   3. One-Time Password Pairing (`action=pair`) issuing a permanent 256-bit cryptographic
 *      `device_token` stored in `/var/www/html/mspot/data/mspot.db` (`paired_devices` table).
 *   4. Full & Delta Catalog Sync (`action=catalog`) for all 4,568+ tracks.
 *   5. Bi-Directional Offline Event Sync (`action=sync_events`) for offline plays, favorites & durations.
 *   6. Token-Authenticated HTTP Range Audio Streaming & Downloading (`action=stream`).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/qlinker_db.php';
require_once '/var/www/html/mobile_cloud_guard.php';
require_once '/var/www/html/gateway_qr_lib.php';

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-MSpot-Token, Range');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!isStrictLocalLanClient() && !isCloudflareTunnelRequest()) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode([
        'ok'    => false,
        'error' => 'MSpot Mobile API denies external public IPs outside Local Wi-Fi / paired Cloud Tunnel.'
    ]);
    exit;
}

/**
 * Ensure `paired_devices` table exists in mspot.db
 */
function ensureMobileTables(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS paired_devices (
            device_id TEXT PRIMARY KEY,
            device_name TEXT NOT NULL,
            device_model TEXT DEFAULT '',
            token_hash TEXT NOT NULL,
            last_ip TEXT DEFAULT '',
            paired_at TEXT NOT NULL,
            last_seen_at TEXT NOT NULL
        )
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mspot_paired_token ON paired_devices(token_hash)");
    $checked = true;
}

/**
 * Read master password from ci_guard.php without triggering its session/output logic
 */
function getGatewayMasterPassword(): string {
    if (function_exists('gwQrMasterPassword')) {
        $pw = gwQrMasterPassword();
        if ($pw !== '') return $pw;
    }
    $envVal = getenv('GATEWAY_MASTER_PASSWORD');
    if (is_string($envVal) && trim($envVal) !== '') {
        return trim($envVal);
    }
    foreach (['/etc/mphatic-gateway.env', '/home/mphatic/.config/mphatic-gateway/gateway.env', '/var/www/html/.env'] as $envPath) {
        if (!is_readable($envPath)) continue;
        foreach ((array)@file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            if (strpos($line, 'GATEWAY_MASTER_PASSWORD=') === 0) {
                $val = trim(substr($line, strlen('GATEWAY_MASTER_PASSWORD=')), " \t\n\r\0\x0B\"'");
                if ($val !== '') return $val;
            }
        }
    }
    $guardPath = '/var/www/html/ci_guard.php';
    if (is_readable($guardPath)) {
        $src = (string)@file_get_contents($guardPath);
        if (preg_match('/\$MASTER_PASSWORD\s*=\s*[\'"]([^\'"]+)[\'"]\s*;/', $src, $m)) {
            return $m[1];
        }
    }
    return '';
}

/**
 * Deterministic Gateway ID so the APK can verify it found the real MSpot server on any IP
 */
function getGatewayId(): string {
    $seed = 'mspot_gateway_v1_' . (gethostname() ?: 'mphatic') . '_' . getGatewayMasterPassword();
    return substr(hash('sha256', $seed), 0, 24);
}

/**
 * Detect current physical LAN IPv4 and Wi-Fi SSID of the laptop.
 * Priority:
 *   1. Actual local interface IP that received this LAN request ($_SERVER['SERVER_ADDR'])
 *      so dual-NIC setups (e.g. Ethernet 172.16.x.x + Students-WiFi 10.130.x.x) NEVER
 *      hijack a Wi-Fi phone onto an unreachable wired VLAN IP.
 *   2. Active Wi-Fi interface (wl/wlan/wifi) ahead of wired Ethernet (en/eth).
 */
function getServerLanInfo(): array {
    $wifiIp = '';
    $wifiIface = '';
    $ethIp = '';
    $ethIface = '';
    $otherIp = '';
    $otherIface = '';
    $allIps = [];

    $lines = [];
    @exec('ip -o -4 addr show up 2>/dev/null', $lines);
    foreach ($lines as $line) {
        if (!preg_match('/^\d+:\s+([^\s]+)\s+inet\s+([0-9.]+)\//', trim($line), $m)) {
            continue;
        }
        $ifName = $m[1];
        $addr = $m[2];
        if ($ifName === 'lo' || preg_match('/^(docker|br-|veth|virbr|tun|tap|wg|tailscale|CloudflareWARP)/i', $ifName)) {
            continue;
        }
        if (strpos($addr, '127.') === 0) continue;
        $allIps[] = $addr;
        if (preg_match('/^(wl|wlan|wifi)/i', $ifName)) {
            if ($wifiIp === '') {
                $wifiIp = $addr;
                $wifiIface = $ifName;
            }
        } elseif (preg_match('/^(eth|en)/i', $ifName)) {
            if ($ethIp === '') {
                $ethIp = $addr;
                $ethIface = $ifName;
            }
        } elseif ($otherIp === '') {
            $otherIp = $addr;
            $otherIface = $ifName;
        }
    }

    // Prefer the exact server interface IP the LAN phone successfully connected to
    $servedIp = trim((string)($_SERVER['SERVER_ADDR'] ?? ''));
    if (strpos($servedIp, '::ffff:') === 0) {
        $servedIp = substr($servedIp, 7);
    }
    $validServedLan = !isCloudflareTunnelRequest()
        && filter_var($servedIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
        && strpos($servedIp, '127.') !== 0;

    if ($validServedLan) {
        $ip = $servedIp;
        $iface = ($servedIp === $wifiIp) ? $wifiIface : (($servedIp === $ethIp) ? $ethIface : 'lan');
    } elseif ($wifiIp !== '') {
        $ip = $wifiIp;
        $iface = $wifiIface;
    } elseif ($ethIp !== '') {
        $ip = $ethIp;
        $iface = $ethIface;
    } else {
        $ip = $otherIp;
        $iface = $otherIface;
    }

    // Ordered candidate list: primary IP first, then Wi-Fi, then Ethernet
    $orderedIps = array_values(array_unique(array_filter(array_merge([$ip, $wifiIp, $ethIp], $allIps))));

    $ssid = trim((string)@shell_exec('iwgetid -r 2>/dev/null'));
    return [
        'ip'       => $ip ?: ($servedIp ?: '127.0.0.1'),
        'lan_ips'  => $orderedIps,
        'iface'    => $iface,
        'ssid'     => $ssid,
        'hostname' => 'mphatic.local'
    ];
}

/**
 * Extract & validate device token from header or query string
 */
function verifyDeviceToken(PDO $pdo): ?array {
    ensureMobileTables($pdo);
    $rawToken = '';
    if (!empty($_SERVER['HTTP_X_MSPOT_TOKEN'])) {
        $rawToken = trim((string)$_SERVER['HTTP_X_MSPOT_TOKEN']);
    } elseif (!empty($_GET['token'])) {
        $rawToken = trim((string)$_GET['token']);
    } elseif (!empty($_POST['token'])) {
        $rawToken = trim((string)$_POST['token']);
    }

    if ($rawToken === '' || strlen($rawToken) < 32) {
        return null;
    }

    $tokenHash = hash('sha256', $rawToken);
    $stmt = $pdo->prepare("SELECT * FROM paired_devices WHERE token_hash = ? LIMIT 1");
    $stmt->execute([$tokenHash]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$device) {
        return null;
    }

    // Update last_seen_at & last_ip lightweight (non-fatal on transient SQLite lock)
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
    $now = date('Y-m-d H:i:s');
    try {
        if ($device['last_ip'] !== $clientIp || (strtotime($now) - strtotime($device['last_seen_at'])) > 30) {
            $upd = $pdo->prepare("UPDATE paired_devices SET last_ip = ?, last_seen_at = ? WHERE device_id = ?");
            $upd->execute([$clientIp, $now, $device['device_id']]);
        }
    } catch (Throwable $e) {
        // Non-fatal telemetry write; never break playback or sync
    }

    return $device;
}

$pdo = getMSpotDB();
$pdo->exec('PRAGMA busy_timeout = 12000');
ensureMobileTables($pdo);

$action = $_GET['action'] ?? $_POST['action'] ?? 'beacon';

// ── 1. AUTO-DISCOVERY BEACON ────────────────────────────────────────────────────────
if ($action === 'beacon' || $action === 'ping') {
    header('Content-Type: application/json');
    $device = verifyDeviceToken($pdo);
    if (isCloudflareTunnelRequest() && $device === null) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Paired device token required over Cloud Tunnel.']);
        exit;
    }
    $lan = getServerLanInfo();
    if (empty($lan['ip'])) {
        $lan['ip'] = detectGatewayPhysicalLanIp();
    }
    $totalTracks = (int)$pdo->query("SELECT COUNT(*) FROM music_tracks")->fetchColumn();
    $latestUpdate = (string)$pdo->query("SELECT MAX(updated_at) FROM music_tracks")->fetchColumn();

    echo json_encode([
        'ok'                => true,
        'service'           => 'MSPOT_GATEWAY_V1',
        'gateway_id'        => getGatewayId(),
        'hostname'          => $lan['hostname'],
        'lan_ip'            => $lan['ip'],
        'lan_ips'           => $lan['lan_ips'] ?? [$lan['ip']],
        'wifi_ssid'         => $lan['ssid'],
        'track_count'       => $totalTracks,
        'latest_update'     => $latestUpdate,
        'sanitizer_version' => MSPOT_SANITIZER_VERSION,
        'token_valid'       => ($device !== null),
        'via_cloud'         => isCloudflareTunnelRequest(),
        'device_name'       => $device['device_name'] ?? null,
        'server_time'       => time()
    ]);
    exit;
}

// ── 2. ONE-TIME PASSWORD PAIRING HANDSHAKE (Strictly LAN Only) ──────────────────────
if ($action === 'pair') {
    enforcePairingLocalOnly();
    header('Content-Type: application/json');
    $rawBody = file_get_contents('php://input');
    $jsonBody = $rawBody ? @json_decode($rawBody, true) : [];
    $input = is_array($jsonBody) ? array_merge($_POST, $jsonBody) : $_POST;

    $password    = trim((string)($input['password'] ?? ''));
    $deviceId    = trim((string)($input['device_id'] ?? ''));
    $deviceName  = trim((string)($input['device_name'] ?? 'Android Phone'));
    $deviceModel = trim((string)($input['device_model'] ?? 'Galaxy A17'));

    if ($password === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Password is required for initial pairing.']);
        exit;
    }

    $master = getGatewayMasterPassword();
    if (!hash_equals($master, $password)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Invalid Gateway password.']);
        exit;
    }

    if ($deviceId === '') {
        $deviceId = 'dev_' . substr(hash('sha256', ($deviceName . '_' . ($_SERVER['REMOTE_ADDR'] ?? '') . '_' . microtime(true))), 0, 20);
    }

    $rawToken  = bin2hex(random_bytes(32)); // 64-char hex (256-bit token)
    $tokenHash = hash('sha256', $rawToken);
    $now       = date('Y-m-d H:i:s');
    $clientIp  = $_SERVER['REMOTE_ADDR'] ?? '';

    $stmt = $pdo->prepare("
        INSERT INTO paired_devices (device_id, device_name, device_model, token_hash, last_ip, paired_at, last_seen_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT(device_id) DO UPDATE SET
            device_name  = excluded.device_name,
            device_model = excluded.device_model,
            token_hash   = excluded.token_hash,
            last_ip      = excluded.last_ip,
            last_seen_at = excluded.last_seen_at
    ");
    $stmt->execute([$deviceId, $deviceName, $deviceModel, $tokenHash, $clientIp, $now, $now]);

    $lan = getServerLanInfo();
    $totalTracks = (int)$pdo->query("SELECT COUNT(*) FROM music_tracks")->fetchColumn();

    echo json_encode([
        'ok'           => true,
        'service'      => 'MSPOT_GATEWAY_V1',
        'gateway_id'   => getGatewayId(),
        'device_id'    => $deviceId,
        'device_token' => $rawToken,
        'lan_ip'       => $lan['ip'],
        'hostname'     => $lan['hostname'],
        'wifi_ssid'    => $lan['ssid'],
        'track_count'  => $totalTracks
    ]);
    exit;
}

// ── 2b. 1-SCAN SIGNED QR PAIRING (Strictly Local LAN Only — Zero Typing) ────────────
if ($action === 'qr_pair') {
    enforcePairingLocalOnly();
    header('Content-Type: application/json');
    $rawBody = @file_get_contents('php://input');
    $jsonBody = is_string($rawBody) && trim($rawBody) !== '' ? @json_decode($rawBody, true) : [];
    $input = is_array($jsonBody) ? array_merge($_GET, $_POST, $jsonBody) : array_merge($_GET, $_POST);

    $ticket      = trim((string)($input['ticket'] ?? $input['q'] ?? ''));
    $deviceId    = trim((string)($input['device_id'] ?? ''));
    $deviceName  = trim((string)($input['device_name'] ?? 'Android Phone'));
    $deviceModel = trim((string)($input['device_model'] ?? 'Android'));

    if (!gwQrVerifyTicket('mspot', $ticket)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'QR ticket expired or invalid. Refresh QR on MSpot PC and scan again.']);
        exit;
    }

    if ($deviceId === '') {
        $deviceId = 'dev_' . substr(hash('sha256', ($deviceName . '_' . ($_SERVER['REMOTE_ADDR'] ?? '') . '_' . microtime(true))), 0, 20);
    }

    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $now       = date('Y-m-d H:i:s');
    $clientIp  = $_SERVER['REMOTE_ADDR'] ?? '';

    $stmt = $pdo->prepare("
        INSERT INTO paired_devices (device_id, device_name, device_model, token_hash, last_ip, paired_at, last_seen_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT(device_id) DO UPDATE SET
            device_name  = excluded.device_name,
            device_model = excluded.device_model,
            token_hash   = excluded.token_hash,
            last_ip      = excluded.last_ip,
            last_seen_at = excluded.last_seen_at
    ");
    $stmt->execute([$deviceId, $deviceName, $deviceModel, $tokenHash, $clientIp, $now, $now]);

    $net = gwQrDetectNetwork(false, false);
    $totalTracks = (int)$pdo->query("SELECT COUNT(*) FROM music_tracks")->fetchColumn();

    echo json_encode([
        'ok'           => true,
        'service'      => 'MSPOT_GATEWAY_V1',
        'gateway_id'   => getGatewayId(),
        'device_id'    => $deviceId,
        'device_token' => $rawToken,
        'lan_ip'       => $net['lan_ip'],
        'hostname'     => $net['hostname'],
        'wifi_ssid'    => $net['ssid'],
        'track_count'  => $totalTracks
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// ── ALL SUBSEQUENT ACTIONS REQUIRE A VALID PERMANENT DEVICE TOKEN ───────────────────
$device = verifyDeviceToken($pdo);
if ($device === null) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode([
        'ok'    => false,
        'error' => 'Device not paired or token invalid. Please pair with your Gateway password once.'
    ]);
    exit;
}

// ── 3. FULL OR DELTA CATALOG SYNC (`action=catalog`) ────────────────────────────────
if ($action === 'catalog') {
    header('Content-Type: application/json');
    $forceRescan = !empty($_GET['rescan']);
    $lastSyncTs  = (int)getMSpotMeta($pdo, 'last_sync_at', '0');
    if ($forceRescan || (time() - $lastSyncTs) > 60) {
        syncMusicLibrary($pdo, $forceRescan, $forceRescan);
    }

    $since = trim((string)($_GET['since'] ?? ''));
    if ($since !== '') {
        $stmt = $pdo->prepare("
            SELECT id, filename, title, artist, album, duration, ext, source,
                   COALESCE(NULLIF(category, ''), 'other') AS category,
                   is_favorite, play_count, last_played_at, updated_at
            FROM music_tracks
            WHERE updated_at > ?
            ORDER BY play_count DESC, title COLLATE NOCASE ASC
        ");
        $stmt->execute([$since]);
    } else {
        $stmt = $pdo->query("
            SELECT id, filename, title, artist, album, duration, ext, source,
                   COALESCE(NULLIF(category, ''), 'other') AS category,
                   is_favorite, play_count, last_played_at, updated_at
            FROM music_tracks
            ORDER BY play_count DESC, title COLLATE NOCASE ASC
        ");
    }

    $tracks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($tracks as &$t) {
        $t['duration']    = (int)$t['duration'];
        $t['is_favorite'] = (int)$t['is_favorite'];
        $t['play_count']  = (int)$t['play_count'];
        $t['ext']         = ltrim((string)($t['ext'] ?? ''), '.') ?: 'mp3';
        $t['category']    = strtolower(trim((string)($t['category'] ?? 'other'))) ?: 'other';
    }
    unset($t);

    $activeIds    = $pdo->query("SELECT id FROM music_tracks")->fetchAll(PDO::FETCH_COLUMN);
    $totalCount   = count($activeIds);
    $latestUpdate = (string)$pdo->query("SELECT MAX(updated_at) FROM music_tracks")->fetchColumn();
    $lan = getServerLanInfo();

    echo json_encode([
        'ok'                => true,
        'is_delta'          => ($since !== ''),
        'sanitizer_version' => MSPOT_SANITIZER_VERSION,
        'total_tracks'      => $totalCount,
        'latest_update'     => $latestUpdate,
        'lan_ip'            => $lan['ip'],
        'wifi_ssid'         => $lan['ssid'],
        'active_ids'        => $activeIds,
        'tracks'            => $tracks
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

// ── 4. BI-DIRECTIONAL OFFLINE EVENT SYNC (`action=sync_events`) ─────────────────────
if ($action === 'sync_events') {
    header('Content-Type: application/json');
    $rawBody = file_get_contents('php://input');
    $payload = $rawBody ? @json_decode($rawBody, true) : [];
    $events  = is_array($payload['events'] ?? null) ? $payload['events'] : [];

    $applied = 0;
    $updatedTracks = [];

    foreach ($events as $ev) {
        if (!is_array($ev)) continue;
        $type    = (string)($ev['type'] ?? '');
        $trackId = trim((string)($ev['track_id'] ?? ''));
        if ($trackId === '') continue;

        if ($type === 'play') {
            $now = date('Y-m-d H:i:s');
            $evPlayedAt = !empty($ev['played_at']) ? (string)$ev['played_at'] : date('c');
            $stmt = $pdo->prepare("
                UPDATE music_tracks 
                SET play_count = play_count + 1, last_played_at = ?, updated_at = ?
                WHERE id = ?
            ");
            $stmt->execute([$now, $now, $trackId]);
            if ($stmt->rowCount() > 0) {
                $applied++;
                $updatedTracks[$trackId] = ['id' => $trackId, 'played' => true];
                $tStmt = $pdo->prepare("SELECT id, filepath, title, artist, duration FROM music_tracks WHERE id = ? LIMIT 1");
                $tStmt->execute([$trackId]);
                $tRow = $tStmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($tRow)) {
                    $devId = (string)($device['device_id'] ?? '');
                    $devName = (string)($device['device_name'] ?? 'Mobile Device');
                    $surface = (stripos($devId, 'master_pi') !== false || stripos($devName, 'master pi') !== false)
                        ? 'master_pi'
                        : 'mobile';
                    recordPlayEvent($pdo, $tRow, $surface, $devId, $devName, $evPlayedAt);
                }
            }
        } elseif ($type === 'favorite') {
            $now = date('Y-m-d H:i:s');
            if (isset($ev['is_favorite'])) {
                $favVal = ((int)$ev['is_favorite']) ? 1 : 0;
            } else {
                $stmt = $pdo->prepare("SELECT is_favorite FROM music_tracks WHERE id = ?");
                $stmt->execute([$trackId]);
                $curr = $stmt->fetchColumn();
                $favVal = ((int)$curr === 1) ? 0 : 1;
            }
            $stmt = $pdo->prepare("UPDATE music_tracks SET is_favorite = ?, updated_at = ? WHERE id = ?");
            $stmt->execute([$favVal, $now, $trackId]);
            if ($stmt->rowCount() > 0) {
                $applied++;
                $updatedTracks[$trackId] = ['id' => $trackId, 'is_favorite' => $favVal];
            }
        } elseif ($type === 'duration') {
            $dur = (int)($ev['duration'] ?? 0);
            if ($dur > 0) {
                $now = date('Y-m-d H:i:s');
                $stmt = $pdo->prepare("UPDATE music_tracks SET duration = ?, updated_at = ? WHERE id = ? AND (duration IS NULL OR duration <= 0)");
                $stmt->execute([$dur, $now, $trackId]);
                if ($stmt->rowCount() > 0) {
                    $applied++;
                }
            }
        }
    }

    echo json_encode([
        'ok'             => true,
        'applied_count'  => $applied,
        'updated_tracks' => array_values($updatedTracks)
    ]);
    exit;
}

// ── 4b. QLINKER BOT BI-DIRECTIONAL SYNC (WISHLIST + CHATS + TELEMETRY) ──────────────
if ($action === 'qlinker_sync') {
    header('Content-Type: application/json');
    $rawBody = file_get_contents('php://input');
    $payload = $rawBody ? @json_decode($rawBody, true) : [];
    if (!is_array($payload)) {
        $payload = [];
    }

    $qdb = getQLinkerDB();
    $devId = (string)($device['device_id'] ?? '');
    $devName = (string)($device['device_name'] ?? 'MSpot Mobile');

    $syncedWishlist = 0;
    $syncedSessions = 0;
    $syncedMessages = 0;
    $syncedTelemetry = 0;

    // 1. Sync wishlist entries (strictly manual capture — NEVER auto-fetches)
    $wishItems = is_array($payload['wishlist'] ?? null) ? $payload['wishlist'] : [];
    foreach ($wishItems as $wi) {
        if (!is_array($wi)) continue;
        if (empty($wi['source_device'])) {
            $wi['source_device'] = $devName;
        }
        $res = qlinkerUpsertWishlistItem($qdb, $wi);
        if (!empty($res['ok'])) {
            $syncedWishlist++;
        }
    }

    // 2. Sync QLinker chat sessions
    $sessions = is_array($payload['sessions'] ?? null) ? $payload['sessions'] : [];
    if (!empty($sessions)) {
        $sStmt = $qdb->prepare("
            INSERT INTO qlinker_sessions (id, device_id, device_name, title, message_count, last_snippet, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(id) DO UPDATE SET
                title = excluded.title,
                message_count = MAX(qlinker_sessions.message_count, excluded.message_count),
                last_snippet = excluded.last_snippet,
                updated_at = excluded.updated_at
        ");
        foreach ($sessions as $s) {
            if (!is_array($s) || empty($s['id'])) continue;
            $sStmt->execute([
                (string)$s['id'],
                $devId,
                $devName,
                (string)($s['title'] ?? 'QLinker Chat'),
                (int)($s['message_count'] ?? 0),
                (string)($s['last_snippet'] ?? ''),
                (string)($s['created_at'] ?? date('c')),
                (string)($s['updated_at'] ?? date('c')),
            ]);
            $syncedSessions++;
        }
    }

    // 3. Sync QLinker chat messages
    $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
    if (!empty($messages)) {
        $mStmt = $qdb->prepare("
            INSERT OR IGNORE INTO qlinker_messages
                (id, session_id, device_id, role, text, intent, cards_json, chips_json, is_offline, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($messages as $m) {
            if (!is_array($m) || empty($m['id']) || empty($m['session_id'])) continue;
            $mStmt->execute([
                (string)$m['id'],
                (string)$m['session_id'],
                $devId,
                (string)($m['role'] ?? 'bot'),
                (string)($m['text'] ?? ''),
                (string)($m['intent'] ?? ''),
                is_string($m['cards_json'] ?? null) ? $m['cards_json'] : json_encode($m['cards'] ?? []),
                is_string($m['chips_json'] ?? null) ? $m['chips_json'] : json_encode($m['chips'] ?? []),
                !empty($m['is_offline']) ? 1 : 0,
                (string)($m['created_at'] ?? date('c')),
            ]);
            $syncedMessages++;
        }
    }

    // 4. Sync QLinker telemetry events
    $telemetry = is_array($payload['telemetry'] ?? null) ? $payload['telemetry'] : [];
    if (!empty($telemetry)) {
        $tStmt = $qdb->prepare("
            INSERT INTO qlinker_telemetry (
                id, session_id, device_id, device_name, event_type, intent, query_text,
                category, track_id, track_title, track_artist, result_count, played,
                play_latency_ms, is_offline, hour_of_day, weekday, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(id) DO UPDATE SET
                played = MAX(qlinker_telemetry.played, excluded.played),
                play_latency_ms = CASE WHEN excluded.play_latency_ms > 0 THEN excluded.play_latency_ms ELSE qlinker_telemetry.play_latency_ms END
        ");
        foreach ($telemetry as $ev) {
            if (!is_array($ev) || empty($ev['id']) || empty($ev['event_type'])) continue;
            $tStmt->execute([
                (string)$ev['id'],
                (string)($ev['session_id'] ?? ''),
                $devId,
                $devName,
                (string)$ev['event_type'],
                (string)($ev['intent'] ?? ''),
                (string)($ev['query_text'] ?? ''),
                (string)($ev['category'] ?? ''),
                (string)($ev['track_id'] ?? ''),
                (string)($ev['track_title'] ?? ''),
                (string)($ev['track_artist'] ?? ''),
                (int)($ev['result_count'] ?? 0),
                !empty($ev['played']) ? 1 : 0,
                (int)($ev['play_latency_ms'] ?? 0),
                !empty($ev['is_offline']) ? 1 : 0,
                (int)($ev['hour_of_day'] ?? 0),
                (int)($ev['weekday'] ?? 1),
                (string)($ev['created_at'] ?? date('c')),
            ]);
            $syncedTelemetry++;
        }
    }

    // 5. Optional piggybacked mobile app reviews sync
    $syncedReviews = 0;
    $acceptedReviewIds = [];
    $reviews = is_array($payload['reviews'] ?? null) ? $payload['reviews'] : [];
    foreach ($reviews as $rev) {
        if (!is_array($rev)) continue;
        $res = qlinkerSaveAppReview($qdb, $rev, $devId, $devName, 120);
        if (!empty($res['ok']) && !empty($res['id'])) {
            $syncedReviews++;
            $acceptedReviewIds[] = (string)$res['id'];
        }
    }

    require_once __DIR__ . '/smart_recommender.php';
    $smartProfile = srExportCompactProfileForMobile($pdo, $qdb);

    echo json_encode([
        'ok'                  => true,
        'synced_wishlist'     => $syncedWishlist,
        'synced_sessions'     => $syncedSessions,
        'synced_messages'     => $syncedMessages,
        'synced_telemetry'    => $syncedTelemetry,
        'synced_reviews'      => $syncedReviews,
        'accepted_review_ids' => $acceptedReviewIds,
        'server_wishlist'     => qlinkerListWishlist($qdb, 'all'),
        'smart_profile'       => $smartProfile,
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

// ── 4c. MOBILE APP REVIEWS SYNC (OFFLINE-FIRST -> MSPOT BRIDGE) ─────────────────────
if ($action === 'review_sync') {
    header('Content-Type: application/json');
    $qdb = getQLinkerDB();
    $devId = (string)($device['device_id'] ?? '');
    $devName = (string)($device['device_name'] ?? 'MSpot Mobile');

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = $rawBody ? @json_decode($rawBody, true) : [];
        if (!is_array($payload)) {
            $payload = [];
        }

        // Accept either { reviews: [...] } batch or a single review object
        $batch = [];
        if (isset($payload['reviews']) && is_array($payload['reviews'])) {
            $batch = $payload['reviews'];
        } elseif (isset($payload['rating']) || isset($payload['message'])) {
            $batch = [$payload];
        }

        $acceptedIds = [];
        $rejected = [];
        foreach ($batch as $rev) {
            if (!is_array($rev)) continue;
            $res = qlinkerSaveAppReview($qdb, $rev, $devId, $devName, 120);
            if (!empty($res['ok']) && !empty($res['id'])) {
                $acceptedIds[] = (string)$res['id'];
            } else {
                $rejected[] = [
                    'id' => (string)($rev['id'] ?? ''),
                    'code' => (string)($res['code'] ?? 'rejected'),
                    'error' => (string)($res['error'] ?? 'Could not save review'),
                    'retry_after_seconds' => (int)($res['retry_after_seconds'] ?? 0),
                ];
            }
        }

        $summary = qlinkerListAppReviews($qdb, 50);
        echo json_encode([
            'ok' => true,
            'synced_count' => count($acceptedIds),
            'accepted_ids' => $acceptedIds,
            'rejected' => $rejected,
            'total_reviews' => $summary['total'],
            'avg_rating' => $summary['avg_rating'],
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(array_merge(['ok' => true], qlinkerListAppReviews($qdb, 100)), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'wishlist') {
    header('Content-Type: application/json');
    $qdb = getQLinkerDB();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = $rawBody ? @json_decode($rawBody, true) : $_POST;
        if (!is_array($payload)) $payload = [];
        if (empty($payload['source_device'])) {
            $payload['source_device'] = (string)($device['device_name'] ?? 'MSpot Mobile');
        }
        $res = qlinkerUpsertWishlistItem($qdb, $payload);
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

// ── 5. TOKEN-AUTHENTICATED AUDIO STREAM & DOWNLOAD (`action=stream`) ────────────────
if ($action === 'stream') {
    $trackId = trim((string)($_GET['id'] ?? ''));
    if ($trackId === '') {
        http_response_code(400);
        echo 'Missing track ID';
        exit;
    }

    $stmt = $pdo->prepare("SELECT filepath, filename FROM music_tracks WHERE id = ? LIMIT 1");
    $stmt->execute([$trackId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $realPath = ($row && !empty($row['filepath']) && is_file($row['filepath']))
        ? (realpath($row['filepath']) ?: $row['filepath'])
        : false;
    $audioInfo = $realPath ? inspectPlayableAudioFile($realPath, true) : null;
    if (!$row || !$realPath || $audioInfo === null) {
        pruneTrackById($pdo, $trackId);
        http_response_code(404);
        echo 'Audio file not found or unplayable';
        exit;
    }

    $extension = $audioInfo['fmt']['ext'];
    $mime = $audioInfo['fmt']['mime'];
    $fileSize = $audioInfo['size'];

    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    if (!empty($_GET['download'])) {
        $safeName = str_replace('"', '', basename($row['filename'] ?: ($trackId . '.' . $extension)));
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
    }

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
        $chunkSize = 32768;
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
    $chunkSize = 32768;
    while (!feof($fh)) {
        if (connection_aborted()) break;
        $data = fread($fh, $chunkSize);
        if ($data === false || $data === '') break;
        echo $data;
        if (ob_get_level() > 0) @ob_flush();
        flush();
    }
    fclose($fh);
    exit;
}

header('Content-Type: application/json');
http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action: ' . $action]);
