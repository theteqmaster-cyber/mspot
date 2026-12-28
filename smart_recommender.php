<?php
/**
 * smart_recommender.php — Mathematical, Dynamic Multi-Signal Flow Recommender for MSpot.
 *
 * Unlike `Random Song` (uniform random roll), `Recommend Song` computes a dynamic
 * 3-track listening trajectory (#1 Now -> #2 Predicted Next -> #3 Up After That) using:
 *   1. Sub-linear log-compressed Category & Mean-Artist affinity (zero artist-monopoly loops)
 *   2. Chronological `play_events` session Markov transitions (Track->Track, Artist->Artist, Cat->Cat)
 *   3. QLinker behavioral telemetry (recent search token resonance, card_played/queue_add conversion, skip fatigue)
 *   4. Circadian Time-of-Day context (Morning / Afternoon / Evening / Late Night)
 *   5. Temporal listening clusters (`last_played_at` proximity) + vibe/duration similarity
 *   6. Boltzmann (Softmax) temperature sampling with strict cross-artist diversity per flow
 */

function srNormArtistKey(string $artist): string {
    $a = strtolower(trim($artist));
    if ($a === '' || $a === 'local music' || $a === 'unknown' || $a === 'unknown artist' || $a === 'various artists') {
        return '';
    }
    // Strip "- Topic" auto-generated suffixes & featured collaborators so variants collapse cleanly
    $a = (string)preg_replace('/\s*-\s*topic$/i', '', $a);
    $a = (string)preg_replace('/\s*(?:\bfeat\.?|\bft\.?|\bfeaturing|\bwith|\bx\b|\&|,|\/|\|).*/i', '', $a);
    $a = trim((string)preg_replace('/[^a-z0-9\s]+/', ' ', $a));
    $a = trim((string)preg_replace('/\s+/', ' ', $a));
    return $a;
}

function srTimeWindow(int $hour): string {
    if ($hour >= 5 && $hour < 12) return 'morning';
    if ($hour >= 12 && $hour < 17) return 'afternoon';
    if ($hour >= 17 && $hour < 22) return 'evening';
    return 'night';
}

function srTimeWindowLabel(string $window): string {
    switch ($window) {
        case 'morning': return 'Morning';
        case 'afternoon': return 'Afternoon';
        case 'evening': return 'Evening';
        default: return 'Late-Night';
    }
}

function srParseTimestamp(?string $iso): int {
    if (!$iso) return 0;
    $ts = @strtotime($iso);
    return ($ts !== false && $ts > 0) ? (int)$ts : 0;
}

function srExtractVibeTags(string $title, string $artist, string $album): array {
    $hay = strtolower($title . ' ' . $artist . ' ' . $album);
    $keywords = [
        'acoustic', 'unplugged', 'live', 'remix', 'sped', 'slowed', 'reverb',
        'chill', 'lofi', 'piano', 'guitar', 'worship', 'praise', 'hallelujah',
        'love', 'heart', 'night', 'midnight', 'sad', 'party', 'dance', 'club',
        'amapiano', 'sungura', 'zim', 'gospel', 'trap', 'freestyle', 'ballad',
        'official', 'instrumental', 'mix', 'sessions', 'cover',
    ];
    $found = [];
    foreach ($keywords as $kw) {
        if (strpos($hay, $kw) !== false) {
            $found[$kw] = true;
        }
    }
    return $found;
}

/**
 * Boltzmann / Softmax sampler over scored candidate list `[['score' => float, ...], ...]`.
 */
function srSoftmaxSample(array $candidates, float $temperature): ?array {
    if (empty($candidates)) return null;
    if (count($candidates) === 1) return $candidates[0];

    $tau = max(0.15, $temperature);
    $maxScore = -INF;
    foreach ($candidates as $c) {
        if ($c['score'] > $maxScore) $maxScore = $c['score'];
    }

    $weights = [];
    $sum = 0.0;
    foreach ($candidates as $idx => $c) {
        $w = exp(($c['score'] - $maxScore) / $tau);
        $weights[$idx] = $w;
        $sum += $w;
    }

    if ($sum <= 0.0 || !is_finite($sum)) {
        return $candidates[array_rand($candidates)];
    }

    $r = (mt_rand(0, 1000000) / 1000000.0) * $sum;
    $acc = 0.0;
    foreach ($weights as $idx => $w) {
        $acc += $w;
        if ($acc >= $r) {
            return $candidates[$idx];
        }
    }
    return $candidates[array_key_last($candidates)];
}

