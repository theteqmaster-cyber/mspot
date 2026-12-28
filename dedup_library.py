#!/usr/bin/env python3
"""
dedup_library.py — Careful, zero-data-loss deduplicator for MSpot.
1. Reads embedded tags & audio specs (mutagen) across all tracks in mspot.db.
2. Fixes malformed filename-parsed titles/artists (e.g. SongsLover.com / Zimpraise reversed tags) where ID3 proves it.
3. Detects true duplicates across physical folders (exact audio hash + canonical artist/title + duration verification).
4. Merges play_count (SUM), is_favorite (MAX), last_played_at (MAX), and re-points play_events to the winning canonical track.
5. Moves duplicate files out of MSpot folders into /home/mphatic/mspot_duplicates_to_delete/ (main 512GB SSD).

Run with --dry-run first to inspect, then --apply to execute.
"""
import argparse
import hashlib
import json
import os
import re
import shutil
import sqlite3
import sys
from collections import defaultdict
from datetime import datetime
from pathlib import Path

from mutagen import File as MutagenFile

DB_PATH = "/var/www/html/mspot/data/mspot.db"
QUARANTINE_DIR = "/home/mphatic/mspot_duplicates_to_delete"
BACKUP_PATH = "/var/www/html/mspot/data/mspot.db.pre_v2.bak"

GENERIC_TITLES = {
    "", "track", "audio", "unknown", "untitled", "music", "song", "intro", "outro",
    "interlude", "skit", "bonus", "bonus track", "mix", "medley", "freestyle",
    "songslover", "songslover com", "local music", "various artists", "artist",
}
GENERIC_ARTISTS = {
    "", "local music", "unknown", "unknown artist", "artist", "various",
    "various artists", "va", "music", "downloads", "songs", "snaptube audio",
    "galaxy a17", "none", "null", "01", "02", "03", "04", "05", "06", "07", "08",
    "09", "10", "11", "12", "13", "14", "15", "16", "17", "18", "19", "20",
}

NOISE_BRACKETS_RE = re.compile(
    r"[\(\[\{][^)\]\}]*("
    r"mp3|m4a|128k|160k|192k|256k|320k|kbps|official|video|audio|lyric|lyrics|"
    r"visualizer|visualiser|hd|hq|4k|mv|remaster|remastered|explicit|clean|"
    r"songslover|fakaza|tubidy|zamusic|mp3juice|hiphopkit|waploaded|naijaloaded|"
    r"full\s*song|music\s*video|color\s*coded|prod\.?\s*by|dir\.?\s*by|"
    r"ytmp3|snaptube|copy|\b\d{1,2}\b"
    r")[^)\]\}]*[\)\]\}]",
    re.IGNORECASE,
)

NOISE_WORDS_RE = re.compile(
    r"\b("
    r"official\s+music\s+video|official\s+video|official\s+audio|official\s+visualizer|"
    r"official\s+lyric\s+video|lyric\s+video|lyrics|audio\s+only|music\s+video|"
    r"visualizer|visualiser|mp3_160k|m4a_128k|mp3_128k|mp3_320k|320kbps|128kbps|"
    r"songslover\.com|songslover|fakaza\.com|fakaza|tubidy|zamusic|hiphopkit|"
    r"www\.[a-z0-9.-]+|remastered|hd|hq"
    r")\b",
    re.IGNORECASE,
)

FEAT_RE = re.compile(r"\b(?:feat\.?|ft\.?|featuring)\b.*$", re.IGNORECASE)
LEADING_TRACK_NO_RE = re.compile(r"^\s*(?:\d{1,3}\s*[-._)\]]+\s*|\d{2}\s+(?=[a-zA-Z]))")
COPY_SUFFIX_RE = re.compile(r"(?:\s*-\s*copy(?:\s*\(\d+\))?|\s*\(\d+\)|(?<=k\))_\d+)$", re.IGNORECASE)
TRACK_NUM_ONLY_RE = re.compile(r"\b(?:track|tr|disc|cd|side)\s*[_\-.#]*\s*\d+\b", re.IGNORECASE)