/**
 * Computes pairwise transition affinity M(u -> v) between anchor track $u and candidate $v.
 * Returns ['score' => float, 'reason' => string].
 */
function srPairwiseTransition(
    array $u,
    array $v,
    array $trackTrans,
    array $artistTrans,
    array $catTransProb,
    array $trackTs,
    array $vibeCache
): array {
    $uId = (string)$u['id'];
    $vId = (string)$v['id'];
    $uArt = $u['_art_key'];
    $vArt = $v['_art_key'];
    $uCat = $u['_cat'];
    $vCat = $v['_cat'];

    $score = 0.0;
    $bestDriver = '';
    $bestDriverVal = 0.0;

    // 1. Direct listening-session Markov transition / co-occurrence from play_events
    $direct = (float)($trackTrans[$uId][$vId] ?? 0.0);
    if ($direct > 0.0) {
        // PMI-like lift dampening so mega-played songs don't dominate every edge
        $vPlays = max(1, (int)($v['play_count'] ?? 0));
        $lift = min(3.2, ($direct * 1.45) / pow($vPlays + 2.0, 0.28));
        $score += $lift;
        if ($lift > $bestDriverVal) {
            $bestDriverVal = $lift;
            $bestDriver = 'Played together in your past sessions';
        }
    }

    // 2. Cross-artist session bridge (e.g., Vance Joy <-> Tom Odell, Kabza <-> Mellow & Sleazy)
    if ($uArt !== '' && $vArt !== '' && $uArt !== $vArt) {
        $artCo = (float)($artistTrans[$uArt][$vArt] ?? 0.0);
        if ($artCo > 0.0) {
            $artLift = min(1.75, log(1.0 + $artCo) * 0.85);
            $score += $artLift;
            if ($artLift > $bestDriverVal) {
                $bestDriverVal = $artLift;
                $bestDriver = 'Artists you frequently pair together';
            }
        }
    }

    // 3. Temporal listening-cluster proximity via `last_played_at` (same mood window <= 45 min)
    $tsU = (int)($trackTs[$uId] ?? 0);
    $tsV = (int)($trackTs[$vId] ?? 0);
    if ($tsU > 0 && $tsV > 0) {
        $diffSec = abs($tsU - $tsV);
        if ($diffSec <= 2700) {
            $prox = 1.15 * exp(-$diffSec / 1200.0);
            $score += $prox;
            if ($prox > $bestDriverVal) {
                $bestDriverVal = $prox;
                $bestDriver = 'From the same listening mood session';
            }
        }
    }

    // 4. Category transition coherence (same genre or high empirical category transition)
    if ($uCat === $vCat) {
        $catSim = 0.95;
        $score += $catSim;
        if ($catSim > $bestDriverVal) {
            $bestDriverVal = $catSim;
            $bestDriver = 'Continues the ' . qlCategoryLabel($vCat) . ' vibe';
        }
    } else {
        $catP = (float)($catTransProb[$uCat][$vCat] ?? 0.0);
        if ($catP > 0.05) {
            $bridge = min(0.85, $catP * 1.45);
            $score += $bridge;
            if ($bridge > $bestDriverVal) {
                $bestDriverVal = $bridge;
                $bestDriver = 'Natural shift into ' . qlCategoryLabel($vCat);
            }
        }
    }

    // 5. Duration pacing similarity (seconds)
    $durU = (int)($u['duration'] ?? 0);
    $durV = (int)($v['duration'] ?? 0);
    if ($durU > 1000) $durU = (int)round($durU / 1000);
    if ($durV > 1000) $durV = (int)round($durV / 1000);
    if ($durU > 30 && $durV > 30) {
        $score += 0.38 * exp(-abs($durU - $durV) / 95.0);
    }

    // 6. Vibe / acoustic keyword overlap (e.g. acoustic/chill/worship/remix/love)
    $vibeU = $vibeCache[$uId] ?? [];
    $vibeV = $vibeCache[$vId] ?? [];
    if (!empty($vibeU) && !empty($vibeV)) {
        $overlap = count(array_intersect_key($vibeU, $vibeV));
        if ($overlap > 0) {
            $vBonus = min(0.65, $overlap * 0.35);
            $score += $vBonus;
            if ($vBonus > $bestDriverVal) {
                $bestDriverVal = $vBonus;
                $bestDriver = 'Matching vibe & pacing';
            }
        }
    }

    // 7. Similar affinity tier (favorite -> favorite or loved -> loved)
    $uFav = (int)($u['is_favorite'] ?? 0);
    $vFav = (int)($v['is_favorite'] ?? 0);
    if ($uFav === 1 && $vFav === 1) {
        $score += 0.35;
    }

    // Slight diversity reward when artist differs cleanly
    if ($uArt !== '' && $vArt !== '' && $uArt !== $vArt) {
        $score += 0.18;
    }

    if ($bestDriver === '') {
        $bestDriver = 'Smooth ' . qlCategoryLabel($vCat) . ' transition';
    }

    return ['score' => $score, 'reason' => $bestDriver];
}