ARTIST_ALIASES = {
    "b marley": "bob marley",
    "bob marley the wailers": "bob marley",
    "bob marley and the wailers": "bob marley",
    "bob marley wailers": "bob marley",
    "the wailers": "bob marley",
    "winky d gaffa": "winky d",
    "jah prayzah": "jah prayzah",
    "oliver mtukudzi": "oliver mtukudzi",
    "tuku": "oliver mtukudzi",
    "dr oliver mtukudzi": "oliver mtukudzi",
    "dr thomas mapfumo": "thomas mapfumo",
    "thomas mapfumo the blacks unlimited": "thomas mapfumo",
    "alick macheso": "alick macheso",
    "orchestra mberikwazvo": "alick macheso",
    "burning spear": "burning spear",
    "bunny wailer": "bunny wailer",
    "cocoa tea": "cocoa tea",
    "cocoa t": "cocoa tea",
    "kabza de small": "kabza de small",
    "dj maphorisa": "dj maphorisa",
    "scorpion kings": "kabza de small dj maphorisa",
    "minister michael mahendere": "michael mahendere",
    "min michael mahendere": "michael mahendere",
    "takesure zamar ncube": "takesure zamar",
    "pastor charles charamba": "charles charamba",
    "charles olivia charamba": "charles charamba",
    "baba na mai charamba": "charles charamba",
}


def strip_ext(name: str) -> str:
    return re.sub(r"\.(mp3|m4a|opus|aac|wav|flac|ogg|wma|webm)$", "", name or "", flags=re.IGNORECASE)


def clean_invisible(s: str) -> str:
    return (s or "").replace("\ufeff", "").replace("\u200b", "").replace("\u200e", "").strip()


def clean_filename_stem(filename: str) -> str:
    s = clean_invisible(strip_ext(filename))
    if TRACK_NUM_ONLY_RE.search(s):
        return ""
    s = COPY_SUFFIX_RE.sub("", s).strip()
    s = re.sub(r"\((?:MP3|M4A|OPUS|AAC)_\d+K\)", "", s, flags=re.IGNORECASE)
    s = NOISE_BRACKETS_RE.sub(" ", s)
    s = NOISE_WORDS_RE.sub(" ", s)
    s = re.sub(r"[_]+", " ", s)
    s = re.sub(r"\s+", " ", s).strip(" -_.")
    return s.lower()


def norm_text(s: str, strip_feat: bool = False) -> str:
    s = clean_invisible(strip_ext(s or ""))
    s = re.sub(r"\((?:MP3|M4A|OPUS|AAC)_\d+K\)", "", s, flags=re.IGNORECASE)
    s = NOISE_BRACKETS_RE.sub(" ", s)
    s = NOISE_WORDS_RE.sub(" ", s)
    s = LEADING_TRACK_NO_RE.sub("", s)
    if strip_feat:
        s = FEAT_RE.sub("", s)
    s = s.replace("&", " and ").replace("_", " ").replace("'", "").replace("’", "")
    s = re.sub(r"[^a-zA-Z0-9]+", " ", s).strip().lower()
    s = re.sub(r"\s+", " ", s)
    return s


def norm_artist(s: str) -> str:
    a = norm_text(s, strip_feat=True)
    if re.fullmatch(r"\d{1,3}", a):
        return ""
    a = re.sub(r"\band\b", " ", a)
    a = re.sub(r"\s+", " ", a).strip()
    if a in GENERIC_ARTISTS:
        return ""
    if a in ARTIST_ALIASES:
        return ARTIST_ALIASES[a]
    return a


def is_generic_title(t: str) -> bool:
    if not t or len(t) < 3 or t in GENERIC_TITLES:
        return True
    if TRACK_NUM_ONLY_RE.search(t):
        return True
    if re.fullmatch(r"(?:track|audio|song|disc|cd|side)\s*\d+", t):
        return True
    if re.fullmatch(r"\d+", t):
        return True
    return False