/**
 * Builds the behavioral profile & predicts a dynamic multi-song listening flow (#1 -> #2 -> #3).
 */
function srBuildSmartFlow(
    PDO $pdo,
    PDO $qdb,
    array $excludeIds = [],
    ?string $currentTrackId = null,
    int $chainLength = 3
): array {
    $chainLength = max(1, min(5, $chainLength));
    $nowTs = time();
    $nowHour = (int)date('G', $nowTs);
    $curWindow = srTimeWindow($nowHour);
    $curWindowLabel = srTimeWindowLabel($curWindow);

    // 1. Load full catalog cleanly
    $rows = $pdo->query("
        SELECT id, filepath, filename, title, artist, album, duration, ext, source,
               is_favorite, play_count, last_played_at, updated_at, category
        FROM music_tracks
    ")->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        return ['ok' => false, 'flow' => [], 'window_label' => $curWindowLabel];
    }

    $tracksById = [];
    $trackTs = [];
    $vibeCache = [];
    $catPlays = [];
    $catFavs = [];
    $artistPlaysSum = [];
    $artistSongCount = [];
    $artistFavs = [];

    foreach ($rows as $r) {
        $id = (string)$r['id'];
        $cat = strtolower(trim((string)($r['category'] ?? 'other'))) ?: 'other';
        $artKey = srNormArtistKey((string)($r['artist'] ?? ''));
        $plays = max(0, (int)($r['play_count'] ?? 0));
        $fav = ((int)($r['is_favorite'] ?? 0) === 1) ? 1 : 0;

        $r['_cat'] = $cat;
        $r['_art_key'] = $artKey;
        $tracksById[$id] = $r;

        $ts = srParseTimestamp($r['last_played_at'] ?? null);
        if ($ts > 0) $trackTs[$id] = $ts;

        $vibeCache[$id] = srExtractVibeTags(
            (string)($r['title'] ?? ''),
            (string)($r['artist'] ?? ''),
            (string)($r['album'] ?? '')
        );

        $catPlays[$cat] = ($catPlays[$cat] ?? 0) + $plays;
        $catFavs[$cat] = ($catFavs[$cat] ?? 0) + $fav;

        if ($artKey !== '') {
            $artistPlaysSum[$artKey] = ($artistPlaysSum[$artKey] ?? 0) + $plays;
            $artistSongCount[$artKey] = ($artistSongCount[$artKey] ?? 0) + 1;
            $artistFavs[$artKey] = ($artistFavs[$artKey] ?? 0) + $fav;
        }
    }

    // 2. Mine chronological `play_events` for Markov transitions & Circadian Window affinity
    $trackTrans = [];
    $artistTrans = [];
    $catTransCounts = [];
    $catWindowPlays = [];
    $recentPlayedAt = [];

    try {
        $evRows = $pdo->query("
            SELECT track_id, artist, surface, played_at
            FROM play_events
            ORDER BY played_at ASC
            LIMIT 1200
        ")->fetchAll(PDO::FETCH_ASSOC);

        $sessionBuf = []; // sliding window of last 4 events within 35 minutes
        foreach ($evRows as $ev) {
            $tid = (string)($ev['track_id'] ?? '');
            if ($tid === '' || !isset($tracksById[$tid])) continue;
            $ts = srParseTimestamp($ev['played_at'] ?? null);
            $tr = $tracksById[$tid];
            $cat = $tr['_cat'];
            $artKey = $tr['_art_key'];

            if ($ts > 0) {
                if (!isset($recentPlayedAt[$tid]) || $ts > $recentPlayedAt[$tid]) {
                    $recentPlayedAt[$tid] = $ts;
                }
                $evWin = srTimeWindow((int)date('G', $ts));
                if ($evWin === $curWindow) {
                    $catWindowPlays[$cat] = ($catWindowPlays[$cat] ?? 0) + 1;
                }
            }

            // Expire events older than 35 minutes from session sliding window
            $nextBuf = [];
            foreach ($sessionBuf as $prev) {
                if ($ts > 0 && $prev['ts'] > 0 && ($ts - $prev['ts']) > 2100) continue;
                $nextBuf[] = $prev;
            }
            $sessionBuf = array_slice($nextBuf, -3);

            $bufCount = count($sessionBuf);
            for ($i = 0; $i < $bufCount; $i++) {
                $prev = $sessionBuf[$i];
                $dist = $bufCount - $i; // 1 = immediate next, 2 = two steps, 3 = three steps
                $w = ($dist === 1) ? 1.0 : (($dist === 2) ? 0.55 : 0.30);
                $pId = $prev['id'];
                if ($pId === $tid) continue;

                // Forward transition + symmetric co-occurrence
                $trackTrans[$pId][$tid] = ($trackTrans[$pId][$tid] ?? 0.0) + $w;
                $trackTrans[$tid][$pId] = ($trackTrans[$tid][$pId] ?? 0.0) + ($w * 0.42);

                $pArt = $prev['art'];
                if ($pArt !== '' && $artKey !== '' && $pArt !== $artKey) {
                    $artistTrans[$pArt][$artKey] = ($artistTrans[$pArt][$artKey] ?? 0.0) + $w;
                    $artistTrans[$artKey][$pArt] = ($artistTrans[$artKey][$pArt] ?? 0.0) + ($w * 0.6);
                }

                $pCat = $prev['cat'];
                $catTransCounts[$pCat][$cat] = ($catTransCounts[$pCat][$cat] ?? 0.0) + $w;
            }

            $sessionBuf[] = ['id' => $tid, 'art' => $artKey, 'cat' => $cat, 'ts' => $ts];
        }
    } catch (Throwable $e) {}

    // Normalize Category->Category transition probabilities
    $catTransProb = [];
    foreach ($catTransCounts as $fromCat => $targets) {
        $sum = array_sum($targets);
        if ($sum <= 0) continue;
        foreach ($targets as $toCat => $val) {
            $catTransProb[$fromCat][$toCat] = $val / $sum;
        }
    }

    // 3. Mine QLinker Telemetry (`qlinker_telemetry`): searches, played/queued boosts, skip fatigue
    $qlCatEngage = [];
    $qlTrackBoost = [];
    $qlArtistBoost = [];
    $qlTrackIgnored = [];
    $searchTokens = []; // token => decayed weight
    $stopWords = [
        'the', 'and', 'for', 'you', 'your', 'song', 'songs', 'music', 'official',
        'video', 'audio', 'play', 'random', 'recommend', 'wish', 'wishlist',
        'know', 'way', 'like', 'all', 'one', 'man', 'day', 'not', 'with', 'from',
        'this', 'that', 'what', 'have', 'been', 'will', 'can', 'dont', 'want',
        'need', 'time', 'make', 'come', 'just', 'out', 'now', 'get', 'new', 'how',
    ];

    try {
        $telRows = $qdb->query("
            SELECT event_type, intent, query_text, category, track_id, track_artist, played, hour_of_day, created_at
            FROM qlinker_telemetry
            ORDER BY created_at DESC
            LIMIT 600
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($telRows as $tel) {
            $evType = (string)($tel['event_type'] ?? '');
            $intent = (string)($tel['intent'] ?? '');
            $tid = (string)($tel['track_id'] ?? '');
            $cat = strtolower(trim((string)($tel['category'] ?? '')));
            $artKey = srNormArtistKey((string)($tel['track_artist'] ?? ''));
            $ts = srParseTimestamp($tel['created_at'] ?? null);
            $ageDays = $ts > 0 ? max(0.0, ($nowTs - $ts) / 86400.0) : 7.0;
            $decay = exp(-$ageDays / 21.0);

            if ($evType === 'card_played' || $evType === 'queue_add') {
                $w = ($evType === 'card_played' ? 1.5 : 1.15) * $decay;
                if ($cat !== '') $qlCatEngage[$cat] = ($qlCatEngage[$cat] ?? 0.0) + $w;
                if ($tid !== '') $qlTrackBoost[$tid] = ($qlTrackBoost[$tid] ?? 0.0) + $w;
                if ($artKey !== '') $qlArtistBoost[$artKey] = ($qlArtistBoost[$artKey] ?? 0.0) + $w;

                $evHr = (int)($tel['hour_of_day'] ?? -1);
                if ($evHr >= 0 && srTimeWindow($evHr) === $curWindow && $cat !== '') {
                    $catWindowPlays[$cat] = ($catWindowPlays[$cat] ?? 0) + 1;
                }
            } elseif ($evType === 'card_shown' && (int)($tel['played'] ?? 0) === 0 && $tid !== '' && $ageDays <= 14.0) {
                $qlTrackIgnored[$tid] = ($qlTrackIgnored[$tid] ?? 0) + 1;
            } elseif ($evType === 'query' && $intent === 'search') {
                $qText = strtolower(trim((string)($tel['query_text'] ?? '')));
                if ($qText !== '' && $ageDays <= 30.0) {
                    $toks = preg_split('/[\s\-_,.\'\/]+/', $qText) ?: [];
                    $sDecay = exp(-$ageDays / 14.0);
                    foreach ($toks as $tok) {
                        if (strlen($tok) < 3 || in_array($tok, $stopWords, true)) continue;
                        $searchTokens[$tok] = min(3.0, ($searchTokens[$tok] ?? 0.0) + $sDecay);
                    }
                }
            }
        }
    } catch (Throwable $e) {}

    // 4. Compute Normalized Category Affinity C^(c) in [0, 1]
    $rawCatScore = [];
    $maxCatScore = 0.001;
    foreach (MSPOT_CATEGORIES as $c) {
        $val = log(1.0 + ($catPlays[$c] ?? 0))
            + 1.45 * log(1.0 + ($catFavs[$c] ?? 0))
            + 1.85 * log(1.0 + ($qlCatEngage[$c] ?? 0.0))
            + 1.35 * log(1.0 + ($catWindowPlays[$c] ?? 0));
        $rawCatScore[$c] = $val;
        if ($val > $maxCatScore) $maxCatScore = $val;
    }
    $catNorm = [];
    foreach ($rawCatScore as $c => $v) {
        $catNorm[$c] = $v / $maxCatScore;
    }
    arsort($catNorm);
    $top3Cats = array_slice(array_keys($catNorm), 0, 3);

    // 5. Compute Sub-Linear Mean-Adjusted Artist Affinity A^(a) in [0, 1]
    // Using MEAN plays per track (not sum!) mathematically prevents high-track-count artists from monopolizing.
    $rawArtistScore = [];
    $maxArtistScore = 0.001;
    foreach ($artistSongCount as $artKey => $songCnt) {
        $meanPlays = ($artistPlaysSum[$artKey] ?? 0) / max(1, $songCnt);
        $favRate = ($artistFavs[$artKey] ?? 0) / max(1, $songCnt);
        $qlBoost = min(4.0, (float)($qlArtistBoost[$artKey] ?? 0.0));
        $val = log(1.0 + $meanPlays * 1.4 + $favRate * 3.0 + $qlBoost * 0.9);
        $rawArtistScore[$artKey] = $val;
        if ($val > $maxArtistScore) $maxArtistScore = $val;
    }
    $artistNorm = [];
    foreach ($rawArtistScore as $artKey => $v) {
        $artistNorm[$artKey] = $v / $maxArtistScore;
    }

    // Track recently suggested artists from $excludeIds so consecutive "Another Pick" clicks stay diverse
    $recentSuggestedArtistCounts = [];
    $excludeSet = [];
    foreach ($excludeIds as $eid) {
        $excludeSet[(string)$eid] = true;
        if (isset($tracksById[$eid])) {
            $ak = $tracksById[$eid]['_art_key'];
            if ($ak !== '') {
                $recentSuggestedArtistCounts[$ak] = ($recentSuggestedArtistCounts[$ak] ?? 0) + 1;
            }
        }
    }
    if ($currentTrackId && isset($tracksById[$currentTrackId])) {
        $excludeSet[$currentTrackId] = true;
    }

    $currentAnchor = ($currentTrackId && isset($tracksById[$currentTrackId])) ? $tracksById[$currentTrackId] : null;
    $topSearchTokens = $searchTokens;
    arsort($topSearchTokens);
    $topSearchTokens = array_slice($topSearchTokens, 0, 18, true);

    // 6. Score EVERY candidate track for Pick #1 using multi-signal utility U1(t)
    $u1Scores = [];
    $u1Reasons = [];
    $rankedU1 = [];

    foreach ($tracksById as $id => $tr) {
        if (isset($excludeSet[$id])) continue;

        $cat = $tr['_cat'];
        $artKey = $tr['_art_key'];
        $plays = max(0, (int)($tr['play_count'] ?? 0));
        $fav = ((int)($tr['is_favorite'] ?? 0) === 1);

        $catSignal = 2.15 * ($catNorm[$cat] ?? 0.15);
        $artSignal = 1.25 * ($artKey !== '' ? ($artistNorm[$artKey] ?? 0.0) : 0.15);

        // Circadian time-of-day match
        $winHits = (int)($catWindowPlays[$cat] ?? 0);
        $timeSignal = $winHits > 0 ? min(1.5, 0.55 * log(1.0 + $winHits)) : 0.0;

        // Engagement sweet spot (favs + loved tracks + unplayed gems in top genres)
        $engageSignal = 0.0;
        if ($fav) $engageSignal += 1.05;
        if ($plays >= 1 && $plays <= 15) {
            $engageSignal += 0.85 * (log(1.0 + $plays) / log(16.0));
        } elseif ($plays > 15 && $plays <= 35) {
            $engageSignal += 0.55;
        } elseif ($plays > 35) {
            // Soft cap so mega-played songs don't repeat endlessly
            $engageSignal += 0.20;
        } elseif (in_array($cat, $top3Cats, true)) {
            // Hidden gem boost for unplayed tracks in user's top categories
            $engageSignal += 0.68;
        }

        // QLinker direct engagement boost
        $qlSignal = min(1.4, (float)($qlTrackBoost[$id] ?? 0.0) * 0.55);

        // QLinker Search Intent Resonance (whole-word matching so "way" never falsely matches "Galway")
        $searchSignal = 0.0;
        if (!empty($topSearchTokens)) {
            $hayWords = array_flip(preg_split('/[^a-z0-9]+/', strtolower((string)$tr['title'] . ' ' . (string)$tr['artist'] . ' ' . $cat)) ?: []);
            foreach ($topSearchTokens as $tok => $tw) {
                if (isset($hayWords[$tok])) {
                    $searchSignal += 0.95 * $tw;
                }
            }
            $searchSignal = min(2.0, $searchSignal);
        }

        // Flow continuity from currently playing song (if one is playing!)
        $anchorSignal = 0.0;
        $anchorReason = '';
        if ($currentAnchor !== null && ($artKey === '' || $artKey !== $currentAnchor['_art_key'])) {
            $trans = srPairwiseTransition($currentAnchor, $tr, $trackTrans, $artistTrans, $catTransProb, $trackTs, $vibeCache);
            $anchorSignal = min(2.6, $trans['score'] * 0.95);
            if ($anchorSignal >= 1.0) {
                $anchorReason = $trans['reason'];
            }
        }

        // Recency & Skip Fatigue Penalties
        $penalty = 0.0;
        $lastTs = max((int)($trackTs[$id] ?? 0), (int)($recentPlayedAt[$id] ?? 0));
        if ($lastTs > 0) {
            $ageSec = max(0, $nowTs - $lastTs);
            if ($ageSec < 7200) {
                $penalty += 3.8; // Played within last 2 hours
            } elseif ($ageSec < 86400) {
                $penalty += 1.1; // Played within last 24 hours
            }
        }
        $ignored = (int)($qlTrackIgnored[$id] ?? 0);
        if ($ignored >= 2) {
            $penalty += min(3.6, 0.95 * ($ignored - 1));
        }
        if ($artKey !== '' && isset($recentSuggestedArtistCounts[$artKey])) {
            // Strong anti-monopoly cooldown if this artist was already recommended recently in this session
            $penalty += 2.6 * $recentSuggestedArtistCounts[$artKey];
        }

        // Small calibrated stochasticity so top-tier songs stay fluid
        $jitter = (mt_rand(0, 1000) / 1000.0) * 0.45;
        $u1 = $catSignal + $artSignal + $timeSignal + $engageSignal + $qlSignal + $searchSignal + $anchorSignal - $penalty + $jitter;

        // Pick clearest human reason for Pick #1
        $reason = '';
        if ($anchorReason !== '' && $anchorSignal >= 1.25) {
            $reason = $anchorReason;
        } elseif ($searchSignal >= 0.85) {
            $reason = 'Matches your recent QLinker searches';
        } elseif ($timeSignal >= 0.95 && $catSignal >= 1.5) {
            $reason = "{$curWindowLabel} " . qlCategoryLabel($cat) . ' favorite vibe';
        } elseif ($fav) {
            $reason = 'Loved ' . qlCategoryLabel($cat) . ' pick';
        } elseif ($plays === 0 && in_array($cat, $top3Cats, true)) {
            $reason = 'Unplayed gem in your top ' . qlCategoryLabel($cat) . ' taste';
        } else {
            $reason = 'Fits your ' . qlCategoryLabel($cat) . ' listening profile';
        }

        $u1Scores[$id] = $u1;
        $u1Reasons[$id] = $reason;
        $rankedU1[] = ['id' => $id, 'score' => $u1, 'art' => $artKey];
    }

    if (empty($rankedU1)) {
        return ['ok' => false, 'flow' => [], 'window_label' => $curWindowLabel];
    }

    usort($rankedU1, fn($a, $b) => $b['score'] <=> $a['score']);

    // Enforce HARD ARTIST CAP (max 2 tracks per artist in Top-45 candidate pool)
    $pool1 = [];
    $artCapCount = [];
    foreach ($rankedU1 as $cand) {
        $ak = $cand['art'];
        if ($ak !== '') {
            if (($artCapCount[$ak] ?? 0) >= 2) continue;
            $artCapCount[$ak] = ($artCapCount[$ak] ?? 0) + 1;
        }
        $pool1[] = $cand;
        if (count($pool1) >= 45) break;
    }

    $topU1Score = max(0.5, $pool1[0]['score']);
    $pick1Wrap = srSoftmaxSample($pool1, 0.88);
    if (!$pick1Wrap) {
        return ['ok' => false, 'flow' => [], 'window_label' => $curWindowLabel];
    }

    $flow = [];
    $usedIds = [];
    $usedArtists = [];

    $p1Id = $pick1Wrap['id'];
    $p1Track = $tracksById[$p1Id];
    $usedIds[$p1Id] = true;
    if ($p1Track['_art_key'] !== '') $usedArtists[$p1Track['_art_key']] = true;

    $conf1 = (int)max(79, min(98, round(82 + 15 * ($pick1Wrap['score'] / max(0.1, $topU1Score)))));
    $flow[] = [
        'step'       => 1,
        'role_label' => 'PICK #1',
        'confidence' => $conf1,
        'reason'     => $u1Reasons[$p1Id],
        'track'      => $p1Track,
    ];

    // 7. Chain Step #2 and Step #3 via Conditional Markov + Vibe Transition Math!
    for ($step = 2; $step <= $chainLength; $step++) {
        $prevTrack = $flow[$step - 2]['track'];
        $firstTrack = $flow[0]['track'];

        $stepCands = [];
        foreach ($tracksById as $id => $tr) {
            if (isset($usedIds[$id]) || isset($excludeSet[$id])) continue;
            $ak = $tr['_art_key'];
            // STRICT ARTIST DIVERSITY: never put the same artist twice in the same predicted flow!
            if ($ak !== '' && isset($usedArtists[$ak])) continue;

            $tPrev = srPairwiseTransition($prevTrack, $tr, $trackTrans, $artistTrans, $catTransProb, $trackTs, $vibeCache);
            $transScore = $tPrev['score'];
            $reason = $tPrev['reason'];

            if ($step >= 3) {
                $tFirst = srPairwiseTransition($firstTrack, $tr, $trackTrans, $artistTrans, $catTransProb, $trackTs, $vibeCache);
                $combined = 2.45 * $transScore + 0.95 * $tFirst['score'] + 0.42 * ($u1Scores[$id] ?? 0.0);
            } else {
                $combined = 3.25 * $transScore + 0.50 * ($u1Scores[$id] ?? 0.0);
            }

            $stepCands[] = [
                'id'     => $id,
                'score'  => $combined,
                'art'    => $ak,
                'reason' => $reason,
            ];
        }

        if (empty($stepCands)) break;
        usort($stepCands, fn($a, $b) => $b['score'] <=> $a['score']);

        // Strictly max 1 candidate per artist in top-18 transition pool
        $divPool = [];
        $seenArt = [];
        foreach ($stepCands as $sc) {
            if ($sc['art'] !== '') {
                if (isset($seenArt[$sc['art']])) continue;
                $seenArt[$sc['art']] = true;
            }
            $divPool[] = $sc;
            if (count($divPool) >= 18) break;
        }

        $chosen = srSoftmaxSample($divPool, $step === 2 ? 0.65 : 0.72);
        if (!$chosen) break;

        $cId = $chosen['id'];
        $cTrack = $tracksById[$cId];
        $usedIds[$cId] = true;
        if ($cTrack['_art_key'] !== '') $usedArtists[$cTrack['_art_key']] = true;

        $bestStepScore = max(0.5, $divPool[0]['score']);
        $conf = (int)max(74, min(96, round(77 + 18 * ($chosen['score'] / max(0.1, $bestStepScore)))));
        $flow[] = [
            'step'       => $step,
            'role_label' => $step === 2 ? 'NEXT #2' : 'NEXT #3',
            'confidence' => $conf,
            'reason'     => $chosen['reason'],
            'track'      => $cTrack,
        ];
    }

    return [
        'ok'           => true,
        'window'       => $curWindow,
        'window_label' => $curWindowLabel,
        'top_cats'     => $top3Cats,
        'flow'         => $flow,
    ];
}

/**
 * Exports a compact (~8KB) cross-device transition & taste profile for Mobile offline QLinker sync.
 */
function srExportCompactProfileForMobile(PDO $pdo, PDO $qdb): array {
    $trackCat = [];
    $trackArt = [];
    foreach ($pdo->query("SELECT id, artist, category FROM music_tracks") as $r) {
        $id = (string)$r['id'];
        $trackCat[$id] = strtolower(trim((string)($r['category'] ?? 'other'))) ?: 'other';
        $trackArt[$id] = srNormArtistKey((string)($r['artist'] ?? ''));
    }

    $trackPairs = [];
    $artistPairs = [];
    $catTrans = [];
    $windowCats = ['morning' => [], 'afternoon' => [], 'evening' => [], 'night' => []];

    try {
        $evRows = $pdo->query("
            SELECT track_id, played_at
            FROM play_events
            ORDER BY played_at ASC
            LIMIT 1000
        ")->fetchAll(PDO::FETCH_ASSOC);

        $buf = [];
        foreach ($evRows as $ev) {
            $tid = (string)($ev['track_id'] ?? '');
            if ($tid === '' || !isset($trackCat[$tid])) continue;
            $ts = srParseTimestamp($ev['played_at'] ?? null);
            $cat = $trackCat[$tid];
            $art = $trackArt[$tid];

            if ($ts > 0) {
                $win = srTimeWindow((int)date('G', $ts));
                $windowCats[$win][$cat] = ($windowCats[$win][$cat] ?? 0) + 1;
            }

            $nextBuf = [];
            foreach ($buf as $p) {
                if ($ts > 0 && $p['ts'] > 0 && ($ts - $p['ts']) > 2100) continue;
                $nextBuf[] = $p;
            }
            $buf = array_slice($nextBuf, -2);

            foreach ($buf as $idx => $p) {
                if ($p['id'] === $tid) continue;
                $w = ($idx === count($buf) - 1) ? 1.0 : 0.5;
                $pk = $p['id'] . '|' . $tid;
                $trackPairs[$pk] = ($trackPairs[$pk] ?? 0.0) + $w;
                if ($p['art'] !== '' && $art !== '' && $p['art'] !== $art) {
                    $ak = $p['art'] . '|' . $art;
                    $artistPairs[$ak] = ($artistPairs[$ak] ?? 0.0) + $w;
                }
                $catTrans[$p['cat']][$cat] = ($catTrans[$p['cat']][$cat] ?? 0.0) + $w;
            }
            $buf[] = ['id' => $tid, 'art' => $art, 'cat' => $cat, 'ts' => $ts];
        }
    } catch (Throwable $e) {}

    arsort($trackPairs);
    arsort($artistPairs);

    $topTrackEdges = [];
    foreach (array_slice($trackPairs, 0, 140, true) as $k => $w) {
        [$a, $b] = explode('|', $k, 2);
        $topTrackEdges[] = [$a, $b, round($w, 2)];
    }
    $topArtistEdges = [];
    foreach (array_slice($artistPairs, 0, 100, true) as $k => $w) {
        [$a, $b] = explode('|', $k, 2);
        $topArtistEdges[] = [$a, $b, round($w, 2)];
    }

    $catTransProb = [];
    foreach ($catTrans as $from => $targets) {
        $sum = array_sum($targets);
        if ($sum <= 0) continue;
        foreach ($targets as $to => $val) {
            $catTransProb[$from][$to] = round($val / $sum, 3);
        }
    }

    return [
        'generated_at' => date('c'),
        'window_cats'  => $windowCats,
        'cat_trans'    => $catTransProb,
        'track_edges'  => $topTrackEdges,
        'artist_edges' => $topArtistEdges,
    ];
}