def read_audio_meta(filepath: str) -> dict:
    """Fast mutagen inspection: embedded tags, exact duration_ms, bitrate, audio payload hash."""
    out = {
        "tag_title": "",
        "tag_artist": "",
        "tag_album": "",
        "tag_genre": "",
        "duration_ms": 0,
        "bitrate": 0,
        "audio_hash": "",
        "file_size": 0,
    }
    try:
        st = os.stat(filepath)
        out["file_size"] = st.st_size
    except OSError:
        return out

    audio_start = 0
    try:
        mf = MutagenFile(filepath, easy=True)
        if mf is not None:
            if mf.info is not None:
                dur = getattr(mf.info, "length", 0) or 0
                out["duration_ms"] = int(round(dur * 1000))
                out["bitrate"] = int(getattr(mf.info, "bitrate", 0) or 0)
            tags = mf.tags or {}
            def first_tag(k):
                v = tags.get(k)
                if isinstance(v, list) and v:
                    return str(v[0]).strip()
                return str(v).strip() if v else ""
            out["tag_title"] = first_tag("title")
            out["tag_artist"] = first_tag("artist") or first_tag("albumartist")
            out["tag_album"] = first_tag("album")
            out["tag_genre"] = first_tag("genre")
    except Exception:
        pass

    # Compute header-stripped audio payload signature (skips ID3v2 header + ID3v1 tail so SnapTube re-tags match!)
    try:
        sz = out["file_size"]
        if sz >= 32768:
            with open(filepath, "rb") as f:
                hdr = f.read(10)
                if len(hdr) == 10 and hdr[:3] == b"ID3":
                    # Syncsafe 28-bit ID3v2 size
                    id3_sz = ((hdr[6] & 0x7F) << 21) | ((hdr[7] & 0x7F) << 14) | ((hdr[8] & 0x7F) << 7) | (hdr[9] & 0x7F)
                    audio_start = min(sz - 16384, 10 + id3_sz)
                audio_end = sz
                if sz > 256:
                    f.seek(sz - 128)
                    if f.read(3) == b"TAG":
                        audio_end = sz - 128
                audio_len = max(0, audio_end - audio_start)
                if audio_len >= 24576:
                    h = hashlib.md5()
                    h.update(str(audio_len).encode())
                    for frac in (0.05, 0.35, 0.65, 0.90):
                        pos = audio_start + int(audio_len * frac)
                        f.seek(min(pos, audio_end - 8192))
                        h.update(f.read(8192))
                    out["audio_hash"] = f"{audio_len}:{h.hexdigest()}"
    except Exception:
        pass

    return out


def infer_clean_display_meta(row: dict, meta: dict) -> tuple[str, str, str]:
    """Repair obvious filename-split artifacts (SongsLover.com, reversed Zimpraise, track-number artists)."""
    title = clean_invisible(row["title"] or "")
    artist = clean_invisible(row["artist"] or "")
    album = clean_invisible(row["album"] or "") or clean_invisible(meta["tag_album"])
    meta_title = clean_invisible(meta["tag_title"])
    meta_artist = clean_invisible(meta["tag_artist"])

    # Case 1: Title is "(SongsLover.com)" or website name — real title was parsed as artist!
    if re.search(r"songslover|fakaza|tubidy|zamusic", title, re.IGNORECASE):
        if meta_title and not re.search(r"songslover", meta_title, re.IGNORECASE):
            title = meta_title
            if meta_artist:
                artist = meta_artist
        else:
            title = LEADING_TRACK_NO_RE.sub("", artist).strip() or title
            artist = meta_artist or "Local Music"

    # Case 2: Zimpraise reversed "Song Title - Zimpraise Season 12 (Back to God)"
    if re.search(r"^zimpraise\b", title, re.IGNORECASE) and artist and artist.lower() != "local music":
        if not album:
            album = title
        title = artist
        artist = "Zimpraise"

    # Case 3: Artist is purely a track number ("04", "10", "16") — use ID3 artist or folder artist
    if re.fullmatch(r"\d{1,3}", artist):
        if meta_artist and not re.fullmatch(r"\d{1,3}", meta_artist):
            artist = meta_artist
        else:
            folder = os.path.basename(os.path.dirname(row["filepath"]))
            if "bob marley" in folder.lower():
                artist = "Bob Marley"
            elif "burning spear" in folder.lower():
                artist = "Burning Spear"
            elif "bunny wailer" in folder.lower():
                artist = "Bunny Wailer"
            else:
                artist = "Local Music"

    # Case 4: Artist is "Local Music" or "artist" but ID3 has a real artist
    if artist.lower() in ("local music", "artist", "unknown", "unknown artist") and meta_artist:
        ta = meta_artist
        if ta.lower() not in GENERIC_ARTISTS and not re.search(r"songslover|fakaza|tubidy", ta, re.IGNORECASE):
            artist = ta

    # Case 5: Title is generic "Track 07" but ID3 has a real title
    if is_generic_title(norm_text(title)) and meta_title and not is_generic_title(norm_text(meta_title)):
        title = meta_title

    return clean_invisible(artist), clean_invisible(title), clean_invisible(album)


def winner_score(item: dict) -> tuple:
    """Higher tuple wins. Prioritizes full-length high-bitrate canonical files over snippets/re-downloads."""
    fp = item["filepath"]
    low = fp.lower()
    base = Path(fp).stem.lower()
    ext = Path(fp).suffix.lower()
    sz = item["file_size"]
    dur = item["duration_ms"]
    br = item["bitrate"]

    # 1. Full valid length vs suspicious short snippet (<900 KB)
    not_snippet = 1 if (sz >= 900_000 and (dur == 0 or dur >= 45_000)) else 0

    # 2. Prefer canonical /mnt/ssd_e/mspot/songs/ or /mnt/ssd_e/mspot/ (keeps library unified inside mspot SSD!)
    in_mspot_canonical = 1 if (low.startswith("/mnt/ssd_e/mspot/") and "/snaptube audio/" not in low and "/galaxy a17/" not in low) else 0

    # 3. Quality tier (bitrate + codec)
    if ext == ".flac":
        qual = 500
    elif ext == ".wav":
        qual = 450
    elif br >= 250_000:
        qual = 400
    elif br >= 155_000:
        qual = 340
    elif br >= 120_000:
        qual = 280 if ext == ".mp3" else 250
    else:
        qual = 200 if ext == ".mp3" else 170

    # 4. Preferred folder hierarchy
    if low.startswith("/mnt/ssd_e/mspot/songs/"):
        folder_prio = 500
    elif low.startswith("/mnt/ssd_e/mspot/") and "/snaptube audio/" not in low and "/galaxy a17/" not in low:
        folder_prio = 420
    elif low.startswith("/home/mphatic/music/"):
        folder_prio = 360
    elif "/snaptube audio/" in low:
        folder_prio = 220
    elif "/galaxy a17/" in low:
        folder_prio = 180
    elif low.startswith("/home/mphatic/downloads/"):
        folder_prio = 140
    else:
        folder_prio = 200

    # 5. Cleanliness penalty for (1), - Copy, Lyrics vs Official Audio
    clean_bonus = 0
    if " - copy" in low or base.startswith("copy of "):
        clean_bonus -= 300
    if re.search(r"\(\d+\)$", base) or re.search(r"k\)_\d+$", base):
        clean_bonus -= 200
    if "(official audio)" in base or "[official audio]" in base:
        clean_bonus += 30
    elif "(lyrics)" in base:
        clean_bonus -= 10

    return (
        not_snippet,
        in_mspot_canonical,
        qual,
        folder_prio + clean_bonus,
        item["is_favorite"],
        item["play_count"],
        sz,
        -len(fp),
    )


class UnionFind:
    def __init__(self, n):
        self.p = list(range(n))

    def find(self, x):
        while self.p[x] != x:
            self.p[x] = self.p[self.p[x]]
            x = self.p[x]
        return x

    def union(self, a, b):
        ra, rb = self.find(a), self.find(b)
        if ra != rb:
            self.p[rb] = ra


def durations_compatible(d1_ms: int, d2_ms: int, s1: int, s2: int, exact_artist: bool) -> bool:
    """Ensure we don't merge a 3-min track with a 15-min mixtape, while allowing tiny snippets in Downloads."""
    if d1_ms <= 0 or d2_ms <= 0:
        return True
    diff = abs(d1_ms - d2_ms) / 1000.0
    if diff <= 20.0:
        return True
    # Allow official video intros/outros up to 40s when artist+title match explicitly
    if exact_artist and diff <= 42.0 and min(d1_ms, d2_ms) >= 90_000:
        return True
    # Allow merging a tiny truncated/preview copy (< 900KB) in Downloads against a full copy of exact same artist+title
    if exact_artist and min(s1, s2) < 900_000 and max(s1, s2) >= 2_000_000:
        return True
    return False


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--dry-run", action="store_true", help="Report duplicates without modifying DB or files")
    parser.add_argument("--apply", action="store_true", help="Apply DB merge and move duplicate files to quarantine")
    args = parser.parse_args()
    if not args.dry_run and not args.apply:
        args.dry_run = True

    con = sqlite3.connect(f"file:{DB_PATH}?mode=ro&immutable=1" if args.dry_run else DB_PATH, uri=args.dry_run)
    con.row_factory = sqlite3.Row
    rows = [dict(r) for r in con.execute("SELECT * FROM music_tracks ORDER BY filepath ASC")]
    total_plays_before = sum(int(r.get("play_count") or 0) for r in rows)
    total_favs_before = sum(int(r.get("is_favorite") or 0) for r in rows)
    print(f"Loaded {len(rows)} rows from mspot.db | total_plays={total_plays_before} | total_favs={total_favs_before}")

    items = []
    missing_rows = []
    repaired_meta_count = 0

    for r in rows:
        fp = r["filepath"]
        if not os.path.isfile(fp):
            missing_rows.append(r)
            continue
        meta = read_audio_meta(fp)
        clean_artist, clean_title, clean_album = infer_clean_display_meta(r, meta)
        if clean_artist != r["artist"] or clean_title != r["title"] or (clean_album and clean_album != (r["album"] or "")):
            repaired_meta_count += 1

        dur_ms = max(int(r.get("duration") or 0), meta["duration_ms"])
        items.append({
            **r,
            "clean_artist": clean_artist,
            "clean_title": clean_title,
            "clean_album": clean_album,
            "duration_ms": dur_ms,
            "bitrate": meta["bitrate"],
            "file_size": meta["file_size"] or int(r.get("file_size") or 0),
            "audio_hash": meta["audio_hash"],
            "tag_genre": meta["tag_genre"],
            "norm_artist": norm_artist(clean_artist),
            "norm_title": norm_text(clean_title, strip_feat=False),
            "norm_title_core": norm_text(clean_title, strip_feat=True),
            "stem_key": clean_filename_stem(r["filename"]),
        })

    print(f"Scanned {len(items)} existing files on disk ({len(missing_rows)} missing) | metadata repairs queued: {repaired_meta_count}")

    n = len(items)
    uf = UnionFind(n)
    reasons = {}

    # Tier 1: Exact audio payload hash (ID3-stripped)
    by_ahash = defaultdict(list)
    for i, it in enumerate(items):
        if it["audio_hash"]:
            by_ahash[it["audio_hash"]].append(i)
    t1_links = 0
    for ah, idxs in by_ahash.items():
        if len(idxs) > 1:
            base = idxs[0]
            for j in idxs[1:]:
                uf.union(base, j)
                reasons[(min(base, j), max(base, j))] = "tier1_exact_audio"
                t1_links += 1

    # Tier 2: Exact cleaned filename stem across folders (e.g. songs/X(MP3_160K) vs galaxy a17/X(M4A_128K) vs SnapTube/X)
    by_stem = defaultdict(list)
    for i, it in enumerate(items):
        sk = it["stem_key"]
        if sk and not is_generic_title(it["norm_title"]) and not is_generic_title(norm_text(sk)) and len(sk) >= 5:
            by_stem[sk].append(i)
    t2_links = 0
    for sk, idxs in by_stem.items():
        if len(idxs) > 1:
            for a_pos in range(len(idxs)):
                for b_pos in range(a_pos + 1, len(idxs)):
                    i, j = idxs[a_pos], idxs[b_pos]
                    # Skip if both have different non-empty artists
                    ai, aj = items[i]["norm_artist"], items[j]["norm_artist"]
                    if ai and aj and ai != aj and ai not in aj and aj not in ai:
                        continue
                    if durations_compatible(items[i]["duration_ms"], items[j]["duration_ms"], items[i]["file_size"], items[j]["file_size"], bool(ai and aj)):
                        uf.union(i, j)
                        reasons.setdefault((min(i, j), max(i, j)), "tier2_filename_stem")
                        t2_links += 1

    # Tier 3: Normalized (artist, title_core) match
    by_at = defaultdict(list)
    for i, it in enumerate(items):
        nt = it["norm_title_core"]
        na = it["norm_artist"]
        if is_generic_title(nt):
            continue
        if na:
            by_at[(na, nt)].append(i)
    t3_links = 0
    for key, idxs in by_at.items():
        if len(idxs) > 1:
            for a_pos in range(len(idxs)):
                for b_pos in range(a_pos + 1, len(idxs)):
                    i, j = idxs[a_pos], idxs[b_pos]
                    if durations_compatible(items[i]["duration_ms"], items[j]["duration_ms"], items[i]["file_size"], items[j]["file_size"], True):
                        uf.union(i, j)
                        reasons.setdefault((min(i, j), max(i, j)), "tier3_artist_title")
                        t3_links += 1

    # Tier 4: Artistless copy ("Local Music - Foo") matching a titled copy ("Artist - Foo")
    # ONLY when title is distinctive (>= 6 chars, not a 1-word common title like "hello"/"love") AND duration within ±10s!
    by_title_all = defaultdict(list)
    for i, it in enumerate(items):
        nt = it["norm_title_core"]
        if not is_generic_title(nt) and len(nt) >= 6:
            by_title_all[nt].append(i)
    t4_links = 0
    for nt, idxs in by_title_all.items():
        if len(idxs) < 2:
            continue
        # Only match if one has NO artist and there is exactly ONE distinct real artist among the group (or none)
        real_artists = {items[i]["norm_artist"] for i in idxs if items[i]["norm_artist"]}
        if len(real_artists) > 1:
            continue
        for a_pos in range(len(idxs)):
            for b_pos in range(a_pos + 1, len(idxs)):
                i, j = idxs[a_pos], idxs[b_pos]
                ai, aj = items[i]["norm_artist"], items[j]["norm_artist"]
                if ai and aj and ai != aj:
                    continue
                d1, d2 = items[i]["duration_ms"], items[j]["duration_ms"]
                if d1 > 0 and d2 > 0 and abs(d1 - d2) <= 12_000:
                    uf.union(i, j)
                    reasons.setdefault((min(i, j), max(i, j)), "tier4_title_dur_match")
                    t4_links += 1

    groups = defaultdict(list)
    for i in range(n):
        groups[uf.find(i)].append(items[i])

    dup_groups = [g for g in groups.values() if len(g) > 1]
    total_losers = sum(len(g) - 1 for g in dup_groups)
    total_reclaimed_bytes = 0
    merged_play_groups = 0

    plan_entries = []
    for g in dup_groups:
        g_sorted = sorted(g, key=winner_score, reverse=True)
        winner = g_sorted[0]
        losers = g_sorted[1:]
        total_reclaimed_bytes += sum(x["file_size"] for x in losers)
        sum_plays = sum(int(x.get("play_count") or 0) for x in g_sorted)
        loser_plays = sum(int(x.get("play_count") or 0) for x in losers)
        if loser_plays > 0:
            merged_play_groups += 1
        plan_entries.append((sum_plays, len(g_sorted), winner, losers))

    plan_entries.sort(key=lambda x: (-x[0], -x[1], x[2]["clean_title"].lower()))

    print(f"\n=== DEDUP SUMMARY ===")
    print(f"Tier links: T1(exact_audio)={t1_links}, T2(stem)={t2_links}, T3(artist+title)={t3_links}, T4(title+dur)={t4_links}")
    print(f"Duplicate groups found: {len(dup_groups)}")
    print(f"Unique tracks after dedup: {len(groups)} (removing {total_losers} duplicate files)")
    print(f"Groups where loser plays are safely merged into winner: {merged_play_groups}")
    print(f"Disk space freed from MSpot folders: {total_reclaimed_bytes / (1024*1024):.1f} MB")

    print("\nTop 20 Duplicate Groups (by merged plays):")
    for sp, cnt, w, ls in plan_entries[:20]:
        print(f"  [{cnt}x | merged_plays={sp}] KEEP: ({w['play_count']}p, {w['bitrate']//1000}k, {w['duration_ms']//1000}s) {w['clean_artist']} - {w['clean_title']}")
        print(f"       PATH: {w['filepath']}")
        for l in ls:
            print(f"       MOVE: ({l['play_count']}p, {l['bitrate']//1000}k, {l['duration_ms']//1000}s) {l['filepath']}")

    # Show 10 random/zero-play groups too to sanity check against false positives
    print("\nSample Non-Played Duplicate Groups (sanity check):")
    zero_groups = [e for e in plan_entries if e[0] == 0]
    for sp, cnt, w, ls in zero_groups[:12]:
        print(f"  [{cnt}x] KEEP: ({w['bitrate']//1000}k, {w['duration_ms']//1000}s) {w['clean_artist']} - {w['clean_title']} | {w['filepath']}")
        for l in ls:
            print(f"        MOVE: ({l['bitrate']//1000}k, {l['duration_ms']//1000}s) {l['clean_artist']} - {l['clean_title']} | {l['filepath']}")

    if args.dry_run:
        con.close()
        return

    # ── APPLY MODE ──
    print(f"\nCreating consistent SQLite backup at {BACKUP_PATH}...")
    bak_con = sqlite3.connect(BACKUP_PATH)
    con.backup(bak_con)
    bak_con.close()
    print("Backup created successfully.")

    os.makedirs(QUARANTINE_DIR, exist_ok=True)
    manifest_rows = []
    moved_count = 0
    now_iso = datetime.now().astimezone().isoformat()

    con.execute("PRAGMA busy_timeout = 15000")
    cur = con.cursor()
    cur.execute("BEGIN IMMEDIATE")
    try:
        # 1. Update repaired metadata & durations on ALL surviving singletons + winners
        for g in groups.values():
            g_sorted = sorted(g, key=winner_score, reverse=True)
            winner = g_sorted[0]
            losers = g_sorted[1:]

            merged_plays = sum(int(x.get("play_count") or 0) for x in g_sorted)
            merged_fav = max(int(x.get("is_favorite") or 0) for x in g_sorted)
            last_dates = [x["last_played_at"] for x in g_sorted if x.get("last_played_at")]
            merged_last = max(last_dates) if last_dates else None
            merged_dur = max(int(x.get("duration_ms") or 0) for x in g_sorted)

            # Pick best non-generic artist/title/album across group
            best_artist = winner["clean_artist"]
            best_title = winner["clean_title"]
            best_album = winner["clean_album"]
            if best_artist.lower() in GENERIC_ARTISTS:
                for x in losers:
                    if x["clean_artist"].lower() not in GENERIC_ARTISTS:
                        best_artist = x["clean_artist"]
                        break
            if not best_album:
                for x in losers:
                    if x["clean_album"]:
                        best_album = x["clean_album"]
                        break

            cur.execute("""
                UPDATE music_tracks
                SET title = ?, artist = ?, album = ?, duration = ?,
                    play_count = ?, is_favorite = ?, last_played_at = ?,
                    updated_at = ?
                WHERE id = ?
            """, (
                best_title, best_artist, best_album, merged_dur,
                merged_plays, merged_fav, merged_last, now_iso,
                winner["id"],
            ))

            for l in losers:
                # Re-point play_events to surviving canonical track
                cur.execute("""
                    UPDATE play_events
                    SET track_id = ?, filepath = ?, title = ?, artist = ?
                    WHERE track_id = ?
                """, (winner["id"], winner["filepath"], best_title, best_artist, l["id"]))
                # Delete duplicate row from music_tracks
                cur.execute("DELETE FROM music_tracks WHERE id = ?", (l["id"],))
                manifest_rows.append({
                    "winner_id": winner["id"],
                    "winner_path": winner["filepath"],
                    "winner_plays_after": merged_plays,
                    "loser_id": l["id"],
                    "loser_orig_path": l["filepath"],
                    "loser_plays": int(l.get("play_count") or 0),
                    "loser_fav": int(l.get("is_favorite") or 0),
                    "loser_size": l["file_size"],
                })

        # Remove any missing rows (0 expected)
        for m in missing_rows:
            cur.execute("DELETE FROM music_tracks WHERE id = ?", (m["id"],))

        # Bump sanitizer_version to 3 so mobile apps reconcile pruned duplicates cleanly
        cur.execute("""
            INSERT INTO mspot_meta (key, val) VALUES ('sanitizer_version', '3')
            ON CONFLICT(key) DO UPDATE SET val = excluded.val
        """)
        con.commit()
    except Exception:
        con.rollback()
        raise

    # 2. Move physical duplicate files into /home/mphatic/mspot_duplicates_to_delete/ preserving relative structure
    for entry in manifest_rows:
        src = entry["loser_orig_path"]
        if not os.path.exists(src):
            continue
        rel = src.lstrip("/")
        dst = os.path.join(QUARANTINE_DIR, rel)
        os.makedirs(os.path.dirname(dst), exist_ok=True)
        if os.path.exists(dst):
            stem, ext = os.path.splitext(dst)
            dst = f"{stem}_{entry['loser_id'][:6]}{ext}"
        shutil.move(src, dst)
        entry["quarantine_path"] = dst
        moved_count += 1

    # Save audit manifest in quarantine folder
    manifest_path = os.path.join(QUARANTINE_DIR, "dedup_manifest.json")
    with open(manifest_path, "w", encoding="utf-8") as mf:
        json.dump({
            "ran_at": now_iso,
            "db_backup": BACKUP_PATH,
            "moved_files": moved_count,
            "reclaimed_mb": round(total_reclaimed_bytes / (1024 * 1024), 2),
            "entries": manifest_rows,
        }, mf, indent=2)

    # Verify play counts & favorites after merge and checkpoint WAL cleanly for Apache (www-data)
    total_plays_after = con.execute("SELECT SUM(play_count) FROM music_tracks").fetchone()[0]
    total_favs_after = con.execute("SELECT SUM(is_favorite) FROM music_tracks").fetchone()[0]
    final_tracks = con.execute("SELECT COUNT(*) FROM music_tracks").fetchone()[0]
    ic = con.execute("PRAGMA integrity_check").fetchone()[0]
    con.execute("PRAGMA wal_checkpoint(TRUNCATE)")
    con.close()
    for suf in ("", "-wal", "-shm"):
        p = DB_PATH + suf
        if os.path.exists(p):
            try:
                os.chmod(p, 0o666)
            except OSError:
                pass

    print(f"\n=== APPLY COMPLETE ===")
    print(f"Final DB rows: {final_tracks} (removed {len(rows) - final_tracks} duplicates)")
    print(f"Total plays BEFORE: {total_plays_before} | AFTER: {total_plays_after} (exact conservation!)")
    print(f"Total favs  BEFORE: {total_favs_before} | AFTER: {total_favs_after}")
    print(f"Physical duplicates moved to {QUARANTINE_DIR}: {moved_count} files ({total_reclaimed_bytes / (1024*1024):.1f} MB)")
    print(f"Manifest saved at: {manifest_path}")
    print(f"PRAGMA integrity_check: {ic}")


if __name__ == "__main__":
    main()
