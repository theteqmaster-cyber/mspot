<?php
require_once('/var/www/html/ci_guard.php');
// index.php - MSpot • Okum-Powered Offline Music Streamer & Audio Vault
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
    <title>MSpot • Offline Music & Okum Audio Engine</title>
    <link rel="icon" href="data:," />
    <script src="assets/alpine.min.js" defer></script>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            -webkit-tap-highlight-color: transparent;
        }

        :root {
            --bg: #0b0e17;
            --bg-panel: rgba(16, 20, 34, 0.78);
            --surface: rgba(255, 255, 255, 0.05);
            --surface-hover: rgba(99, 102, 241, 0.14);
            --surface2: rgba(255, 255, 255, 0.08);
            --border: rgba(255, 255, 255, 0.09);
            --border-accent: rgba(99, 102, 241, 0.45);
            --accent: #6366f1;
            --accent-pink: #ff007f;
            --accent-cyan: #38bdf8;
            --accent-emerald: #10b981;
            --accent-amber: #f59e0b;
            --accent-gradient: linear-gradient(135deg, #ff007f 0%, #6366f1 100%);
            --text: #f8fafc;
            --text-secondary: #cbd5e1;
            --muted: #94a3b8;
            --sidebar-w: 390px;
            --player-h: 92px;
            --font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }

        html, body {
            height: 100%;
            overflow: hidden;
            background: var(--bg);
            color: var(--text);
            font-family: var(--font-family);
        }

        #app-container {
            display: grid;
            grid-template-rows: 66px 1fr var(--player-h);
            grid-template-columns: var(--sidebar-w) 1fr;
            grid-template-areas:
                "header header"
                "sidebar main"
                "player player";
            height: 100dvh;
            width: 100%;
            overflow: hidden;
            background: radial-gradient(circle at 15% 15%, rgba(99, 102, 241, 0.08), transparent 45%),
                        radial-gradient(circle at 85% 80%, rgba(255, 0, 127, 0.06), transparent 45%),
                        var(--bg);
        }

        /* ── TOP HEADER ─────────────────────────────────────────── */
        .top-header {
            grid-area: header;
            background: rgba(12, 15, 27, 0.85);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            padding: 0 24px;
            gap: 16px;
            z-index: 100;
        }

        .logo-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            white-space: nowrap;
        }

        .logo-badge {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: var(--accent-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
            box-shadow: 0 4px 14px rgba(255, 0, 127, 0.35);
        }

        .logo-text {
            font-size: 1.3rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            color: #ffffff;
        }

        .logo-text span {
            background: var(--accent-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .engine-pill {
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 2px 8px;
            border-radius: 999px;
            background: rgba(16, 185, 129, 0.14);
            color: var(--accent-emerald);
            border: 1px solid rgba(16, 185, 129, 0.32);
        }

        /* Search Bar + Play All Search Button (Okum Parity) */
        .search-group {
            flex: 1;
            max-width: 480px;
            display: flex;
            align-items: center;
            gap: 8px;
            position: relative;
        }

        .search-input-wrap {
            position: relative;
            flex: 1;
            display: flex;
            align-items: center;
        }

        .search-icon {
            position: absolute;
            left: 13px;
            color: var(--muted);
            pointer-events: none;
            display: flex;
        }

        .search-input {
            width: 100%;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border);
            outline: none;
            color: var(--text);
            font-family: inherit;
            font-size: 0.86rem;
            padding: 9px 34px 9px 36px;
            border-radius: 999px;
            transition: all 0.2s ease;
        }

        .search-input:focus {
            background: rgba(255, 255, 255, 0.1);
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
        }

        .search-input::placeholder {
            color: var(--muted);
        }

        .search-clear-btn {
            position: absolute;
            right: 10px;
            background: rgba(255, 255, 255, 0.1);
            border: none;
            color: var(--text-secondary);
            width: 20px;
            height: 20px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
        }

        .search-clear-btn:hover {
            background: rgba(239, 68, 68, 0.35);
            color: #fff;
        }

        .btn-play-all-search {
            background: rgba(99, 102, 241, 0.25);
            border: 1px solid rgba(99, 102, 241, 0.55);
            color: #c7d2fe;
            font-size: 0.76rem;
            font-weight: 700;
            padding: 7px 12px;
            border-radius: 999px;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.18s ease;
        }

        .btn-play-all-search:hover {
            background: var(--accent);
            color: #ffffff;
        }

        .header-right {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .hdr-chip-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text-secondary);
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .hdr-chip-btn:hover {
            background: rgba(255, 255, 255, 0.12);
            color: #ffffff;
            border-color: rgba(255, 255, 255, 0.22);
        }

        .hdr-chip-btn.active-boost {
            background: rgba(56, 189, 248, 0.18);
            border-color: rgba(56, 189, 248, 0.5);
            color: var(--accent-cyan);
        }

        .hdr-chip-btn.active-sleep {
            background: rgba(245, 158, 11, 0.18);
            border-color: rgba(245, 158, 11, 0.5);
            color: var(--accent-amber);
        }

        .up-next-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 11px;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 800;
            background: rgba(245, 158, 11, 0.2);
            color: #fbbf24;
            border: 1px solid rgba(245, 158, 11, 0.45);
            cursor: pointer;
            transition: all 0.18s ease;
        }

        .up-next-badge:hover {
            background: rgba(245, 158, 11, 0.32);
        }

        .up-next-clear-x {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: rgba(0, 0, 0, 0.25);
            font-size: 0.68rem;
        }

        .up-next-clear-x:hover {
            background: rgba(239, 68, 68, 0.8);
            color: #fff;
        }

        /* ── SIDEBAR (OKUM LIBRARY + FILTER CHIPS + PAGINATION) ── */
        .sidebar {
            grid-area: sidebar;
            background: var(--bg-panel);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border-right: 1px solid var(--border);
        }

        .sidebar-top {
            padding: 14px 14px 8px 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }

        .sidebar-title-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .sidebar-title-label {
            font-size: 0.74rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--muted);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .status-pill {
            font-size: 0.68rem;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 6px;
            background: rgba(99, 102, 241, 0.22);
            color: #a5b4fc;
            border: 1px solid rgba(99, 102, 241, 0.4);
        }

        .status-pill.playing {
            background: rgba(16, 185, 129, 0.22);
            color: #34d399;
            border-color: rgba(16, 185, 129, 0.4);
        }

        /* Filter Chips Ribbon */
        .filter-chips-row {
            display: flex;
            align-items: center;
            gap: 6px;
            overflow-x: auto;
            scrollbar-width: none;
            padding-bottom: 2px;
        }

        .filter-chips-row::-webkit-scrollbar {
            display: none;
        }

        .filter-chip {
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 999px;
            color: var(--muted);
            font-size: 0.72rem;
            font-weight: 600;
            padding: 4px 10px;
            cursor: pointer;
            transition: all 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .filter-chip:hover {
            background: rgba(255, 255, 255, 0.1);
            color: var(--text);
        }

        .filter-chip.active {
            background: rgba(99, 102, 241, 0.32);
            border-color: rgba(129, 140, 248, 0.7);
            color: #ffffff;
            font-weight: 700;
        }

        .filter-chip-count {
            font-size: 0.65rem;
            opacity: 0.75;
        }

        /* Track List */
        .sidebar-section {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            padding: 6px 10px;
        }

        .track-list {
            flex: 1;
            overflow-y: auto;
            list-style: none;
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.18) transparent;
        }

        .track-list::-webkit-scrollbar { width: 5px; }
        .track-list::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.18); border-radius: 6px; }

        .track-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 7px 10px;
            border-radius: 10px;
            margin-bottom: 3px;
            cursor: pointer;
            transition: all 0.18s ease;
            user-select: none;
            border: 1px solid transparent;
        }

        .track-item:hover {
            background: var(--surface-hover);
            border-color: rgba(99, 102, 241, 0.3);
        }

        .track-item.active {
            background: linear-gradient(90deg, rgba(99, 102, 241, 0.24), rgba(255, 0, 127, 0.14));
            border-color: rgba(129, 140, 248, 0.55);
        }

        .track-num {
            width: 22px;
            font-size: 0.74rem;
            color: var(--muted);
            text-align: center;
            flex-shrink: 0;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
        }

        .track-icon {
            width: 36px;
            height: 36px;
            border-radius: 7px;
            flex-shrink: 0;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.1);
            background: #1e293b;
        }

        .thumb {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .track-info {
            flex: 1;
            min-width: 0;
            overflow: hidden;
        }

        .track-name {
            font-size: 0.83rem;
            font-weight: 650;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--text);
        }

        .track-item.active .track-name {
            color: #a5b4fc;
            font-weight: 750;
        }

        .track-meta {
            font-size: 0.7rem;
            color: var(--muted);
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .play-count-tag {
            color: var(--accent-cyan);
            font-weight: 600;
        }

        .track-dur {
            font-size: 0.7rem;
            color: #64748b;
            font-family: monospace;
            flex-shrink: 0;
        }

        /* Okum Row Action Buttons (+ Up Next & Heart Favorite) */
        .track-actions {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-shrink: 0;
        }

        .row-btn-queue {
            width: 24px;
            height: 24px;
            border-radius: 6px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: #d1d5db;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s ease;
        }

        .row-btn-queue:hover {
            background: rgba(99, 102, 241, 0.4);
            border-color: var(--accent);
            color: #ffffff;
            transform: scale(1.06);
        }

        .row-btn-fav {
            width: 24px;
            height: 24px;
            border-radius: 6px;
            background: transparent;
            border: none;
            color: #64748b;
            font-size: 0.85rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.15s ease, color 0.15s ease;
        }

        .row-btn-fav:hover {
            color: #ec4899;
            transform: scale(1.15);
        }

        .row-btn-fav.is-fav {
            color: #ec4899;
        }

        /* Sidebar Pagination Footer (Okum QuickWindow Parity) */
        .sidebar-pagination {
            padding: 9px 12px;
            border-top: 1px solid var(--border);
            background: rgba(10, 12, 22, 0.65);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .page-nav-btn {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border);
            color: var(--text);
            font-size: 0.74rem;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 7px;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .page-nav-btn:hover:not(:disabled) {
            background: rgba(99, 102, 241, 0.3);
            border-color: var(--accent);
        }

        .page-nav-btn:disabled {
            opacity: 0.35;
            cursor: not-allowed;
        }

        .page-info-text {
            font-size: 0.73rem;
            color: var(--muted);
            font-weight: 600;
            text-align: center;
            flex: 1;
        }

        .btn-rescan-icon {
            width: 28px;
            height: 28px;
            border-radius: 7px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border);
            color: var(--muted);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .btn-rescan-icon:hover {
            color: var(--accent-cyan);
            border-color: rgba(56, 189, 248, 0.45);
            background: rgba(56, 189, 248, 0.12);
        }

        @keyframes spin360 {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .spinning svg {
            animation: spin360 0.9s linear infinite;
        }

        /* ── MAIN STAGE (HERO + UP NEXT / RECENT DECK) ──────────── */
        .main {
            grid-area: main;
            display: grid;
            grid-template-columns: 1fr 330px;
            grid-template-rows: 1fr;
            grid-template-areas: "hero rightdeck";
            gap: 18px;
            padding: 18px 22px;
            overflow: hidden;
            position: relative;
        }

        .main-bg {
            position: absolute;
            inset: -45px;
            background-size: cover;
            background-position: center;
            filter: blur(45px) saturate(1.4) brightness(0.32);
            z-index: 0;
            transition: background-image 0.5s ease;
            pointer-events: none;
        }

        .main-bg-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(11, 14, 23, 0.55) 0%, rgba(11, 14, 23, 0.88) 100%);
            z-index: 1;
            pointer-events: none;
        }

        .main-hero {
            grid-area: hero;
            position: relative;
            z-index: 10;
            border-radius: 22px;
            background: rgba(14, 17, 28, 0.65);
            border: 1px solid rgba(99, 102, 241, 0.25);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .hero-top-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px 22px 0 22px;
            z-index: 5;
        }

        .hero-source-pill {
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.08);
            color: var(--accent-cyan);
            border: 1px solid rgba(56, 189, 248, 0.3);
        }

        .hero-top-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .hero-icon-pill {
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: var(--text-secondary);
            padding: 5px 11px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.18s ease;
        }

        .hero-icon-pill:hover {
            background: rgba(99, 102, 241, 0.28);
            border-color: var(--accent);
            color: #ffffff;
        }

        .hero-icon-pill.is-fav {
            background: rgba(236, 72, 153, 0.2);
            border-color: rgba(236, 72, 153, 0.5);
            color: #f472b6;
        }

        .now-playing-hero {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 20px 28px 28px 28px;
            position: relative;
        }

        .hero-art-wrap {
            position: relative;
            margin-bottom: 20px;
        }

        .hero-art {
            width: 240px;
            height: 240px;
            border-radius: 18px;
            object-fit: cover;
            box-shadow: 0 25px 55px rgba(0, 0, 0, 0.65), 0 0 35px rgba(99, 102, 241, 0.22);
            border: 1px solid rgba(255, 255, 255, 0.15);
            transition: transform 0.4s cubic-bezier(0.25, 1, 0.5, 1), box-shadow 0.4s ease;
        }

        .hero-art-wrap.playing .hero-art {
            transform: scale(1.04);
            box-shadow: 0 30px 65px rgba(0, 0, 0, 0.75), 0 0 50px rgba(255, 0, 127, 0.3);
        }

        .hero-title {
            font-size: 1.65rem;
            font-weight: 800;
            color: #ffffff;
            margin-bottom: 6px;
            max-width: 560px;
            line-height: 1.2;
            text-shadow: 0 2px 12px rgba(0, 0, 0, 0.5);
        }

        .hero-artist {
            font-size: 1rem;
            color: var(--accent-cyan);
            font-weight: 600;
            margin-bottom: 12px;
        }

        .hero-badges-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .hero-stat-pill {
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: var(--text-secondary);
        }

        /* ── RIGHT DECK: UP NEXT QUEUE & RECENTLY PLAYED ────────── */
        .main-right-deck {
            grid-area: rightdeck;
            position: relative;
            z-index: 10;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border-radius: 22px;
            background: rgba(14, 17, 28, 0.72);
            border: 1px solid var(--border);
            padding: 16px;
        }

        .deck-tabs {
            display: flex;
            gap: 6px;
            background: rgba(255, 255, 255, 0.04);
            padding: 4px;
            border-radius: 11px;
            margin-bottom: 12px;
            border: 1px solid rgba(255, 255, 255, 0.07);
        }

        .deck-tab-btn {
            flex: 1;
            background: transparent;
            border: none;
            color: var(--muted);
            font-size: 0.74rem;
            font-weight: 700;
            padding: 6px 8px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.15s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        .deck-tab-btn.active {
            background: rgba(99, 102, 241, 0.3);
            color: #ffffff;
            border: 1px solid rgba(129, 140, 248, 0.5);
        }

        .deck-sub-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--muted);
            margin-bottom: 8px;
            padding: 0 4px;
        }

        .deck-clear-link {
            background: none;
            border: none;
            color: #f87171;
            font-size: 0.7rem;
            font-weight: 700;
            cursor: pointer;
        }

        .deck-clear-link:hover {
            text-decoration: underline;
        }

        .recent-list {
            flex: 1;
            overflow-y: auto;
            list-style: none;
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.18) transparent;
        }

        .recent-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 7px 8px;
            cursor: pointer;
            border-radius: 10px;
            transition: all 0.18s ease;
            margin-bottom: 4px;
            border: 1px solid transparent;
        }

        .recent-item:hover {
            background: var(--surface-hover);
            border-color: rgba(99, 102, 241, 0.28);
        }

        .recent-num {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: var(--surface2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.68rem;
            color: var(--muted);
            flex-shrink: 0;
            font-weight: 700;
        }

        .recent-art {
            width: 36px;
            height: 36px;
            border-radius: 7px;
            object-fit: cover;
            flex-shrink: 0;
            background: var(--surface);
        }

        .recent-info {
            flex: 1;
            min-width: 0;
        }

        .recent-name {
            font-size: 0.8rem;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--text);
        }

        .recent-sub {
            font-size: 0.68rem;
            color: var(--muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ── BOTTOM PLAYER BAR ──────────────────────────────────── */
        .player-bar {
            grid-area: player;
            background: rgba(12, 15, 27, 0.92);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-top: 1px solid var(--border);
            display: grid;
            grid-template-columns: 1fr 2fr 1fr;
            align-items: center;
            padding: 0 24px;
            gap: 20px;
            z-index: 100;
        }

        .player-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .mini-art {
            width: 56px;
            height: 56px;
            border-radius: 10px;
            object-fit: cover;
            flex-shrink: 0;
            background: var(--surface2);
            border: 1px solid rgba(255, 255, 255, 0.12);
        }

        .mini-info {
            min-width: 0;
            flex: 1;
        }

        .mini-title {
            font-size: 0.9rem;
            font-weight: 700;
            color: var(--text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 2px;
        }

        .mini-sub {
            font-size: 0.74rem;
            color: var(--accent-cyan);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .player-center {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }

        .controls {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .ctrl-btn {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: var(--text-secondary);
            cursor: pointer;
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            transition: all 0.18s ease;
        }

        .ctrl-btn:hover {
            color: #ffffff;
            background: rgba(99, 102, 241, 0.28);
            border-color: var(--accent);
        }

        .ctrl-btn--active {
            color: #ffffff !important;
            background: rgba(99, 102, 241, 0.35) !important;
            border-color: #818cf8 !important;
            box-shadow: 0 0 12px rgba(99, 102, 241, 0.35);
        }

        .play-btn {
            background: var(--accent-gradient);
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #ffffff;
            cursor: pointer;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s cubic-bezier(0.34, 1.56, 0.64, 1);
            box-shadow: 0 4px 18px rgba(255, 0, 127, 0.35);
        }

        .play-btn:hover {
            transform: scale(1.08);
            box-shadow: 0 6px 24px rgba(255, 0, 127, 0.5);
        }

        .progress-row {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            max-width: 580px;
        }

        .time-label {
            font-size: 0.72rem;
            color: var(--muted);
            width: 38px;
            text-align: center;
            flex-shrink: 0;
            font-family: monospace;
        }

        .seek-bar {
            flex: 1;
            -webkit-appearance: none;
            appearance: none;
            height: 6px;
            background: rgba(255, 255, 255, 0.12);
            border-radius: 6px;
            outline: none;
            cursor: pointer;
            overflow: hidden;
        }

        .seek-bar::-webkit-slider-thumb {
            -webkit-appearance: none;
            appearance: none;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #ffffff;
            box-shadow: -400px 0 0 395px var(--accent);
            cursor: pointer;
        }

        .player-right {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
        }

        .vol-bar {
            -webkit-appearance: none;
            appearance: none;
            height: 5px;
            width: 90px;
            background: rgba(255, 255, 255, 0.12);
            border-radius: 6px;
            outline: none;
            cursor: pointer;
            overflow: hidden;
        }

        .vol-bar::-webkit-slider-thumb {
            -webkit-appearance: none;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #ffffff;
            box-shadow: -100px 0 0 95px var(--accent-cyan);
        }

        /* ── OKUM FLOATING MINI PLAYER PILL (DRAGGABLE WIDGET) ──── */
        .floating-mini-pill {
            position: fixed;
            bottom: 24px;
            right: 24px;
            width: 430px;
            max-width: calc(100vw - 24px);
            height: 54px;
            background: linear-gradient(180deg, rgba(24, 28, 48, 0.98) 0%, rgba(14, 17, 30, 0.99) 100%);
            border: 1.5px solid rgba(99, 102, 241, 0.7);
            border-radius: 15px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.75), 0 0 25px rgba(99, 102, 241, 0.25);
            display: flex;
            align-items: center;
            padding: 0 10px;
            gap: 8px;
            z-index: 9999;
            user-select: none;
        }

        .mini-grip {
            cursor: move;
            color: #6b7280;
            display: flex;
            align-items: center;
            padding: 4px 2px;
        }

        .mini-pill-art {
            width: 34px;
            height: 34px;
            border-radius: 7px;
            object-fit: cover;
            border: 1px solid rgba(255, 255, 255, 0.18);
            flex-shrink: 0;
        }

        .mini-pill-text {
            flex: 1;
            min-width: 0;
            cursor: move;
        }

        .mini-pill-title {
            font-size: 0.76rem;
            font-weight: 700;
            color: #ffffff;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .mini-pill-artist {
            font-size: 0.66rem;
            color: var(--accent-cyan);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .mini-pill-btn {
            width: 28px;
            height: 28px;
            border-radius: 7px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #f3f4f6;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: all 0.15s ease;
        }

        .mini-pill-btn:hover {
            background: rgba(99, 102, 241, 0.38);
            border-color: #818cf8;
        }

        .mini-pill-play {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #6366f1, #4f46e5);
            border: 1px solid rgba(165, 180, 252, 0.6);
            color: #ffffff;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        /* Equaliser bars animation */
        @keyframes eq1 { 0%,100%{height:4px} 50%{height:15px} }
        @keyframes eq2 { 0%,100%{height:13px} 40%{height:4px} }
        @keyframes eq3 { 0%,100%{height:7px} 60%{height:15px} }

        .eq {
            display: flex;
            align-items: flex-end;
            justify-content: center;
            gap: 2.5px;
            width: 22px;
            height: 16px;
            flex-shrink: 0;
        }

        .eq span {
            width: 3.5px;
            background: var(--accent-pink);
            border-radius: 2px;
        }

        .eq span:nth-child(1) { animation: eq1 0.8s ease-in-out infinite; }
        .eq span:nth-child(2) { animation: eq2 0.65s ease-in-out infinite; }
        .eq span:nth-child(3) { animation: eq3 0.95s ease-in-out infinite; }
        .eq.paused span { animation-play-state: paused; height: 4px; }

        /* Empty state */
        .empty-state {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            flex: 1;
            gap: 12px;
            color: var(--muted);
            padding: 24px;
            text-align: center;
        }

        /* Toast notification */
        .mspot-toast {
            position: fixed;
            top: 78px;
            right: 24px;
            background: rgba(15, 23, 42, 0.95);
            border: 1px solid rgba(99, 102, 241, 0.5);
            color: #ffffff;
            padding: 9px 16px;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 600;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            z-index: 9999;
        }

        /* ── MOBILE RESPONSIVENESS ────────────────────────────────── */
        .mobile-tabs {
            grid-area: tabs;
            display: none;
            background: rgba(12, 15, 27, 0.95);
            border-top: 1px solid var(--border);
            justify-content: space-around;
            align-items: center;
            z-index: 100;
        }

        .mobile-tab-btn {
            flex: 1;
            background: none;
            border: none;
            color: var(--muted);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
            padding: 7px 0;
            font-size: 0.68rem;
            font-weight: 700;
            cursor: pointer;
        }

        .mobile-tab-btn.active {
            color: #ffffff;
        }

        @media (max-width: 900px) {
            #app-container {
                grid-template-columns: 1fr !important;
                grid-template-rows: 58px 1fr 72px 56px;
                grid-template-areas:
                    "header"
                    "main-view"
                    "player"
                    "tabs";
            }

            .mobile-tabs {
                display: flex;
            }

            .sidebar, .main {
                grid-area: main-view;
                width: 100%;
                height: 100%;
                display: none !important;
                border-right: none;
            }

            #app-container.tab-library .sidebar {
                display: flex !important;
            }

            #app-container.tab-player .main,
            #app-container.tab-recent .main {
                display: grid !important;
                grid-template-columns: 1fr;
                grid-template-areas: "content";
                padding: 10px;
            }

            .main-hero, .main-right-deck {
                grid-area: content;
                display: none !important;
            }

            #app-container.tab-player .main-hero {
                display: flex !important;
            }

            #app-container.tab-recent .main-right-deck {
                display: flex !important;
            }

            .top-header {
                padding: 0 10px;
                gap: 8px;
            }

            .engine-pill, .hdr-hide-mobile {
                display: none !important;
            }

            .logo-text {
                font-size: 1.05rem;
            }

            .hero-art {
                width: 185px;
                height: 185px;
            }

            .hero-title {
                font-size: 1.25rem;
            }

            .player-bar {
                grid-template-columns: 1fr auto;
                padding: 0 12px;
                gap: 10px;
            }

            .player-right, .progress-row {
                display: none !important;
            }

            .controls {
                gap: 8px;
            }
        }
        .cat-chips-row {
            display: flex;
            flex-wrap: nowrap;
            overflow-x: auto;
            gap: 5px;
            margin-top: 6px;
            padding-top: 6px;
            border-top: 1px solid rgba(255,255,255,0.06);
            scrollbar-width: none;
        }
        .cat-chips-row::-webkit-scrollbar { display: none; }
        .cat-chip {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: 999px;
            border: 1px solid rgba(255,255,255,0.1);
            background: rgba(255,255,255,0.04);
            color: #cbd5e1;
            font-size: 0.68rem;
            font-weight: 700;
            cursor: pointer;
            transition: 0.14s;
        }
        .cat-chip:hover { background: rgba(168,85,247,0.16); color: #fff; }
        .cat-chip.active { background: #a855f7; border-color: #a855f7; color: #fff; }
        .top10-stage {
            position: relative;
            z-index: 2;
            flex: 1;
            min-width: 0;
            overflow-y: auto;
            padding: 18px 22px 28px;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .top10-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .top10-shelf-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .top10-shelf-title {
            font-size: 1rem;
            font-weight: 800;
            color: #fff;
            letter-spacing: -0.2px;
        }
        .top10-shelf-sub {
            font-size: 0.74rem;
            color: var(--muted);
            margin-left: 8px;
        }
        .top10-cards-row {
            display: flex;
            gap: 12px;
            overflow-x: auto;
            padding-bottom: 8px;
            scroll-snap-type: x proximity;
        }
        .top10-card {
            flex: 0 0 144px;
            scroll-snap-align: start;
            background: rgba(17, 21, 34, 0.88);
            border: 1px solid rgba(255,255,255,0.09);
            border-radius: 14px;
            padding: 9px;
            cursor: pointer;
            transition: transform 0.14s, border-color 0.14s;
            position: relative;
        }
        .top10-card:hover { transform: translateY(-2px); border-color: rgba(168,85,247,0.55); }
        .top10-card.active { border-color: #a855f7; box-shadow: 0 0 0 1px rgba(168,85,247,0.45); }
        .top10-card-art-wrap {
            position: relative;
            width: 124px;
            height: 124px;
            border-radius: 10px;
            overflow: hidden;
            background: #1e1b4b;
            margin-bottom: 8px;
        }
        .top10-card-art { width: 100%; height: 100%; object-fit: cover; display: block; }
        .top10-card-play {
            position: absolute;
            right: 6px;
            bottom: 6px;
            width: 32px;
            height: 32px;
            border-radius: 999px;
            border: none;
            background: rgba(168,85,247,0.94);
            color: #fff;
            font-size: 0.8rem;
            display: grid;
            place-items: center;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(0,0,0,0.45);
        }
        .top10-card-rank {
            position: absolute;
            left: 6px;
            top: 6px;
            padding: 2px 6px;
            border-radius: 999px;
            background: rgba(7,9,15,0.78);
            color: #e2e8f0;
            font-size: 0.65rem;
            font-weight: 800;
        }
        .top10-card-title {
            font-size: 0.78rem;
            font-weight: 700;
            color: #fff;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .top10-card-artist {
            font-size: 0.7rem;
            color: var(--muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 2px;
        }
        .top10-card-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 6px;
            font-size: 0.65rem;
            color: #94a3b8;
        }

        /* ── QLINKER PC CHAT WORKSPACE (ZWANANE + MSPOT PARITY) ─── */
        .hdr-qlinker-btn {
            background: linear-gradient(135deg, rgba(168, 85, 247, 0.28), rgba(236, 72, 153, 0.26));
            border: 1px solid rgba(192, 132, 252, 0.55);
            color: #f5d0fe;
            box-shadow: 0 0 16px rgba(168, 85, 247, 0.18);
        }
        .hdr-qlinker-btn:hover,
        .hdr-qlinker-btn.active {
            background: linear-gradient(135deg, #a855f7, #ec4899);
            border-color: transparent;
            color: #ffffff;
            box-shadow: 0 4px 20px rgba(168, 85, 247, 0.42);
        }
        .qlinker-stage {
            grid-area: hero;
            position: relative;
            z-index: 10;
            border-radius: 20px;
            background: linear-gradient(180deg, rgba(11, 14, 26, 0.88), rgba(8, 10, 19, 0.94));
            backdrop-filter: blur(22px);
            -webkit-backdrop-filter: blur(22px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            min-height: 0;
        }
        .ql-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 16px;
            background: rgba(13, 17, 30, 0.82);
            border-bottom: 1px solid rgba(255, 255, 255, 0.07);
            flex-shrink: 0;
            flex-wrap: nowrap;
        }
        .ql-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            flex: 1;
        }
        .ql-avatar {
            width: 30px;
            height: 30px;
            border-radius: 9px;
            background: linear-gradient(135deg, #a855f7, #ec4899);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.92rem;
            box-shadow: 0 3px 12px rgba(168, 85, 247, 0.35);
            flex-shrink: 0;
        }
        .ql-title-line {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }
        .ql-title {
            font-size: 0.92rem;
            font-weight: 800;
            color: #ffffff;
            letter-spacing: -0.01em;
            white-space: nowrap;
        }
        .ql-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 2px 8px;
            border-radius: 999px;
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(52, 211, 153, 0.25);
            color: #6ee7b7;
            font-size: 0.68rem;
            font-weight: 700;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ql-status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #34d399;
            box-shadow: 0 0 8px #34d399;
            flex-shrink: 0;
        }
        .ql-top-actions {
            display: flex;
            align-items: center;
            gap: 5px;
            flex-wrap: nowrap;
            flex-shrink: 0;
        }
        .ql-mini-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 5px 9px;
            border-radius: 10px;
            font-size: 0.72rem;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.09);
            color: #cbd5e1;
            cursor: pointer;
            text-decoration: none;
            white-space: nowrap;
            transition: all 0.14s ease;
        }
        .ql-mini-btn:hover,
        .ql-mini-btn.active {
            background: rgba(168, 85, 247, 0.22);
            border-color: rgba(192, 132, 252, 0.5);
            color: #ffffff;
        }
        .ql-history-drawer {
            background: rgba(9, 12, 22, 0.96);
            border-bottom: 1px solid rgba(168, 85, 247, 0.28);
            max-height: 230px;
            overflow-y: auto;
            padding: 10px 16px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex-shrink: 0;
        }
        .ql-hist-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 8px 12px;
            border-radius: 11px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.07);
            cursor: pointer;
            transition: all 0.14s ease;
        }
        .ql-hist-row:hover,
        .ql-hist-row.active {
            background: rgba(168, 85, 247, 0.16);
            border-color: rgba(168, 85, 247, 0.48);
        }
        /* Airy Centered Welcome Launchpad */
        .ql-welcome-wrap {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 20px 24px;
            text-align: center;
            overflow-y: auto;
        }
        .ql-welcome-orb {
            width: 54px;
            height: 54px;
            border-radius: 18px;
            background: linear-gradient(135deg, #a855f7, #ec4899);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
            box-shadow: 0 12px 32px rgba(168, 85, 247, 0.36);
            margin-bottom: 14px;
        }
        .ql-welcome-title {
            font-size: 1.35rem;
            font-weight: 900;
            color: #ffffff;
            letter-spacing: -0.02em;
            margin-bottom: 5px;
        }
        .ql-welcome-sub {
            font-size: 0.8rem;
            color: #94a3b8;
            max-width: 440px;
            margin-bottom: 22px;
            line-height: 1.45;
        }
        .ql-launchpad-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            width: 100%;
            max-width: 560px;
        }
        .ql-tile {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 14px;
            border-radius: 15px;
            background: rgba(255, 255, 255, 0.035);
            border: 1px solid rgba(255, 255, 255, 0.08);
            text-align: left;
            cursor: pointer;
            transition: transform 0.14s ease, border-color 0.16s ease, background 0.16s ease, box-shadow 0.16s ease;
        }
        .ql-tile:hover {
            transform: translateY(-2px);
            background: rgba(168, 85, 247, 0.12);
            border-color: rgba(192, 132, 252, 0.45);
            box-shadow: 0 10px 26px rgba(0, 0, 0, 0.28);
        }
        .ql-tile.smart {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.12), rgba(168, 85, 247, 0.12));
            border-color: rgba(52, 211, 153, 0.34);
        }
        .ql-tile.smart:hover {
            border-color: rgba(52, 211, 153, 0.72);
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.2), rgba(168, 85, 247, 0.18));
        }
        .ql-tile.random {
            border-color: rgba(56, 189, 248, 0.24);
        }
        .ql-tile.random:hover {
            border-color: rgba(56, 189, 248, 0.62);
            background: rgba(56, 189, 248, 0.11);
        }
        .ql-tile-ico {
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: rgba(255, 255, 255, 0.06);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
            flex-shrink: 0;
        }
        .ql-tile-title {
            font-size: 0.84rem;
            font-weight: 800;
            color: #ffffff;
        }
        .ql-tile-desc {
            font-size: 0.7rem;
            color: #94a3b8;
            margin-top: 2px;
            line-height: 1.25;
        }
        .ql-messages {
            flex: 1;
            overflow-y: auto;
            padding: 18px 24px 14px;
            display: flex;
            flex-direction: column;
            gap: 14px;
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.14) transparent;
        }
        .ql-messages::-webkit-scrollbar { width: 5px; }
        .ql-messages::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.16); border-radius: 6px; }
        .ql-turn-user {
            align-self: flex-end;
            max-width: 70%;
            padding: 9px 14px;
            border-radius: 16px 16px 4px 16px;
            background: linear-gradient(135deg, #9333ea, #c026d3);
            color: #ffffff;
            font-size: 0.82rem;
            font-weight: 600;
            box-shadow: 0 5px 16px rgba(147, 51, 234, 0.25);
            word-break: break-word;
        }
        .ql-turn-bot {
            align-self: flex-start;
            width: 100%;
            max-width: 680px;
            display: flex;
            flex-direction: column;
            gap: 9px;
        }
        .ql-bot-bubble {
            align-self: flex-start;
            padding: 10px 14px;
            border-radius: 14px 14px 14px 4px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.07);
            color: #e2e8f0;
            font-size: 0.81rem;
            line-height: 1.48;
            white-space: pre-line;
        }
        /* Smart Predicted Flow Queue Card (Unified 3-Track Trajectory) */
        .ql-flow-box {
            border-radius: 16px;
            background: linear-gradient(155deg, rgba(16, 28, 44, 0.92), rgba(14, 18, 34, 0.95));
            border: 1px solid rgba(52, 211, 153, 0.32);
            overflow: hidden;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.34);
        }
        .ql-flow-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 14px;
            background: rgba(16, 185, 129, 0.09);
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }
        .ql-flow-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #6ee7b7;
        }
        .ql-flow-play-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 13px;
            border-radius: 999px;
            border: none;
            background: linear-gradient(135deg, #10b981, #059669);
            color: #ffffff;
            font-size: 0.73rem;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(16, 185, 129, 0.34);
            transition: transform 0.14s ease, filter 0.14s ease;
        }
        .ql-flow-play-btn:hover { transform: translateY(-1px); filter: brightness(1.08); }
        .ql-flow-row {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 14px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            cursor: pointer;
            transition: background 0.14s ease;
        }
        .ql-flow-row:last-child { border-bottom: none; }
        .ql-flow-row:hover { background: rgba(255, 255, 255, 0.045); }
        .ql-flow-row.primary { background: rgba(168, 85, 247, 0.08); }
        .ql-flow-row.playing { background: linear-gradient(90deg, rgba(168, 85, 247, 0.2), rgba(16, 185, 129, 0.12)); }
        .ql-flow-step-num {
            width: 24px;
            height: 24px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            font-weight: 900;
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.07);
            color: #94a3b8;
        }
        .ql-flow-row.primary .ql-flow-step-num {
            background: linear-gradient(135deg, #10b981, #a855f7);
            color: #ffffff;
        }
        .ql-flow-reason {
            font-size: 0.68rem;
            color: #6ee7b7;
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ql-cards-col {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }
        .ql-track-card {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 9px 12px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.035);
            border: 1px solid rgba(255, 255, 255, 0.08);
            cursor: pointer;
            transition: transform 0.13s ease, border-color 0.14s ease, background 0.14s ease;
        }
        .ql-track-card:hover {
            transform: translateY(-1px);
            background: rgba(168, 85, 247, 0.1);
            border-color: rgba(192, 132, 252, 0.45);
        }
        .ql-track-card.playing {
            background: linear-gradient(90deg, rgba(168, 85, 247, 0.2), rgba(236, 72, 153, 0.12));
            border-color: #c084fc;
            box-shadow: 0 0 18px rgba(168, 85, 247, 0.18);
        }
        .ql-card-play {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: none;
            background: linear-gradient(135deg, #a855f7, #ec4899);
            color: #ffffff;
            font-size: 0.78rem;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(168, 85, 247, 0.3);
            transition: transform 0.14s ease;
        }
        .ql-card-play:hover { transform: scale(1.08); }
        .ql-card-art {
            width: 40px;
            height: 40px;
            border-radius: 9px;
            object-fit: cover;
            flex-shrink: 0;
            background: #1e1b4b;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .ql-card-info {
            flex: 1;
            min-width: 0;
        }
        .ql-card-title {
            font-size: 0.84rem;
            font-weight: 750;
            color: #ffffff;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ql-card-sub {
            font-size: 0.71rem;
            color: #94a3b8;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 2px;
        }
        .ql-card-badge {
            font-size: 0.62rem;
            font-weight: 800;
            padding: 3px 7px;
            border-radius: 7px;
            background: rgba(168, 85, 247, 0.16);
            color: #d8b4fe;
            letter-spacing: 0.04em;
            flex-shrink: 0;
        }
        .ql-card-badge.random { background: rgba(56, 189, 248, 0.16); color: #7dd3fc; }
        .ql-card-badge.pick { background: rgba(16, 185, 129, 0.16); color: #6ee7b7; }
        .ql-wish-card {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 13px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.035);
            border: 1px solid rgba(236, 72, 153, 0.3);
        }
        .ql-wish-card.fetched { border-color: rgba(52, 211, 153, 0.36); opacity: 0.78; }
        .ql-chips-wrap {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 2px;
        }
        .ql-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 11px;
            border-radius: 11px;
            font-size: 0.74rem;
            font-weight: 700;
            background: rgba(168, 85, 247, 0.12);
            border: 1px solid rgba(192, 132, 252, 0.32);
            color: #f1f5f9;
            cursor: pointer;
            transition: all 0.14s ease;
        }
        .ql-chip:hover {
            background: rgba(168, 85, 247, 0.28);
            border-color: #c084fc;
            transform: translateY(-1px);
        }
        .ql-chip.smart {
            background: rgba(16, 185, 129, 0.14);
            border-color: rgba(52, 211, 153, 0.42);
            color: #a7f3d0;
        }
        .ql-chip.wish {
            background: rgba(236, 72, 153, 0.14);
            border-color: rgba(244, 114, 182, 0.42);
            color: #fbcfe8;
        }
        .ql-chip.menu {
            background: rgba(255, 255, 255, 0.04);
            border-color: rgba(255, 255, 255, 0.12);
            color: #cbd5e1;
        }
        .ql-composer-wrap {
            padding: 10px 20px 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.06);
            background: rgba(10, 13, 24, 0.85);
            flex-shrink: 0;
        }
        .ql-composer-pill {
            display: flex;
            align-items: center;
            gap: 8px;
            max-width: 720px;
            margin: 0 auto;
            background: rgba(20, 25, 42, 0.92);
            border: 1px solid rgba(255, 255, 255, 0.11);
            border-radius: 18px;
            padding: 5px 6px 5px 8px;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }
        .ql-composer-pill:focus-within {
            border-color: #a855f7;
            box-shadow: 0 0 0 3px rgba(168, 85, 247, 0.2);
        }
        .ql-composer-input {
            flex: 1;
            background: transparent;
            border: none;
            outline: none;
            color: #ffffff;
            font-family: inherit;
            font-size: 0.86rem;
            padding: 7px 6px;
        }
        .ql-composer-input::placeholder { color: #64748b; }
        .ql-send-btn {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: none;
            background: linear-gradient(135deg, #a855f7, #ec4899);
            color: #ffffff;
            font-size: 0.95rem;
            font-weight: 800;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: transform 0.14s ease, opacity 0.14s ease;
        }
        .ql-send-btn:hover:not(:disabled) { transform: scale(1.06); }
        .ql-send-btn:disabled { opacity: 0.45; cursor: not-allowed; }
        @media (max-width: 900px) {
            .qlinker-stage {
                grid-area: content;
            }
        }

        /* ═══════════════════════════════════════════════════════════════════════
           CALM STUDIO PRESENTATION OVERHAUL (11-POINT SPACE-COCKPIT DECLUTTER)
           ═══════════════════════════════════════════════════════════════════════ */
        :root {
            --bg: #07090f;
            --bg-panel: #0b0e18;
            --surface: rgba(255, 255, 255, 0.04);
            --surface-hover: rgba(168, 85, 247, 0.11);
            --surface2: #121728;
            --border: rgba(255, 255, 255, 0.065);
            --border-accent: rgba(168, 85, 247, 0.42);
            --accent: #a855f7;
            --accent-pink: #c084fc;
            --accent-cyan: #94a3b8;
            --accent-gradient: linear-gradient(135deg, #a855f7 0%, #7c3aed 100%);
            --sidebar-w: 392px;
            --player-h: 84px;
        }

        #app-container {
            grid-template-rows: 60px 1fr var(--player-h);
            grid-template-columns: var(--sidebar-w) 1fr;
            background: var(--bg);
            transition: grid-template-columns 0.24s cubic-bezier(0.22, 1, 0.36, 1);
        }

        #app-container.sidebar-collapsed {
            grid-template-columns: 0px 1fr;
        }
        #app-container.sidebar-collapsed .sidebar {
            opacity: 0;
            pointer-events: none;
            border-right-color: transparent;
        }

        /* 1. Calm Decluttered Top Header */
        .top-header {
            background: rgba(9, 12, 21, 0.92);
            border-bottom: 1px solid var(--border);
            padding: 0 18px;
            gap: 14px;
        }
        .sidebar-toggle-btn {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            border: 1px solid transparent;
            background: transparent;
            color: var(--muted);
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.16s ease;
            flex-shrink: 0;
        }
        .sidebar-toggle-btn:hover {
            background: rgba(255, 255, 255, 0.06);
            color: #fff;
        }
        .logo-badge {
            width: 30px;
            height: 30px;
            border-radius: 9px;
            font-size: 0.92rem;
            box-shadow: 0 4px 12px rgba(168, 85, 247, 0.28);
        }
        .logo-text { font-size: 1.15rem; font-weight: 850; }
        .search-group { max-width: 440px; margin: 0 auto; }
        .search-input {
            background: rgba(255, 255, 255, 0.045);
            border: 1px solid rgba(255, 255, 255, 0.07);
            padding: 8px 34px 8px 35px;
            font-size: 0.84rem;
        }
        .search-input:focus {
            background: rgba(255, 255, 255, 0.075);
            border-color: rgba(168, 85, 247, 0.55);
            box-shadow: 0 0 0 3px rgba(168, 85, 247, 0.14);
        }

        /* 3-Way Segmented Stage Switcher */
        .view-segmented {
            display: inline-flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 3px;
            gap: 2px;
        }
        .view-seg-btn {
            border: none;
            background: transparent;
            color: var(--muted);
            font-size: 0.77rem;
            font-weight: 700;
            padding: 6px 12px;
            border-radius: 9px;
            cursor: pointer;
            transition: all 0.16s ease;
            white-space: nowrap;
        }
        .view-seg-btn:hover { color: #fff; }
        .view-seg-btn.active {
            background: rgba(168, 85, 247, 0.22);
            color: #f3e8ff;
            box-shadow: inset 0 0 0 1px rgba(168, 85, 247, 0.35);
        }

        /* Calm Tools Popover Menu */
        .tools-menu-wrap { position: relative; }
        .tools-trigger-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 34px;
            padding: 0 12px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: rgba(255, 255, 255, 0.04);
            color: var(--text-secondary);
            font-size: 0.77rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.16s ease;
        }
        .tools-trigger-btn:hover, .tools-trigger-btn.open {
            background: rgba(255, 255, 255, 0.09);
            color: #fff;
            border-color: rgba(255, 255, 255, 0.16);
        }
        .tools-dropdown {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: 248px;
            background: #101423;
            border: 1px solid rgba(255, 255, 255, 0.11);
            border-radius: 14px;
            padding: 6px;
            box-shadow: 0 22px 50px rgba(0, 0, 0, 0.65);
            z-index: 400;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .tools-dd-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            width: 100%;
            padding: 8px 10px;
            border-radius: 9px;
            border: none;
            background: transparent;
            color: #e2e8f0;
            font-size: 0.79rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            text-align: left;
            transition: background 0.14s ease;
        }
        .tools-dd-item:hover { background: rgba(255, 255, 255, 0.07); color: #fff; }
        .tools-dd-meta { font-size: 0.7rem; color: #94a3b8; font-weight: 700; }
        .tools-dd-sep { height: 1px; background: rgba(255, 255, 255, 0.07); margin: 4px 6px; }

        /* 4. Ultra-Slim Sidebar Dropdown Filter Row (Maximizes Song List Space!) */
        .sidebar {
            background: #0a0d17;
            border-right: 1px solid var(--border);
            transition: opacity 0.2s ease;
        }
        .sidebar-top {
            padding: 10px 12px 9px 12px;
            gap: 8px;
            border-bottom: 1px solid var(--border);
        }
        .sidebar-dropdown-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 7px;
        }
        .sidebar-select {
            width: 100%;
            height: 32px;
            padding: 0 26px 0 10px;
            border-radius: 9px;
            border: 1px solid rgba(255, 255, 255, 0.08);
            background-color: rgba(255, 255, 255, 0.045);
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2.5'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 9px center;
            color: #e2e8f0;
            font-family: inherit;
            font-size: 0.74rem;
            font-weight: 650;
            cursor: pointer;
            appearance: none;
            -webkit-appearance: none;
            outline: none;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .sidebar-select:hover,
        .sidebar-select:focus {
            background-color: rgba(255, 255, 255, 0.08);
            border-color: rgba(168, 85, 247, 0.48);
            color: #ffffff;
        }
        .sidebar-select.is-filtered {
            background-color: rgba(168, 85, 247, 0.16);
            border-color: rgba(168, 85, 247, 0.42);
            color: #f3e8ff;
        }
        .sidebar-select option {
            background: #0f1424;
            color: #f1f5f9;
        }

        /* 8. Hover-Revealed Sidebar Track Row Actions */
        .sidebar-section {
            padding: 6px 8px;
        }
        .track-item {
            padding: 7px 9px;
            border-radius: 10px;
            margin-bottom: 2px;
            border: none;
            gap: 11px;
        }
        .track-item:hover { background: rgba(255, 255, 255, 0.055); }
        .track-item.active {
            background: rgba(168, 85, 247, 0.16);
            box-shadow: inset 2.5px 0 0 #a855f7;
        }
        .track-item.active .track-name { color: #f3e8ff; }
        .track-num { display: none; }
        .track-icon { width: 38px; height: 38px; border-radius: 8px; border: none; }
        .track-name { font-size: 0.85rem; }
        .track-meta { font-size: 0.72rem; }
        .track-actions .row-btn-queue {
            opacity: 0;
            transition: opacity 0.15s ease, background 0.15s ease;
        }
        .track-actions .row-btn-fav:not(.is-fav) {
            opacity: 0;
            transition: opacity 0.15s ease, color 0.15s ease;
        }
        .track-item:hover .track-actions .row-btn-queue,
        .track-item:hover .track-actions .row-btn-fav,
        .track-item.active .track-actions .row-btn-queue {
            opacity: 1;
        }
        .play-count-tag { color: #64748b; font-weight: 500; }

        /* 9. Quiet Minimal Pagination Footer */
        .sidebar-pagination {
            padding: 7px 12px;
            background: transparent;
            border-top: 1px solid var(--border);
        }
        .page-nav-btn {
            background: transparent;
            border: 1px solid transparent;
            color: var(--muted);
            padding: 4px 8px;
            font-size: 0.72rem;
        }
        .page-nav-btn:hover:not(:disabled) {
            background: rgba(255, 255, 255, 0.07);
            border-color: transparent;
            color: #fff;
        }

        /* 2 & 11. Spacious Full-Width Main Stage + Full-Bleed Zoomed Cover Now Playing */
        .main {
            grid-template-columns: 1fr;
            grid-template-areas: "hero";
            padding: 16px 22px;
            gap: 0;
        }
        .main-bg { filter: blur(64px) saturate(1.25) brightness(0.22); }
        .main-bg-overlay {
            background: linear-gradient(180deg, rgba(7, 9, 15, 0.58) 0%, rgba(7, 9, 15, 0.90) 100%);
        }
        .main-hero {
            background: #0b0e18;
            border: 1px solid rgba(255, 255, 255, 0.06);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.42);
            border-radius: 22px;
            position: relative;
            overflow: hidden;
        }
        .hero-cover-backdrop {
            position: absolute;
            inset: 0;
            background-size: cover;
            background-position: center;
            transform: scale(1.16);
            filter: blur(11px) saturate(1.22);
            opacity: 0.74;
            transition: background-image 0.55s ease, transform 0.9s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.4s ease;
            pointer-events: none;
            z-index: 0;
        }
        .hero-cover-backdrop.playing {
            transform: scale(1.22);
            opacity: 0.80;
        }
        .hero-cover-scrim {
            position: absolute;
            inset: 0;
            background:
                radial-gradient(circle at 50% 42%, rgba(7, 9, 15, 0.14) 0%, rgba(7, 9, 15, 0.64) 78%),
                linear-gradient(180deg, rgba(7, 9, 15, 0.36) 0%, rgba(7, 9, 15, 0.28) 42%, rgba(7, 9, 15, 0.88) 100%);
            pointer-events: none;
            z-index: 1;
        }
        .hero-top-toolbar {
            position: relative;
            z-index: 5;
            padding: 18px 22px 0 22px;
        }
        .hero-source-pill {
            background: rgba(7, 9, 15, 0.44);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-color: rgba(255, 255, 255, 0.12);
            color: #e2e8f0;
        }
        .hero-icon-pill {
            background: rgba(7, 9, 15, 0.44);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-color: rgba(255, 255, 255, 0.14);
            color: #f1f5f9;
        }
        .now-playing-hero {
            position: relative;
            z-index: 5;
            justify-content: flex-end;
            align-items: flex-start;
            text-align: left;
            padding: 28px 36px 36px 36px;
        }
        .hero-title {
            font-size: clamp(1.85rem, 3.2vw, 2.75rem);
            font-weight: 900;
            letter-spacing: -0.03em;
            max-width: 720px;
            line-height: 1.1;
            margin-bottom: 8px;
            text-shadow: 0 4px 24px rgba(0, 0, 0, 0.72);
        }
        .hero-artist {
            font-size: 1.15rem;
            color: rgba(248, 250, 252, 0.88);
            font-weight: 600;
            margin-bottom: 16px;
            text-shadow: 0 2px 14px rgba(0, 0, 0, 0.65);
        }
        .hero-badges-row {
            justify-content: flex-start;
            gap: 8px;
        }
        .hero-stat-pill {
            background: rgba(7, 9, 15, 0.46);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #f1f5f9;
        }

        /* Open, Breathable, Unboxed QLinker Workspace (Zero Cramped Boundaries!) */
        .qlinker-stage {
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            border-radius: 0 !important;
            overflow: visible !important;
        }
        .ql-header {
            background: transparent !important;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05) !important;
            padding: 4px 8px 12px 8px !important;
        }
        .ql-mini-btn {
            background: transparent !important;
            border: 1px solid transparent !important;
            color: #94a3b8 !important;
            padding: 5px 9px !important;
        }
        .ql-mini-btn:hover, .ql-mini-btn.active {
            background: rgba(255, 255, 255, 0.07) !important;
            border-color: rgba(255, 255, 255, 0.08) !important;
            color: #ffffff !important;
        }
        .ql-welcome-wrap {
            padding: 32px 24px 20px !important;
            justify-content: center;
        }
        .ql-welcome-orb {
            width: 48px;
            height: 48px;
            border-radius: 15px;
            font-size: 1.35rem;
            margin-bottom: 16px;
            box-shadow: 0 10px 28px rgba(168, 85, 247, 0.28);
        }
        .ql-welcome-title {
            font-size: 1.65rem;
            font-weight: 850;
            margin-bottom: 8px;
        }
        .ql-welcome-sub {
            font-size: 0.86rem;
            color: #94a3b8;
            max-width: 500px;
            margin-bottom: 28px;
        }
        .ql-launchpad-grid {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
            max-width: 680px;
        }
        .ql-tile {
            flex: 0 1 auto;
            padding: 10px 15px;
            border-radius: 999px !important;
            background: rgba(255, 255, 255, 0.035) !important;
            border: 1px solid rgba(255, 255, 255, 0.06) !important;
            box-shadow: none !important;
            gap: 9px;
        }
        .ql-tile:hover {
            background: rgba(168, 85, 247, 0.14) !important;
            border-color: rgba(168, 85, 247, 0.36) !important;
            transform: translateY(-1px);
            box-shadow: none !important;
        }
        .ql-tile.smart {
            background: rgba(168, 85, 247, 0.12) !important;
            border-color: rgba(168, 85, 247, 0.28) !important;
        }
        .ql-tile.random {
            border-color: rgba(255, 255, 255, 0.08) !important;
        }
        .ql-tile-ico {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            font-size: 0.88rem;
            background: rgba(255, 255, 255, 0.06) !important;
        }
        .ql-tile-title { font-size: 0.82rem; font-weight: 700; }
        .ql-tile-desc { display: none; }
        .ql-messages {
            padding: 18px 8px 16px !important;
            max-width: 780px;
            width: 100%;
            margin: 0 auto;
        }
        .ql-bot-bubble {
            background: transparent !important;
            border: none !important;
            padding: 2px 2px 4px 2px !important;
            color: #cbd5e1 !important;
            font-size: 0.88rem !important;
        }
        .ql-track-card {
            background: rgba(255, 255, 255, 0.03) !important;
            border: 1px solid rgba(255, 255, 255, 0.05) !important;
        }
        .ql-track-card:hover {
            background: rgba(255, 255, 255, 0.065) !important;
            border-color: rgba(168, 85, 247, 0.32) !important;
        }
        .ql-flow-box {
            background: rgba(255, 255, 255, 0.025) !important;
            border: 1px solid rgba(255, 255, 255, 0.07) !important;
            box-shadow: none !important;
        }
        .ql-composer-wrap {
            background: transparent !important;
            border-top: none !important;
            padding: 10px 8px 4px !important;
        }
        .ql-composer-pill {
            max-width: 740px;
            background: rgba(255, 255, 255, 0.05) !important;
            border: 1px solid rgba(255, 255, 255, 0.09) !important;
            border-radius: 999px !important;
            padding: 5px 7px 5px 10px !important;
        }
        .ql-composer-pill:focus-within {
            background: rgba(255, 255, 255, 0.075) !important;
            border-color: rgba(168, 85, 247, 0.5) !important;
            box-shadow: 0 0 0 3px rgba(168, 85, 247, 0.14) !important;
        }

        /* 5. Album-First Top 60 Shelves (Borderless & Spacious!) */
        .top10-stage {
            grid-area: hero;
            position: relative;
            z-index: 10;
            background: transparent;
            border: none;
            box-shadow: none;
            padding: 2px 4px 12px 4px;
        }
        .top10-header-bar {
            background: transparent;
            border: none;
            padding: 0 0 12px 0;
            margin-bottom: 6px;
            border-bottom: 1px solid var(--border);
        }
        .top10-shelf-title {
            font-size: 1.05rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #f8fafc;
        }
        .top10-shelf-sub { color: #64748b; font-size: 0.76rem; margin-left: 8px; }
        .top10-cards-row { gap: 16px; padding: 6px 2px 14px 2px; }
        .top10-card {
            width: 168px;
            min-width: 168px;
            background: rgba(17, 22, 38, 0.55);
            border: 1px solid transparent;
            border-radius: 14px;
            padding: 10px;
            transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
        }
        .top10-card:hover {
            background: rgba(24, 30, 50, 0.85);
            border-color: rgba(255, 255, 255, 0.08);
            transform: translateY(-2px);
        }
        .top10-card.active {
            background: rgba(168, 85, 247, 0.14);
            border-color: rgba(168, 85, 247, 0.35);
        }
        .top10-card-art-wrap { border-radius: 10px; overflow: hidden; }
        .top10-card-art { height: 148px; border-radius: 10px; }
        .top10-card-rank {
            opacity: 0;
            background: rgba(7, 9, 15, 0.72);
            transition: opacity 0.16s ease;
        }
        .top10-card-play {
            opacity: 0;
            transform: translateY(6px);
            background: #a855f7;
            transition: opacity 0.16s ease, transform 0.16s ease;
        }
        .top10-card:hover .top10-card-rank,
        .top10-card:hover .top10-card-play,
        .top10-card.active .top10-card-play {
            opacity: 1;
            transform: translateY(0);
        }
        .top10-card-title { font-size: 0.83rem; font-weight: 700; margin-top: 9px; color: #f8fafc; }
        .top10-card-artist { font-size: 0.73rem; color: #94a3b8; }
        .top10-card-foot { color: #64748b; font-size: 0.69rem; margin-top: 4px; }

        /* Slide-Over Queue Drawer */
        .queue-drawer-backdrop {
            position: fixed;
            inset: 60px 0 var(--player-h) 0;
            background: rgba(4, 6, 13, 0.45);
            backdrop-filter: blur(3px);
            z-index: 180;
        }
        .main-right-deck.queue-drawer {
            position: fixed;
            top: 68px;
            right: 16px;
            bottom: calc(var(--player-h) + 12px);
            width: 348px;
            max-width: calc(100vw - 32px);
            z-index: 190;
            background: rgba(13, 17, 30, 0.97);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 18px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.7);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* 6. Airy Bottom Player Dock + Smart Flow Toggle */
        .player-bar {
            background: rgba(9, 12, 21, 0.96);
            border-top: 1px solid var(--border);
            padding: 8px 22px 10px 22px;
            height: var(--player-h);
        }
        .player-center { gap: 6px; }
        .controls { gap: 12px; }
        .play-btn {
            width: 38px;
            height: 38px;
            background: #ffffff;
            color: #0b0e18;
            box-shadow: 0 4px 16px rgba(255, 255, 255, 0.16);
        }
        .play-btn:hover {
            transform: scale(1.06);
            box-shadow: 0 6px 20px rgba(255, 255, 255, 0.25);
        }
        .ctrl-btn--smart {
            background: rgba(168, 85, 247, 0.22) !important;
            color: #e9d5ff !important;
            border-color: rgba(168, 85, 247, 0.55) !important;
        }
        .dock-queue-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 9px;
            border: 1px solid var(--border);
            background: rgba(255, 255, 255, 0.04);
            color: var(--text-secondary);
            font-size: 0.74rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .dock-queue-btn:hover, .dock-queue-btn.active {
            background: rgba(168, 85, 247, 0.18);
            border-color: rgba(168, 85, 247, 0.45);
            color: #f3e8ff;
        }
        .dock-queue-count {
            background: #a855f7;
            color: #fff;
            font-size: 0.65rem;
            font-weight: 800;
            padding: 1px 6px;
            border-radius: 999px;
        }

        @media (max-width: 900px) {
            #app-container.sidebar-collapsed {
                grid-template-columns: 1fr;
            }
            .view-segmented { display: none; }
            .main { padding: 12px; }
            .main-right-deck.queue-drawer {
                position: static;
                width: 100%;
                max-width: none;
                border-radius: 14px;
            }
        }
    </style>
</head>
<body>
<div id="app-container" x-data="mspot()" x-init="boot()"
     :class="{
         'has-player': current,
         'sidebar-collapsed': sidebarCollapsed,
         'tab-library': currentTab === 'library',
         'tab-player': currentTab === 'player',
         'tab-recent': currentTab === 'recent'
     }">

    <!-- Toast Notification -->
    <div class="mspot-toast" x-show="toastMsg" x-transition x-text="toastMsg" style="display: none;"></div>

    <!-- TOP HEADER (CALM DECLUTTERED STUDIO BAR) -->
    <header class="top-header">
        <div class="logo-wrap">
            <button type="button" class="sidebar-toggle-btn hdr-hide-mobile"
                    @click="sidebarCollapsed = !sidebarCollapsed"
                    :title="sidebarCollapsed ? 'Show Library Sidebar (B)' : 'Focus Mode — Hide Sidebar (B)'">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="9" y1="4" x2="9" y2="20"/></svg>
            </button>
            <div class="logo-badge">🎧</div>
            <div class="logo-text">M<span>Spot</span></div>
        </div>

        <!-- Centered Search + Play All Search Button -->
        <div class="search-group">
            <div class="search-input-wrap">
                <span class="search-icon">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input class="search-input" type="text" id="mspotSearchInput"
                       placeholder="Search songs, artists, genres…"
                       x-model="query" @input.debounce.180ms="onSearchInput()" />
                <button class="search-clear-btn" x-show="query.length > 0" @click="clearSearch()" title="Clear Search">✕</button>
            </div>
            <button class="btn-play-all-search" x-show="query.trim().length > 0 && totalTracks > 0"
                    @click="playAllSearchResults()"
                    title="Play all matching search results back-to-back">
                <span x-text="'▶ All (' + totalTracks + ')'"></span>
            </button>
        </div>

        <div class="header-right">
            <!-- 3-Way Primary View Switcher -->
            <div class="view-segmented">
                <button type="button" class="view-seg-btn"
                        :class="{active: showTop10Mode && !showQLinkerMode}"
                        @click="showQLinkerMode = false; showTop10Mode = true; if (!top10Shelves.length) loadTop10Shelves();">
                    Discover
                </button>
                <button type="button" class="view-seg-btn"
                        :class="{active: !showTop10Mode && !showQLinkerMode}"
                        @click="showQLinkerMode = false; showTop10Mode = false;">
                    Now Playing
                </button>
                <button type="button" class="view-seg-btn"
                        :class="{active: showQLinkerMode}"
                        @click="toggleQLinkerView()"
                        title="Open MSpot QLinker AI (Shortcut: Q)">
                    QLinker
                </button>
            </div>

            <!-- Single Calm Utilities Popover Menu -->
            <div class="tools-menu-wrap" @click.outside="showToolsMenu = false">
                <button type="button" class="tools-trigger-btn" :class="{open: showToolsMenu}"
                        @click="showToolsMenu = !showToolsMenu" title="Studio Tools & Devices">
                    <span>⋯</span>
                    <span class="hdr-hide-mobile">Tools</span>
                </button>
                <div class="tools-dropdown" x-show="showToolsMenu" x-transition style="display: none;">
                    <button type="button" class="tools-dd-item" @click="cycleAudioBoost()">
                        <span>🔊 Audio Booster</span>
                        <span class="tools-dd-meta" x-text="audioBoostLabel()"></span>
                    </button>
                    <button type="button" class="tools-dd-item" @click="cycleSleepTimer()">
                        <span>🌙 Sleep Timer</span>
                        <span class="tools-dd-meta" x-text="sleepTimerMinutes > 0 ? (sleepTimerRemainingStr || sleepTimerMinutes + 'm') : 'Off'"></span>
                    </button>
                    <button type="button" class="tools-dd-item" @click="miniPlayerMode = !miniPlayerMode; showToolsMenu = false;">
                        <span>▣ Floating Mini Player</span>
                        <span class="tools-dd-meta" x-text="miniPlayerMode ? 'On' : 'Off'"></span>
                    </button>
                    <div class="tools-dd-sep"></div>
                    <button type="button" class="tools-dd-item"
                            onclick="window.GatewayQrModal && GatewayQrModal.open({ app: 'mspot', title: 'MSpot Music', accent: '#a855f7', desc: 'Scan from MSpot Android APK to pair or refresh your LAN connection without touching cached songs.' })"
                            @click="showToolsMenu = false">
                        <span>📷 Pair Phone (QR)</span>
                        <span class="tools-dd-meta">LAN</span>
                    </button>
                    <button type="button" class="tools-dd-item" @click="showToolsMenu = false; openAppModal()">
                        <span>📱 Android App (APK)</span>
                        <span class="tools-dd-meta">v1.5</span>
                    </button>
                    <button type="button" class="tools-dd-item" @click="showToolsMenu = false; openReviewsModal()">
                        <span>⭐ Mobile Reviews</span>
                        <span class="tools-dd-meta">Bridge</span>
                    </button>
                    <div class="tools-dd-sep"></div>
                    <button type="button" class="tools-dd-item" @click="showToolsMenu = false; rescanLibrary()">
                        <span>↻ Rescan Library</span>
                        <span class="tools-dd-meta" x-text="isRescanning ? 'Scanning…' : 'SSD'"></span>
                    </button>
                    <a href="/" class="tools-dd-item">
                        <span>⌂ Return to Gateway</span>
                        <span class="tools-dd-meta">Hub</span>
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- SIDEBAR: ULTRA-SLIM 2-DROPDOWN FILTERS + SPACIOUS SONG LIST -->
    <nav class="sidebar">
        <div class="sidebar-top">
            <div class="sidebar-title-row">
                <span class="sidebar-title-label">
                    <span>Library</span>
                    <span style="color: #94a3b8;" x-text="(counts.all || totalTracks).toLocaleString()"></span>
                </span>
                <span class="status-pill" :class="{playing: isPlaying}" x-text="statusText"></span>
            </div>

            <!-- 2 Ultra-Compact Dropdown Menus (Replaces 12+ Buttons — Doubles Song List Room!) -->
            <div class="sidebar-dropdown-row">
                <select class="sidebar-select"
                        :class="{'is-filtered': !activeFilter.startsWith('cat:') && activeFilter !== 'all'}"
                        aria-label="Filter by collection"
                        :value="activeFilter.startsWith('cat:') ? 'all' : activeFilter"
                        @change="setFilter($event.target.value)">
                    <option value="all" x-text="'All Music (' + (counts.all || 0) + ')'"></option>
                    <option value="favorites" x-text="'Favorites (' + (counts.favorites || 0) + ')'"></option>
                    <option value="most_played" x-text="'Most Played (' + (counts.most_played || 0) + ')'"></option>
                    <option value="recent" x-text="'Recent (' + (counts.recent || 0) + ')'"></option>
                    <option value="ssd" x-text="'SSD Vault (' + (counts.ssd || 0) + ')'"></option>
                    <option value="music" x-text="'Music Folder (' + (counts.music || 0) + ')'"></option>
                    <option value="downloads" x-text="'Downloads (' + (counts.downloads || 0) + ')'"></option>
                    <template x-if="(counts.ets2 || 0) > 0">
                        <option value="ets2" x-text="'ETS2 Radio (' + (counts.ets2 || 0) + ')'"></option>
                    </template>
                </select>

                <select class="sidebar-select"
                        :class="{'is-filtered': activeFilter.startsWith('cat:')}"
                        aria-label="Filter by genre"
                        :value="activeFilter.startsWith('cat:') ? activeFilter : 'all'"
                        @change="setFilter($event.target.value)">
                    <option value="all">All Genres</option>
                    <template x-for="cat in categoryList" :key="cat.id">
                        <option :value="'cat:' + cat.id"
                                x-text="cat.label + ' (' + ((counts.categories && counts.categories[cat.id]) ? counts.categories[cat.id] : 0) + ')'"></option>
                    </template>
                </select>
            </div>
        </div>

        <!-- Paginated Track Rows (50 per page for instant <5ms rendering) -->
        <div class="sidebar-section">
            <ul class="track-list" x-ref="trackListEl">
                <template x-for="(t, i) in tracks" :key="t.id">
                    <li class="track-item" :class="{active: current && current.id === t.id}" @click="selectTrackFromList(t)">
                        <div class="track-num" x-show="!(current && current.id === t.id)">
                            <span x-text="((page - 1) * limit) + i + 1"></span>
                        </div>
                        <div class="eq" :class="{paused: !isPlaying}" x-show="current && current.id === t.id">
                            <span></span><span></span><span></span>
                        </div>
                        <div class="track-icon">
                            <img class="thumb" :src="t.artUrl" alt="" loading="lazy" />
                        </div>
                        <div class="track-info">
                            <div class="track-name" x-text="t.title || t.name"></div>
                            <div class="track-meta">
                                <span x-text="t.artist || 'Local Music'"></span>
                                <template x-if="t.play_count > 0">
                                    <span class="play-count-tag" x-text="'· ' + t.play_count"></span>
                                </template>
                            </div>
                        </div>
                        <template x-if="t.duration > 0">
                            <span class="track-dur" x-text="fmtMs(t.duration)"></span>
                        </template>
                        <!-- Hover-Revealed Row Actions -->
                        <div class="track-actions" @click.stop>
                            <button class="row-btn-queue" @click="addToUpNext(t)" title="Play Next (Add to Up Next Queue)">+</button>
                            <button class="row-btn-fav" :class="{'is-fav': t.is_favorite == 1}"
                                    @click="toggleFavorite(t)" title="Toggle Favorite">
                                <span x-text="t.is_favorite == 1 ? '❤️' : '♡'"></span>
                            </button>
                        </div>
                    </li>
                </template>
                <template x-if="tracks.length === 0">
                    <li style="padding: 28px 14px; color: var(--muted); font-size: 0.84rem; text-align: center;">
                        No matching tracks found.
                    </li>
                </template>
            </ul>
        </div>

        <!-- Quiet Minimal Pagination Footer -->
        <div class="sidebar-pagination">
            <button class="page-nav-btn" :disabled="page <= 1" @click="prevPage()">‹ Prev</button>
            <span class="page-info-text" x-text="page + ' / ' + pages + ' · ' + totalTracks.toLocaleString()"></span>
            <button class="page-nav-btn" :disabled="page >= pages" @click="nextPage()">Next ›</button>
        </div>
    </nav>

    <!-- MAIN STAGE -->
    <main class="main">
        <div class="main-bg" :style="current ? 'background-image:url(' + current.artUrl + ')' : ''"></div>
        <div class="main-bg-overlay"></div>

        <!-- Center Stage Mode 1: MSpot QLinker Interactive Co-Pilot & Smart Flow Workspace -->
        <section class="qlinker-stage" x-show="showQLinkerMode" style="display: none;">
            <div class="ql-topbar">
                <div class="ql-brand">
                    <div class="ql-avatar">🤖</div>
                    <div class="ql-title-line">
                        <span class="ql-title">QLinker</span>
                        <span class="ql-status-pill">
                            <span class="ql-status-dot"></span>
                            <span x-text="qlHistoryMode ? 'Chat History' : ((counts.all || totalTracks).toLocaleString() + ' tracks')"></span>
                        </span>
                    </div>
                </div>
                <div class="ql-top-actions">
                    <button type="button" class="ql-mini-btn" @click="qlinkerSend('cmd:stats', 'QLinker Stats')" title="QLinker Telemetry Stats">
                        <span>📊</span>
                    </button>
                    <a :href="mphathisiasWishlistUrl()" target="_blank" rel="noopener" class="ql-mini-btn" title="Open Wishlist in Mphathisias Agents (:9292)">
                        <span>📌 Wishlist ↗</span>
                    </a>
                    <button type="button" class="ql-mini-btn" :class="{active: qlShowHistory}" @click="toggleQLinkerHistory()" title="Saved Chats (PC + Phone)">
                        <span>🕒 History</span>
                    </button>
                    <button type="button" class="ql-mini-btn" @click="qlinkerStartNewChat(true)" title="New Chat">
                        <span>＋ New</span>
                    </button>
                    <button type="button" class="ql-mini-btn" @click="showQLinkerMode = false" title="Back to Now Playing">
                        <span>✕</span>
                    </button>
                </div>
            </div>

            <!-- Collapsible Chat History Drawer (Shows PC + Synced Mobile Chats) -->
            <div class="ql-history-drawer" x-show="qlShowHistory" style="display: none;">
                <div style="display:flex; align-items:center; justify-content:space-between; font-size:0.72rem; font-weight:800; color:#c084fc; margin-bottom:2px;">
                    <span x-text="'Saved QLinker Chats (' + qlSessions.length + ')'"></span>
                    <button type="button" class="deck-clear-link" style="color:#94a3b8;" @click="qlShowHistory = false">Close ✕</button>
                </div>
                <template x-if="qlSessions.length === 0">
                    <div style="font-size:0.78rem; color:#64748b; padding:10px 4px;">No saved chats yet — your searches, smart flows and wishlists appear here automatically.</div>
                </template>
                <template x-for="sess in qlSessions" :key="sess.id">
                    <div class="ql-hist-row" :class="{active: sess.id === qlSessionId}" @click="qlinkerLoadSession(sess)">
                        <div style="min-width:0; flex:1;">
                            <div style="font-size:0.8rem; font-weight:700; color:#fff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" x-text="sess.title"></div>
                            <div style="font-size:0.68rem; color:#94a3b8; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"
                                 x-text="(sess.device_name || 'MSpot') + ' • ' + (sess.last_snippet || '')"></div>
                        </div>
                        <button type="button" class="row-btn-fav" @click.stop="qlinkerDeleteSession(sess.id)" title="Delete Chat">✕</button>
                    </div>
                </template>
            </div>

            <!-- Airy Launchpad State (Fresh New Chat) -->
            <div class="ql-welcome-wrap" x-show="qlMessages.length <= 1 && !qlHistoryMode">
                <div class="ql-welcome-orb">✨</div>
                <div class="ql-welcome-title">What’s the vibe?</div>
                <div class="ql-welcome-sub">
                    Instant local search across <strong style="color:#e2e8f0;" x-text="(counts.all || totalTracks).toLocaleString()"></strong> tracks, dynamic behavioral Smart Flows, or quick Wishlist notes for Mphathisias.
                </div>
                <div class="ql-launchpad-grid">
                    <button type="button" class="ql-tile smart" @click="qlinkerSend('cmd:recommend', 'Recommend Flow')">
                        <div class="ql-tile-ico" style="background:rgba(16,185,129,0.2);">✨</div>
                        <div>
                            <div class="ql-tile-title">Smart Flow</div>
                            <div class="ql-tile-desc">Math-predicted 3-song queue from your habits</div>
                        </div>
                    </button>
                    <button type="button" class="ql-tile random" @click="qlinkerSend('cmd:random', 'Random Song')">
                        <div class="ql-tile-ico" style="background:rgba(56,189,248,0.18);">🎲</div>
                        <div>
                            <div class="ql-tile-title">Random Song</div>
                            <div class="ql-tile-desc">Pure unbiased roll from your full vault</div>
                        </div>
                    </button>
                    <button type="button" class="ql-tile" @click="qlinkerSend('cmd:search', 'Quick Search')">
                        <div class="ql-tile-ico">🔍</div>
                        <div>
                            <div class="ql-tile-title">Quick Search</div>
                            <div class="ql-tile-desc">Instant title, artist or keyword InstaPlay</div>
                        </div>
                    </button>
                    <button type="button" class="ql-tile" @click="qlinkerSend('cmd:categories', 'By Category')">
                        <div class="ql-tile-ico">📂</div>
                        <div>
                            <div class="ql-tile-title">By Category</div>
                            <div class="ql-tile-desc">Jump into Pop, Gospel, Amapiano &amp; more</div>
                        </div>
                    </button>
                    <button type="button" class="ql-tile" @click="qlinkerSend('cmd:wishlist_add', 'Add Wishlist')">
                        <div class="ql-tile-ico" style="background:rgba(236,72,153,0.18);">📌</div>
                        <div>
                            <div class="ql-tile-title">Add Wishlist</div>
                            <div class="ql-tile-desc">Record missing songs for Mphathisias</div>
                        </div>
                    </button>
                    <button type="button" class="ql-tile" @click="qlinkerSend('cmd:wishlist_view', 'My Wishlist')">
                        <div class="ql-tile-ico">📋</div>
                        <div>
                            <div class="ql-tile-title">My Wishlist</div>
                            <div class="ql-tile-desc">Review saved &amp; acquired music requests</div>
                        </div>
                    </button>
                </div>
            </div>

            <!-- Chat Turns Feed (Active Conversation / History) -->
            <div class="ql-messages" x-ref="qlMessagesEl" x-show="qlMessages.length > 1 || qlHistoryMode">
                <template x-for="(msg, mIdx) in qlMessages" :key="msg.id">
                    <div style="display:flex; flex-direction:column;">
                        <!-- User Bubble -->
                        <template x-if="msg.role === 'user'">
                            <div class="ql-turn-user" x-text="msg.text"></div>
                        </template>

                        <!-- Bot Bubble + Smart Flow / Track / Wishlist Cards + Quick Action Chips -->
                        <template x-if="msg.role !== 'user'">
                            <div class="ql-turn-bot">
                                <div class="ql-bot-bubble" x-text="msg.text"></div>

                                <!-- Unified Smart Predicted Flow Card Stack (Recommend Intent) -->
                                <template x-if="msg.intent === 'recommend' && msg.cards && msg.cards.length > 1">
                                    <div class="ql-flow-box">
                                        <div class="ql-flow-head">
                                            <span class="ql-flow-label">
                                                <span>✨</span>
                                                <span x-text="'Predicted Flow • ' + msg.cards.length + ' tracks'"></span>
                                            </span>
                                            <button type="button" class="ql-flow-play-btn" @click="qlinkerPlayFlow(msg.cards)">
                                                <span>▶ Play Full Flow</span>
                                            </button>
                                        </div>
                                        <template x-for="(card, cIdx) in msg.cards" :key="msg.id + '_flow_' + card.entity_id">
                                            <div class="ql-flow-row"
                                                 :class="{primary: cIdx === 0, playing: current && current.id === card.entity_id}"
                                                 @click="qlinkerPlayFlow(msg.cards, cIdx)">
                                                <div class="ql-flow-step-num" x-text="cIdx + 1"></div>
                                                <img class="ql-card-art" :src="card.art_url || ('art.php?id=' + encodeURIComponent(card.entity_id))" alt="" loading="lazy" />
                                                <div class="ql-card-info">
                                                    <div class="ql-card-title" x-text="card.title"></div>
                                                    <div class="ql-card-sub" x-text="card.subtitle"></div>
                                                    <div class="ql-flow-reason" x-show="card.flow_reason" x-text="'↳ ' + card.flow_reason"></div>
                                                </div>
                                                <span class="ql-card-badge pick" x-show="card.confidence" x-text="card.confidence + '%'"></span>
                                                <div class="track-actions" @click.stop>
                                                    <button type="button" class="row-btn-queue" @click="qlinkerQueueCard(card)" title="Queue Up Next">+</button>
                                                    <button type="button" class="row-btn-fav"
                                                            :class="{'is-fav': (qlTrackCache[card.entity_id] && qlTrackCache[card.entity_id].is_favorite == 1) || card.is_favorite == 1}"
                                                            @click="qlinkerFavoriteCard(card)" title="Toggle Favorite">
                                                        <span x-text="((qlTrackCache[card.entity_id] && qlTrackCache[card.entity_id].is_favorite == 1) || card.is_favorite == 1) ? '❤️' : '♡'"></span>
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                <!-- Standard Cards (Search, Random, Category, Single Track, Wishlist) -->
                                <template x-if="msg.cards && msg.cards.length > 0 && !(msg.intent === 'recommend' && msg.cards.length > 1)">
                                    <div class="ql-cards-col">
                                        <template x-for="card in msg.cards" :key="msg.id + '_' + card.entity_id + '_' + (card.telemetry_event_id || '')">
                                            <div>
                                                <!-- Track InstaPlay Card -->
                                                <template x-if="card.kind !== 'wishlist'">
                                                    <div class="ql-track-card"
                                                         :class="{playing: current && current.id === card.entity_id}"
                                                         @click="qlinkerInstaPlay(card)">
                                                        <button type="button" class="ql-card-play"
                                                                @click.stop="current && current.id === card.entity_id ? togglePlay() : qlinkerInstaPlay(card)"
                                                                x-text="(current && current.id === card.entity_id && isPlaying) ? '❚❚' : '▶'"></button>
                                                        <img class="ql-card-art" :src="card.art_url || ('art.php?id=' + encodeURIComponent(card.entity_id))" alt="" loading="lazy" />
                                                        <div class="ql-card-info">
                                                            <div class="ql-card-title" x-text="card.title"></div>
                                                            <div class="ql-card-sub" x-text="card.subtitle"></div>
                                                        </div>
                                                        <span class="ql-card-badge"
                                                              :class="{random: card.source_intent === 'random', pick: card.source_intent === 'recommend'}"
                                                              x-show="card.badge"
                                                              x-text="card.badge"></span>
                                                        <div class="track-actions" @click.stop>
                                                            <button type="button" class="row-btn-queue" @click="qlinkerQueueCard(card)" title="Queue Up Next">+</button>
                                                            <button type="button" class="row-btn-fav"
                                                                    :class="{'is-fav': (qlTrackCache[card.entity_id] && qlTrackCache[card.entity_id].is_favorite == 1) || card.is_favorite == 1}"
                                                                    @click="qlinkerFavoriteCard(card)" title="Toggle Favorite">
                                                                <span x-text="((qlTrackCache[card.entity_id] && qlTrackCache[card.entity_id].is_favorite == 1) || card.is_favorite == 1) ? '❤️' : '♡'"></span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>

                                                <!-- Wishlist Entry Card (Strict Manual Mphathisias Workflow) -->
                                                <template x-if="card.kind === 'wishlist'">
                                                    <div class="ql-wish-card" :class="{fetched: card.wishlist_status === 'fetched'}">
                                                        <div style="width:34px; height:34px; border-radius:10px; background:rgba(236,72,153,0.18); display:flex; align-items:center; justify-content:center; font-size:1rem; flex-shrink:0;"
                                                             x-text="card.wishlist_status === 'fetched' ? '✅' : '📌'"></div>
                                                        <div class="ql-card-info">
                                                            <div class="ql-card-title" x-text="card.title"></div>
                                                            <div class="ql-card-sub" x-text="card.subtitle"></div>
                                                        </div>
                                                        <a :href="mphathisiasLoadUrl(card.title, card.entity_id)" target="_blank" rel="noopener"
                                                           class="ql-mini-btn" style="border-color:rgba(236,72,153,0.45); color:#fbcfe8;"
                                                           title="Pre-fill MSpot Engine in Mphathisias Agents (manual fetch only)">
                                                            <span>🎵 Load ↗</span>
                                                        </a>
                                                        <button type="button" class="row-btn-fav"
                                                                @click="qlinkerSend('cmd:wishlist_delete:' + card.entity_id, 'Remove ' + card.title)"
                                                                title="Remove from Wishlist">✕</button>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                <!-- Quick Action Chips -->
                                <template x-if="mIdx === qlMessages.length - 1 && msg.chips && msg.chips.length > 0">
                                    <div class="ql-chips-wrap">
                                        <template x-for="chip in msg.chips" :key="chip.command + '_' + chip.label">
                                            <button type="button" class="ql-chip"
                                                    :class="{wish: chip.icon_key === 'wishlist_add', smart: chip.icon_key === 'recommend', menu: chip.command === 'menu:root'}"
                                                    @click="qlinkerSend(chip.command, chip.label)">
                                                <span x-text="qlinkerChipIcon(chip.icon_key)"></span>
                                                <span x-text="chip.label"></span>
                                            </button>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <!-- Airy Floating Bottom Composer Pill -->
            <div class="ql-composer-wrap">
                <form class="ql-composer-pill" @submit.prevent="qlinkerSend(qlInput)">
                    <button type="button" class="ql-mini-btn" style="border:none; background:rgba(168,85,247,0.16); color:#c084fc; padding:7px 10px;"
                            @click="qlinkerStartNewChat(true)" title="Return to QLinker Launchpad">
                        <span>⊞</span>
                    </button>
                    <input type="text" class="ql-composer-input" x-ref="qlInputEl"
                           x-model="qlInput"
                           :placeholder="qlinkerPlaceholder()"
                           autocomplete="off" />
                    <button type="submit" class="ql-send-btn" :disabled="qlBusy || !qlInput.trim()" title="Send (Enter)">↑</button>
                </form>
            </div>
        </section>

        <!-- Center Stage Mode 2: Top 60 Algorithmic Discovery Shelves (toggleable) -->
        <div class="top10-stage" x-show="showTop10Mode && !showQLinkerMode">
            <div class="top10-header-bar">
                <div>
                    <div style="font-size: 1.15rem; font-weight: 900; color: #fff;">✨ Top 60 Discovery</div>
                    <div style="font-size: 0.76rem; color: var(--muted);">8 randomized algorithmic shelves (up to 60 tracks each) — surface buried gems &amp; genre leaders</div>
                </div>
                <div style="display:flex; gap:8px;">
                    <button class="hdr-chip-btn" @click="loadTop10Shelves()" title="Re-roll Top 60 shelves">
                        <span>🔀 Shuffle Shelves</span>
                    </button>
                    <button class="hdr-chip-btn" @click="showTop10Mode = false">
                        <span>Now Playing →</span>
                    </button>
                </div>
            </div>

            <template x-for="shelf in top10Shelves" :key="shelf.id">
                <div x-show="shelf.tracks && shelf.tracks.length > 0">
                    <div class="top10-shelf-head">
                        <div>
                            <span class="top10-shelf-title" x-text="shelf.title"></span>
                            <span class="top10-shelf-sub" x-text="shelf.subtitle"></span>
                        </div>
                        <span style="font-size: 0.72rem; font-weight: 800; color: #a855f7;" x-text="shelf.tracks.length + ' / 60 ›'"></span>
                    </div>
                    <div class="top10-cards-row">
                        <template x-for="(st, idx) in shelf.tracks" :key="shelf.id + '_' + st.id">
                            <div class="top10-card" :class="{active: current && current.id === st.id}" @click="playTrackObject(st)">
                                <div class="top10-card-art-wrap">
                                    <img class="top10-card-art" :src="st.artUrl" alt="" loading="lazy" />
                                    <span class="top10-card-rank" x-text="'#' + (idx + 1)"></span>
                                    <button type="button" class="top10-card-play" @click.stop="playTrackObject(st)"
                                            x-text="(current && current.id === st.id && isPlaying) ? '❚❚' : '▶'"></button>
                                </div>
                                <div class="top10-card-title" x-text="st.title || st.name"></div>
                                <div class="top10-card-artist" x-text="st.artist || 'Local Music'"></div>
                                <div class="top10-card-foot">
                                    <span x-text="st.play_count ? (st.play_count + ' plays') : (st.category || 'other')"></span>
                                    <span @click.stop="toggleFavorite(st)" style="cursor:pointer;" x-text="st.is_favorite == 1 ? '❤️' : '♡'"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <!-- Center Stage Mode 3: Full-Bleed Zoomed Blurred Cover-Art Now Playing Canvas -->
        <div class="main-hero" x-show="!showTop10Mode && !showQLinkerMode">
            <div class="hero-cover-backdrop"
                 :class="{playing: isPlaying}"
                 x-show="current"
                 :style="current ? 'background-image:url(' + current.artUrl + ')' : ''"></div>
            <div class="hero-cover-scrim" x-show="current"></div>

            <div class="hero-top-toolbar" x-show="current">
                <span class="hero-source-pill" x-text="current ? sourceLabel(current.source) + ' • ' + (current.ext || 'MP3') : 'Ready'"></span>
                <div class="hero-top-actions">
                    <button class="hero-icon-pill" @click="addToUpNext(current)" title="Replay Next in Queue">
                        <span>+ Queue</span>
                    </button>
                    <button class="hero-icon-pill" :class="{'is-fav': current && current.is_favorite == 1}"
                            @click="current && toggleFavorite(current)" title="Toggle Favorite (F)">
                        <span x-text="current && current.is_favorite == 1 ? '❤️ Favorited' : '♡ Favorite'"></span>
                    </button>
                </div>
            </div>

            <div class="now-playing-hero" x-show="current">
                <div class="hero-title" x-text="current ? (current.title || current.name) : ''"></div>
                <div class="hero-artist" x-text="current ? (current.artist || 'Local Music') : ''"></div>
                <div class="hero-badges-row">
                    <span class="hero-stat-pill" x-show="current && current.play_count > 0"
                          x-text="'🔥 ' + (current ? current.play_count : 0) + ' plays'"></span>
                    <span class="hero-stat-pill" x-show="smartFlow" style="color: #e9d5ff; border-color: rgba(168,85,247,0.48);">
                        ✨ Smart Flow Active
                    </span>
                    <span class="hero-stat-pill" x-show="shuffle && !smartFlow" style="color: #c7d2fe; border-color: rgba(168,85,247,0.42);">
                        🔀 Shuffle Active
                    </span>
                    <span class="hero-stat-pill" x-show="upNextQueue.length > 0" style="color: #fde68a; border-color: rgba(245,158,11,0.45);"
                          x-text="'⏭ ' + upNextQueue.length + ' queued next'"></span>
                </div>
            </div>

            <template x-if="!current">
                <div class="empty-state">
                    <div style="font-size: 4rem;">🎵</div>
                    <div style="font-size: 1.15rem; font-weight: 700; color: #fff;">Okum Audio Engine Ready</div>
                    <div style="font-size: 0.85rem; max-width: 320px;">
                        Pick any track from your <span x-text="(counts.all || totalTracks).toLocaleString()"></span>-song library or hit Play to start Cosmic Shuffle.
                    </div>
                    <button class="btn-play-all-search" style="margin-top: 8px; padding: 9px 20px; font-size: 0.85rem;"
                            @click="startQuickShufflePlay()">
                        🔀 Shuffle Entire Library
                    </button>
                </div>
            </template>
        </div>

        <!-- Slide-Over Right Drawer: Interactive Up Next Queue + Recently Played -->
        <div class="queue-drawer-backdrop hdr-hide-mobile" x-show="showQueueDrawer" x-transition.opacity @click="showQueueDrawer = false" style="display: none;"></div>
        <aside class="main-right-deck queue-drawer" x-show="showQueueDrawer || currentTab === 'recent'" x-transition style="display: none;">
            <div class="deck-tabs">
                <button class="deck-tab-btn" :class="{active: rightDeckTab === 'queue'}" @click="rightDeckTab = 'queue'">
                    <span>⏭ Up Next</span>
                    <span x-show="upNextQueue.length > 0" x-text="'(' + upNextQueue.length + ')'" style="color: #d8b4fe;"></span>
                </button>
                <button class="deck-tab-btn" :class="{active: rightDeckTab === 'recent'}" @click="rightDeckTab = 'recent'">
                    <span>🕒 Recent</span>
                </button>
                <button type="button" class="hdr-hide-mobile" @click="showQueueDrawer = false"
                        style="background:transparent; border:none; color:#94a3b8; padding:0 10px; cursor:pointer; font-size:0.9rem;"
                        title="Close Drawer">✕</button>
            </div>

            <!-- TAB 1: UP NEXT PRIORITY QUEUE + POOL PREVIEW -->
            <div x-show="rightDeckTab === 'queue'" style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
                <div class="deck-sub-header">
                    <span x-text="upNextQueue.length > 0 ? 'Priority Queue (' + upNextQueue.length + ')' : 'Upcoming in Pool'"></span>
                    <button class="deck-clear-link" x-show="upNextQueue.length > 0" @click="clearUpNext()">Clear Queue</button>
                </div>

                <ul class="recent-list">
                    <template x-if="upNextQueue.length > 0">
                        <template x-for="(qTrack, qi) in upNextQueue" :key="qTrack.id + '_' + qi">
                            <li class="recent-item" @click="playQueuedTrackNow(qi)">
                                <div class="recent-num" style="background: rgba(245,158,11,0.2); color: #fbbf24;" x-text="qi + 1"></div>
                                <img class="recent-art" :src="qTrack.artUrl" alt="" loading="lazy" />
                                <div class="recent-info">
                                    <div class="recent-name" x-text="qTrack.title || qTrack.name"></div>
                                    <div class="recent-sub" x-text="qTrack.artist || 'Queued Next'"></div>
                                </div>
                                <button class="row-btn-fav" @click.stop="removeFromUpNext(qi)" title="Remove from Queue">✕</button>
                            </li>
                        </template>
                    </template>

                    <template x-if="upNextQueue.length === 0">
                        <template x-for="(uTrack, ui) in upcomingPoolPreview()" :key="uTrack.id">
                            <li class="recent-item" @click="playTrackObject(uTrack)">
                                <div class="recent-num" x-text="ui + 1"></div>
                                <img class="recent-art" :src="uTrack.artUrl" alt="" loading="lazy" />
                                <div class="recent-info">
                                    <div class="recent-name" x-text="uTrack.title || uTrack.name"></div>
                                    <div class="recent-sub" x-text="(uTrack.artist || 'Local Music') + (uTrack.play_count ? ' • ' + uTrack.play_count + ' plays' : '')"></div>
                                </div>
                                <button class="row-btn-queue" @click.stop="addToUpNext(uTrack)" title="Move to Priority Up Next">+</button>
                            </li>
                        </template>
                    </template>
                </ul>
            </div>

            <!-- TAB 2: RECENTLY PLAYED -->
            <div x-show="rightDeckTab === 'recent'" style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
                <div class="deck-sub-header">
                    <span>Recently Played</span>
                    <span x-text="recentTracks.length + ' tracks'"></span>
                </div>
                <ul class="recent-list">
                    <template x-if="recentTracks.length === 0">
                        <li style="padding: 20px; color: var(--muted); font-size: 0.82rem; text-align: center;">
                            Nothing played yet — pick a track!
                        </li>
                    </template>
                    <template x-for="(rTrack, ri) in recentTracks" :key="rTrack.id">
                        <li class="recent-item" @click="playTrackObject(rTrack)">
                            <div class="recent-num" x-text="ri + 1"></div>
                            <img class="recent-art" :src="rTrack.artUrl" alt="" loading="lazy" />
                            <div class="recent-info">
                                <div class="recent-name" x-text="rTrack.title || rTrack.name"></div>
                                <div class="recent-sub" x-text="(rTrack.artist || 'Local Music') + (rTrack.play_count ? ' • ' + rTrack.play_count + ' plays' : '')"></div>
                            </div>
                            <button class="row-btn-queue" @click.stop="addToUpNext(rTrack)" title="Add to Up Next">+</button>
                        </li>
                    </template>
                </ul>
            </div>
        </aside>
    </main>

    <!-- MOBILE NAVIGATION TABS -->
    <nav class="mobile-tabs">
        <button class="mobile-tab-btn" :class="{active: currentTab === 'library'}" @click="currentTab = 'library'">
            <span>📚</span>
            <span>Library</span>
        </button>
        <button class="mobile-tab-btn" :class="{active: currentTab === 'player'}" @click="currentTab = 'player'">
            <span>🎵</span>
            <span>Now Playing</span>
        </button>
        <button class="mobile-tab-btn" :class="{active: currentTab === 'recent'}" @click="currentTab = 'recent'">
            <span>⏭</span>
            <span x-text="upNextQueue.length > 0 ? 'Queue (' + upNextQueue.length + ')' : 'Queue / Recent'"></span>
        </button>
    </nav>

    <!-- BOTTOM PLAYER BAR -->
    <footer class="player-bar">
        <div class="player-left">
            <template x-for="curMini in (current ? [current] : [])" :key="curMini.id">
                <img class="mini-art" :src="curMini.artUrl" alt="" decoding="async" />
            </template>
            <div class="mini-info" x-show="current">
                <div class="mini-title" x-text="current ? (current.title || current.name) : ''"></div>
                <div class="mini-sub" x-text="current ? ((current.artist || 'Local Music') + (current.play_count ? ' • ' + current.play_count + ' plays' : '')) : ''"></div>
            </div>
            <button class="row-btn-fav" x-show="current"
                    :class="{'is-fav': current && current.is_favorite == 1}"
                    @click="current && toggleFavorite(current)" title="Toggle Favorite (F)">
                <span x-text="current && current.is_favorite == 1 ? '❤️' : '♡'"></span>
            </button>
        </div>

        <div class="player-center">
            <div class="controls">
                <button class="ctrl-btn" @click="toggleShuffle()" title="Shuffle (S)"
                        :class="{'ctrl-btn--active': shuffle}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/></svg>
                </button>
                <button class="ctrl-btn" @click="toggleSmartFlow()" title="Smart Flow — Mathematical Prediction Mode"
                        :class="{'ctrl-btn--smart': smartFlow}">
                    <span style="font-size: 0.85rem;">✨</span>
                </button>
                <button class="ctrl-btn" @click="prev()" title="Previous Track (P)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="19 20 9 12 19 4 19 20"/><line x1="5" y1="19" x2="5" y2="5"/></svg>
                </button>
                <button class="play-btn" @click="togglePlay()" :title="isPlaying ? 'Pause (Space)' : 'Play (Space)'">
                    <template x-if="!isPlaying">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                    </template>
                    <template x-if="isPlaying">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                    </template>
                </button>
                <button class="ctrl-btn" @click="next()" title="Next Track (N)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="5 4 15 12 5 20 5 4"/><line x1="19" y1="5" x2="19" y2="19"/></svg>
                </button>
                <button class="ctrl-btn" @click="cycleLoop()"
                        :class="{'ctrl-btn--active': loopMode !== 'none'}"
                        :title="loopMode === 'one' ? 'Loop: Repeat Track (L)' : loopMode === 'all' ? 'Loop: Repeat All (L)' : 'Loop: Off (L)'">
                    <span style="font-size: 0.78rem; font-weight: 800;" x-text="loopMode === 'one' ? '1x' : '🔁'"></span>
                </button>
            </div>
            <div class="progress-row">
                <span class="time-label" x-text="elapsed"></span>
                <input type="range" class="seek-bar" min="0" max="100" step="0.1" value="0"
                       x-ref="seekBar" @input="seek($event)" />
                <span class="time-label" x-text="duration"></span>
            </div>
        </div>

        <div class="player-right">
            <button type="button" class="dock-queue-btn hdr-hide-mobile"
                    :class="{active: showQueueDrawer}"
                    @click="showQueueDrawer = !showQueueDrawer"
                    title="Toggle Up Next & Recent Drawer (U)">
                <span>☰ Queue</span>
                <span class="dock-queue-count" x-show="upNextQueue.length > 0" x-text="upNextQueue.length"></span>
            </button>
            <button class="ctrl-btn" @click="toggleMute()" :title="isMuted ? 'Unmute (M)' : 'Mute (M)'">
                <span x-text="isMuted ? '🔇' : '🔉'"></span>
            </button>
            <input type="range" class="vol-bar" min="0" max="1" step="0.01" value="0.85"
                   x-ref="volBar" @input="setVolume($event)" />
        </div>
    </footer>

    <!-- OKUM FLOATING MINI PLAYER WIDGET (DRAGGABLE) -->
    <div class="floating-mini-pill" x-show="miniPlayerMode" x-ref="miniPill"
         @mousedown="startMiniDrag($event)" style="display: none;">
        <div class="mini-grip" title="Drag Okum Mini Player anywhere">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
        </div>
        <img class="mini-pill-art" :src="current ? current.artUrl : 'art.php?id=default'" alt="" />
        <div class="mini-pill-text">
            <div class="mini-pill-title" x-text="current ? (current.title || current.name) : 'No track playing'"></div>
            <div class="mini-pill-artist" x-text="current ? ((current.artist || 'Local Music') + (current.play_count ? ' • ' + current.play_count + ' plays' : '')) : 'Quick Play • Ready'"></div>
        </div>
        <button class="mini-pill-btn" @mousedown.stop @click="prev()" title="Previous Track">⏮</button>
        <button class="mini-pill-play" @mousedown.stop @click="togglePlay()" title="Play / Pause">
            <span x-text="isPlaying ? '⏸' : '▶'"></span>
        </button>
        <button class="mini-pill-btn" @mousedown.stop @click="next()" title="Next Track">⏭</button>
        <button class="mini-pill-btn" @mousedown.stop @click="miniPlayerMode = false" title="Expand Full Window">⤢</button>
    </div>

    <!-- NATIVE ANDROID APP DOWNLOAD / QR MODAL -->
    <div x-show="showAppModal" x-cloak
         @keydown.escape.window="showAppModal = false"
         style="position: fixed; inset: 0; z-index: 9999; background: rgba(5,8,16,0.85); backdrop-filter: blur(12px); display: flex; align-items: center; justify-content: center; padding: 20px;"
         @click.self="showAppModal = false">
        <div style="background: rgba(16,21,37,0.98); border: 1px solid rgba(168,85,247,0.45); border-radius: 22px; max-width: 580px; width: 100%; padding: 24px 26px; box-shadow: 0 25px 60px rgba(0,0,0,0.85), 0 0 30px rgba(168,85,247,0.18); position: relative; color: #fff;">
            <button @click="showAppModal = false" style="position: absolute; top: 16px; right: 16px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #fff; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; font-size: 1rem; display: flex; align-items: center; justify-content: center;">✕</button>
            
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                <div style="width: 44px; height: 44px; border-radius: 12px; background: linear-gradient(135deg, #a855f7, #ec4899); display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">📱</div>
                <div>
                    <h3 style="font-size: 1.25rem; font-weight: 800; margin: 0; color: #fff;">MSpot Native Android App</h3>
                    <div style="font-size: 0.78rem; color: #34d399; font-weight: 700; margin-top: 2px;">● 100% Local Wi-Fi • Zero Cloud • Smart Rolling Cache</div>
                </div>
            </div>

            <div style="display: flex; gap: 20px; align-items: center; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; padding: 16px; margin-bottom: 16px; flex-wrap: wrap;">
                <div style="width: 130px; height: 130px; background: #fff; border-radius: 12px; padding: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;"
                     x-html="appModalApk && appModalApk.qr_svg ? appModalApk.qr_svg : '<div style=\'color:#111;font-size:0.75rem;font-weight:700;text-align:center;\'>Generating QR...</div>'">
                </div>
                <div style="flex: 1; min-width: 200px;">
                    <div style="font-size: 0.88rem; font-weight: 800; color: #e9d5ff; margin-bottom: 4px;">Galaxy A17 1-Tap Install</div>
                    <div style="font-size: 0.78rem; color: #9ca3af; line-height: 1.45; margin-bottom: 12px;">
                        Scan this QR with your phone camera to download the APK directly over local Wi-Fi, or download directly below:
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <a href="/mspot/download_apk.php" style="text-decoration: none; padding: 8px 14px; border-radius: 10px; font-size: 0.8rem; font-weight: 800; background: #a855f7; color: #fff; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(168,85,247,0.35);">
                            <span>⬇ Download APK (v1.5)</span>
                        </a>
                        <button type="button" @click="navigator.clipboard && navigator.clipboard.writeText(appModalApk ? appModalApk.url : window.location.origin + '/mspot/download_apk.php'); toast('APK link copied!')" style="padding: 8px 12px; border-radius: 10px; font-size: 0.78rem; font-weight: 700; background: rgba(255,255,255,0.06); color: #e5e7eb; border: 1px solid rgba(255,255,255,0.14); cursor: pointer;">
                            📋 Copy Link
                        </button>
                    </div>
                </div>
            </div>

            <div style="font-size: 0.8rem; color: #cbd5e1; line-height: 1.5;">
                <div style="font-weight: 800; color: #a855f7; text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.05em; margin-bottom: 6px;">How It Connects:</div>
                <div style="display: flex; flex-direction: column; gap: 6px;">
                    <div>• <strong>Auto-Radar Discovery:</strong> Finds the laptop automatically even if router DHCP IP changes.</div>
                    <div>• <strong>1-Time Password Pairing:</strong> Enter password once on setup; your phone gets a permanent 256-bit token.</div>
                    <div>• <strong>Smart Rolling Cache:</strong> Automatically caches the songs you stream + upcoming queue so you are never left without music.</div>
                    <div>• <strong>1-Tap Offline Pinning:</strong> Pin any song, folder, or Favorites for 100% offline playback.</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Mobile Reviews Modal (Synced from MSpot Mobile APK) -->
    <div x-show="showReviewsModal" x-cloak @click.self="showReviewsModal = false"
         style="position: fixed; inset: 0; background: rgba(4,6,14,0.82); backdrop-filter: blur(8px); z-index: 95; display: flex; align-items: center; justify-content: center; padding: 18px;">
        <div style="width: 100%; max-width: 620px; max-height: 82vh; display: flex; flex-direction: column; background: #0f1323; border: 1px solid rgba(251,191,36,0.35); border-radius: 20px; padding: 20px; box-shadow: 0 24px 60px rgba(0,0,0,0.65);">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                <div>
                    <div style="font-size: 1.05rem; font-weight: 900; color: #fff;">⭐ Mobile App Reviews</div>
                    <div style="font-size: 0.76rem; color: #9ca3af;"
                         x-text="reviewsData.total ? (reviewsData.avg_rating + ' ★ average across ' + reviewsData.total + ' synced review(s)') : 'Synced from MSpot Android Bridge'"></div>
                </div>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" @click="loadMobileReviews()" style="padding: 6px 10px; border-radius: 9px; font-size: 0.74rem; font-weight: 700; background: rgba(255,255,255,0.06); color: #e5e7eb; border: 1px solid rgba(255,255,255,0.12); cursor: pointer;">↻ Refresh</button>
                    <button type="button" @click="showReviewsModal = false" style="width: 30px; height: 30px; border-radius: 9px; background: rgba(255,255,255,0.08); color: #fff; border: none; cursor: pointer; font-size: 1rem;">✕</button>
                </div>
            </div>
            <div style="overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 10px; padding-right: 4px;">
                <template x-if="!reviewsData.reviews || reviewsData.reviews.length === 0">
                    <div style="padding: 28px; text-align: center; color: #9ca3af; font-size: 0.84rem; background: rgba(0,0,0,0.25); border-radius: 14px; border: 1px solid rgba(255,255,255,0.06);">
                        No mobile reviews synced yet. Open the ⭐ Feedback page in MSpot Android to submit feedback!
                    </div>
                </template>
                <template x-for="rev in (reviewsData.reviews || [])" :key="rev.id">
                    <div style="background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; padding: 12px 14px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span style="color: #fbbf24; font-size: 0.85rem; letter-spacing: 1px;" x-text="'★'.repeat(rev.rating || 5) + '☆'.repeat(Math.max(0, 5 - (rev.rating || 5)))"></span>
                                <span style="font-size: 0.68rem; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: rgba(168,85,247,0.18); color: #d8b4fe;" x-text="rev.topic || 'General'"></span>
                            </div>
                            <span style="font-size: 0.7rem; color: #9ca3af;" x-text="(rev.device_name || 'Android') + (rev.app_version ? ' • v' + rev.app_version : '')"></span>
                        </div>
                        <div style="font-size: 0.84rem; color: #f3f4f6; line-height: 1.45; white-space: pre-wrap;" x-text="rev.message"></div>
                        <div style="font-size: 0.68rem; color: #6b7280; margin-top: 6px;" x-text="rev.created_at"></div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <audio id="audio-el" x-ref="audio" preload="metadata" crossorigin="anonymous"></audio>
</div>

<script>
function mspot() {
    return {
        // Library & Pagination State
        tracks: [],
        playbackPool: [],
        recentTracks: [],
        counts: { all: 0, favorites: 0, most_played: 0, recent: 0, ssd: 0, ets2: 0, downloads: 0, music: 0, categories: {} },
        categoryList: [
            { id: 'pop', label: 'Pop' },
            { id: 'hiphop', label: 'Hip-Hop' },
            { id: 'trap', label: 'Trap' },
            { id: 'gospel', label: 'Gospel' },
            { id: 'amapiano', label: 'Amapiano' },
            { id: 'country', label: 'Country' },
            { id: 'traditional zimbabwe', label: 'Trad. Zim' },
            { id: 'other', label: 'Other' }
        ],
        showTop10Mode: false,
        top10Shelves: [],
        showReviewsModal: false,
        showToolsMenu: false,
        showQueueDrawer: false,
        sidebarCollapsed: false,
        reviewsData: { total: 0, avg_rating: 0, reviews: [] },
        showQLinkerMode: false,
        qlSessionId: '',
        qlStep: 'root',
        qlInput: '',
        qlBusy: false,
        qlHistoryMode: false,
        qlShowHistory: false,
        qlMessages: [],
        qlSessions: [],
        qlTrackCache: {},
        qlExcludeIds: [],
        continuousQLinkerShuffle: false,
        query: '',
        activeFilter: 'all',
        page: 1,
        pages: 1,
        limit: 50,
        totalTracks: 0,
        isRescanning: false,

        // Okum Playback Engine State
        current: null,
        isPlaying: false,
        loopMode: 'all', // Okum default: 'all' | 'one' | 'none'
        shuffle: false,
        smartFlow: false,
        smartFlowBusy: false,
        upNextQueue: [],
        historyStack: [],
        isSinglePlay: false,
        statusText: 'Ready',
        toastMsg: '',
        _toastTimer: null,

        // UI & Extra Features State
        currentTab: 'library',
        rightDeckTab: 'queue',
        miniPlayerMode: false,
        showAppModal: false,
        appModalApk: null,
        elapsed: '0:00',
        duration: '0:00',
        isMuted: false,
        lastVolume: 0.85,

        // Web Audio Booster / Bass EQ
        audioCtx: null,
        gainNode: null,
        bassNode: null,
        audioBoostMode: 'normal', // 'normal' | 'boost150' | 'boost200' | 'bass'

        // Sleep Timer
        sleepTimerMinutes: 0,
        sleepTimerEndTs: 0,
        sleepTimerRemainingStr: '',
        _sleepInterval: null,

        // Mini Player Dragging
        _draggingMini: false,
        _dragOffsetX: 0,
        _dragOffsetY: 0,
        _lastPosSync: 0,

        boot() {
            const audio = this.$refs.audio;
            audio.volume = 0.85;

            this.loadLibraryPage(1);
            this.refreshPlaybackPool();
            this.registerMediaSessionHandlers();

            audio.addEventListener('timeupdate', () => {
                if (!audio.duration) return;
                const p = (audio.currentTime / audio.duration) * 100;
                if (this.$refs.seekBar) this.$refs.seekBar.value = p;
                this.elapsed = this.fmt(audio.currentTime);
                this.duration = this.fmt(audio.duration);
                const now = Date.now();
                if (now - this._lastPosSync > 1000) {
                    this._lastPosSync = now;
                    this.updateMediaPositionState();
                }
            });

            audio.addEventListener('loadedmetadata', () => {
                if (!audio.duration || !this.current) return;
                this.duration = this.fmt(audio.duration);
                this.updateMediaSession();
                this.updateMediaPositionState();
                const durMs = Math.round(audio.duration * 1000);
                if (durMs > 0 && (!this.current.duration || this.current.duration === 0)) {
                    this.current.duration = durMs;
                    fetch('api.php?action=duration', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id: this.current.id, duration: durMs })
                    }).catch(() => {});
                }
            });

            audio.addEventListener('seeked', () => {
                this.updateMediaPositionState();
            });

            audio.addEventListener('ended', () => {
                if (this.sleepTimerMinutes === -1) {
                    // End of track sleep timer
                    this.sleepTimerMinutes = 0;
                    if ('mediaSession' in navigator) navigator.mediaSession.playbackState = 'paused';
                    this.showToast('Sleep timer reached end of track');
                    return;
                }
                if (this.loopMode === 'one') {
                    audio.currentTime = 0;
                    audio.play();
                } else {
                    this.next();
                }
            });

            audio.addEventListener('pause', () => {
                this.isPlaying = false;
                if (this.current) this.statusText = 'Paused';
                if ('mediaSession' in navigator) {
                    navigator.mediaSession.playbackState = 'paused';
                }
                this.updateMediaPositionState();
            });

            audio.addEventListener('play', () => {
                this.isPlaying = true;
                this.statusText = 'Playing';
                if ('mediaSession' in navigator) {
                    navigator.mediaSession.playbackState = 'playing';
                }
                this.updateMediaSession();
                this.updateMediaPositionState();
            });

            audio.addEventListener('playing', () => {
                this.isPlaying = true;
                this.statusText = 'Playing';
                if ('mediaSession' in navigator) {
                    navigator.mediaSession.playbackState = 'playing';
                }
                this.updateMediaSession();
                this.updateMediaPositionState();
            });

            audio.addEventListener('error', () => {
                // Okum Safety Check: Auto-skip unreadable/missing media
                if (this.current) {
                    this.statusText = 'File Skipped';
                    this.showToast(`Skipped unavailable track: ${this.current.title || this.current.name}`);
                    setTimeout(() => this.next(), 350);
                }
            });

            // Keyboard & Hardware Headphone / Media Key Shortcuts
            window.addEventListener('keydown', (e) => {
                // Always honor hardware headphone / Bluetooth / keyboard media keys even when an input is focused
                if (e.key === 'MediaPlayPause' || e.code === 'MediaPlayPause') {
                    e.preventDefault();
                    this.togglePlay();
                    return;
                }
                if (e.key === 'MediaPlay') {
                    e.preventDefault();
                    if (!this.isPlaying) this.togglePlay();
                    return;
                }
                if (e.key === 'MediaPause') {
                    e.preventDefault();
                    if (this.isPlaying) this.togglePlay();
                    return;
                }
                if (e.key === 'MediaTrackNext' || e.code === 'MediaTrackNext') {
                    e.preventDefault();
                    this.next();
                    return;
                }
                if (e.key === 'MediaTrackPrevious' || e.code === 'MediaTrackPrevious') {
                    e.preventDefault();
                    this.prev();
                    return;
                }
                if (e.key === 'MediaStop' || e.code === 'MediaStop') {
                    e.preventDefault();
                    audio.pause();
                    audio.currentTime = 0;
                    this.isPlaying = false;
                    this.statusText = 'Ready';
                    if ('mediaSession' in navigator) navigator.mediaSession.playbackState = 'paused';
                    return;
                }

                if (['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName)) {
                    if (e.key === 'Escape') {
                        document.activeElement.blur();
                    }
                    return;
                }
                if (e.code === 'Space') {
                    e.preventDefault();
                    this.togglePlay();
                } else if (e.key === 'n' || e.key === 'N') {
                    e.preventDefault();
                    this.next();
                } else if (e.key === 'p' || e.key === 'P') {
                    e.preventDefault();
                    this.prev();
                } else if (e.key === 's' || e.key === 'S') {
                    e.preventDefault();
                    this.toggleShuffle();
                } else if (e.key === 'l' || e.key === 'L') {
                    e.preventDefault();
                    this.cycleLoop();
                } else if (e.key === 'f' || e.key === 'F') {
                    e.preventDefault();
                    if (this.current) this.toggleFavorite(this.current);
                } else if (e.key === 'm' || e.key === 'M') {
                    e.preventDefault();
                    this.toggleMute();
                } else if (e.key === 'q' || e.key === 'Q') {
                    e.preventDefault();
                    this.toggleQLinkerView();
                } else if (e.key === 'b' || e.key === 'B') {
                    e.preventDefault();
                    this.sidebarCollapsed = !this.sidebarCollapsed;
                } else if (e.key === 'u' || e.key === 'U') {
                    e.preventDefault();
                    this.showQueueDrawer = !this.showQueueDrawer;
                } else if (e.key === '/') {
                    e.preventDefault();
                    document.getElementById('mspotSearchInput')?.focus();
                } else if (e.code === 'ArrowRight' && audio.duration) {
                    e.preventDefault();
                    audio.currentTime = Math.min(audio.duration, audio.currentTime + 5);
                } else if (e.code === 'ArrowLeft' && audio.duration) {
                    e.preventDefault();
                    audio.currentTime = Math.max(0, audio.currentTime - 5);
                }
            });

            // Global drag listeners for Floating Mini Player
            window.addEventListener('mousemove', (e) => this.onMiniDragMove(e));
            window.addEventListener('mouseup', () => { this._draggingMini = false; });
        },

        showToast(msg) {
            this.toastMsg = msg;
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => { this.toastMsg = ''; }, 2600);
        },

        loadLibraryPage(targetPage = 1) {
            this.page = targetPage;
            const params = new URLSearchParams({
                action: 'library',
                q: this.query.trim(),
                filter: this.activeFilter,
                page: this.page,
                limit: this.limit
            });

            fetch('api.php?' + params.toString())
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) return;
                    this.tracks = data.tracks || [];
                    if (data.recent) this.recentTracks = data.recent;
                    this.totalTracks = data.total || 0;
                    this.page = data.page || 1;
                    this.pages = data.pages || 1;
                    if (data.counts) this.counts = data.counts;
                })
                .catch(err => console.error('Library load error:', err));
        },

        refreshPlaybackPool(customQuery = '', customFilter = '') {
            const params = new URLSearchParams({
                action: 'pool',
                q: customQuery,
                filter: customFilter || this.activeFilter
            });
            return fetch('api.php?' + params.toString())
                .then(r => r.json())
                .then(data => {
                    if (data.ok && Array.isArray(data.tracks)) {
                        this.playbackPool = data.tracks;
                    }
                    return this.playbackPool;
                })
                .catch(() => []);
        },

        onSearchInput() {
            this.loadLibraryPage(1);
        },

        clearSearch() {
            this.query = '';
            this.loadLibraryPage(1);
        },

        // Okum 1-Tap Filter & 1-Tap Clear
        setFilter(filterName) {
            if (this.activeFilter === filterName && filterName !== 'all') {
                this.activeFilter = 'all';
            } else {
                this.activeFilter = filterName;
            }
            this.loadLibraryPage(1);
            this.refreshPlaybackPool('', this.activeFilter);
        },

        prevPage() {
            if (this.page > 1) {
                this.loadLibraryPage(this.page - 1);
                if (this.$refs.trackListEl) this.$refs.trackListEl.scrollTop = 0;
            }
        },

        nextPage() {
            if (this.page < this.pages) {
                this.loadLibraryPage(this.page + 1);
                if (this.$refs.trackListEl) this.$refs.trackListEl.scrollTop = 0;
            }
        },

        // Okum Smart Search Play vs Full Library Play
        selectTrackFromList(track) {
            if (this.query.trim().length > 0) {
                // Single search result requested: plays once, then seamlessly continues via library shuffle!
                this.isSinglePlay = true;
                this.continuousQLinkerShuffle = true;
                this.playTrackObject(track);
            } else {
                this.isSinglePlay = false;
                this.continuousQLinkerShuffle = false;
                if (!this.playbackPool.length) {
                    this.refreshPlaybackPool('', this.activeFilter).then(() => {
                        this.playTrackObject(track);
                    });
                } else {
                    this.playTrackObject(track);
                }
            }
        },

        playAllSearchResults() {
            const q = this.query.trim();
            if (!q) return;
            this.isSinglePlay = false;
            this.refreshPlaybackPool(q, this.activeFilter).then(pool => {
                if (pool && pool.length > 0) {
                    this.showToast(`Playing all ${pool.length} search results`);
                    this.playTrackObject(pool[0]);
                }
            });
        },

        startQuickShufflePlay() {
            this.shuffle = true;
            const pool = this.playbackPool.length ? this.playbackPool : this.tracks;
            if (!pool.length) return;
            const rnd = pool[Math.floor(Math.random() * pool.length)];
            this.playTrackObject(rnd);
        },

        playTrackObject(track) {
            if (!track) return;
            this.current = track;
            const audio = this.$refs.audio;
            audio.src = track.url;
            this.updateMediaSession();
            audio.play().then(() => {
                this.isPlaying = true;
                this.statusText = 'Playing';
                if ('mediaSession' in navigator) {
                    navigator.mediaSession.playbackState = 'playing';
                }
                this.updateMediaSession();
                this.updateMediaPositionState();
            }).catch(() => {});

            // Record play in SQLite & verify file exists on disk
            fetch('api.php?action=play', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: track.id })
            })
            .then(r => r.json())
            .then(res => {
                if (res.missing) {
                    this.showToast(res.error || 'Track file missing, skipping...');
                    this.loadLibraryPage(this.page);
                    this.next();
                    return;
                }
                if (res.ok && res.track) {
                    this.current.play_count = res.play_count;
                    if (res.counts) this.counts = res.counts;

                    // Update row play count in current page & pool
                    const row = this.tracks.find(t => t.id === track.id);
                    if (row) row.play_count = res.play_count;
                    const pRow = this.playbackPool.find(t => t.id === track.id);
                    if (pRow) pRow.play_count = res.play_count;

                    // Update recent list
                    this.recentTracks = [res.track, ...this.recentTracks.filter(r => r.id !== track.id)].slice(0, 25);
                }
            })
            .catch(() => {});
        },

        // Okum Up Next Priority Queue
        addToUpNext(track) {
            if (!track) return;
            this.upNextQueue.push({ ...track });
            this.showToast(`Added "${track.title || track.name}" to Up Next (${this.upNextQueue.length})`);
        },

        removeFromUpNext(idx) {
            this.upNextQueue.splice(idx, 1);
        },

        clearUpNext() {
            this.upNextQueue = [];
            this.showToast('Cleared Up Next queue');
        },

        playQueuedTrackNow(idx) {
            const item = this.upNextQueue.splice(idx, 1)[0];
            if (item) this.playTrackObject(item);
        },

        upcomingPoolPreview() {
            const pool = this.playbackPool.length ? this.playbackPool : this.tracks;
            if (!pool.length) return [];
            if (!this.current) return pool.slice(0, 15);
            const idx = pool.findIndex(t => t.id === this.current.id);
            if (idx === -1) return pool.slice(0, 15);
            return pool.slice(idx + 1, idx + 16);
        },

        // Okum Favorite Bookmark Toggle
        toggleFavorite(track) {
            if (!track) return;
            fetch('api.php?action=favorite', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: track.id })
            })
            .then(r => r.json())
            .then(res => {
                if (!res.ok) return;
                const favVal = res.is_favorite;
                track.is_favorite = favVal;
                if (this.current && this.current.id === track.id) {
                    this.current.is_favorite = favVal;
                }
                const row = this.tracks.find(t => t.id === track.id);
                if (row) row.is_favorite = favVal;
                const pRow = this.playbackPool.find(t => t.id === track.id);
                if (pRow) pRow.is_favorite = favVal;
                if (res.counts) this.counts = res.counts;

                if (this.activeFilter === 'favorites' && favVal === 0) {
                    this.loadLibraryPage(this.page);
                }
            })
            .catch(() => {});
        },

        togglePlay() {
            const audio = this.$refs.audio;
            if (!this.current) {
                const first = this.tracks[0] || this.playbackPool[0];
                if (first) this.playTrackObject(first);
                return;
            }
            if (this.isPlaying) {
                audio.pause();
            } else {
                audio.play();
            }
        },

        toggleShuffle() {
            this.shuffle = !this.shuffle;
            if (this.shuffle) this.smartFlow = false;
            this.showToast(this.shuffle ? '🔀 Shuffle Enabled' : 'Sequential Playback Enabled');
        },

        toggleSmartFlow() {
            this.smartFlow = !this.smartFlow;
            if (this.smartFlow) this.shuffle = false;
            this.showToast(this.smartFlow ? '✨ Smart Flow Active — Predicting Next Songs' : 'Smart Flow Off');
        },

        cycleLoop() {
            const modes = ['all', 'one', 'none'];
            this.loopMode = modes[(modes.indexOf(this.loopMode) + 1) % modes.length];
            const labels = { all: 'Repeat All', one: 'Repeat One Track', none: 'Loop Off' };
            this.showToast(`Loop Mode: ${labels[this.loopMode]}`);
        },

        // Okum Next Track Engine: 1. Up Next Queue -> 2. Smart Flow Prediction -> 3. Single-Search Resume -> 4. Cosmic Shuffle -> 5. Sequential
        next() {
            // 1. Check Up Next Priority Queue first
            if (this.upNextQueue.length > 0) {
                const nextQueued = this.upNextQueue.shift();
                this.playTrackObject(nextQueued);
                return;
            }

            // 2. Smart Flow Mathematical Predictor Mode (calls server smart_recommender via qlinker_query)
            if (this.smartFlow && !this.smartFlowBusy) {
                this.smartFlowBusy = true;
                const exclude = this.historyStack.slice(-15).map(t => t.id);
                if (this.current?.id) exclude.push(this.current.id);
                fetch('api.php?action=qlinker_query', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        session_id: this.qlSessionId || ('sf_' + Date.now()),
                        command: 'cmd:recommend',
                        current_track_id: this.current ? this.current.id : '',
                        exclude_ids: exclude
                    })
                })
                .then(r => r.json())
                .then(res => {
                    this.smartFlowBusy = false;
                    const cards = res?.bot?.cards || [];
                    const firstTrackId = cards[0]?.entity_id;
                    const tMap = res?.tracks || {};
                    const picked = firstTrackId ? tMap[firstTrackId] : null;
                    if (picked) {
                        if (this.current) {
                            this.historyStack.push(this.current);
                            if (this.historyStack.length > 50) this.historyStack.shift();
                        }
                        this.playTrackObject(picked);
                    } else {
                        this.smartFlow = false;
                        this.shuffle = true;
                        this.next();
                    }
                })
                .catch(() => {
                    this.smartFlowBusy = false;
                    const pool = this.playbackPool.length ? this.playbackPool : this.tracks;
                    if (pool.length) this.playTrackObject(pool[Math.floor(Math.random() * pool.length)]);
                });
                return;
            }

            // 2. If finished a single search-result or QLinker InstaPlay track, guarantee full library pool
            if (this.isSinglePlay) {
                this.isSinglePlay = false;
                if (this.playbackPool.length < Math.min(20, this.counts.all || 20)) {
                    this.refreshPlaybackPool('', 'all').then(() => this.next());
                    return;
                }
            }

            const pool = this.playbackPool.length ? this.playbackPool : this.tracks;
            if (!pool.length) return;

            // 3. True Cosmic Shuffle with Artist Diversification & History Stack
            // "The Music Never Stops": tracks launched via QLinker or Search always keep shuffling across the library.
            if (this.shuffle || this.continuousQLinkerShuffle) {
                if (this.current) {
                    this.historyStack.push(this.current);
                    if (this.historyStack.length > 50) this.historyStack.shift();
                }

                if (pool.length <= 1) {
                    this.playTrackObject(pool[0]);
                    return;
                }

                const currId = this.current ? this.current.id : null;
                const currArtist = (this.current?.artist || '').trim().toLowerCase();
                let candidates = pool.filter(t => t.id !== currId);

                if (candidates.length > 10 && currArtist && currArtist !== 'local music') {
                    const diffArtist = candidates.filter(t => (t.artist || '').trim().toLowerCase() !== currArtist);
                    if (diffArtist.length > 0) candidates = diffArtist;
                }

                const chosen = candidates[Math.floor(Math.random() * candidates.length)];
                this.playTrackObject(chosen);
                return;
            }

            // 4. Sequential Order
            const idx = pool.findIndex(t => this.current && t.id === this.current.id);
            const nextIdx = idx + 1;
            if (nextIdx < pool.length) {
                this.playTrackObject(pool[nextIdx]);
            } else if (this.loopMode === 'all' || this.loopMode === 'one') {
                this.playTrackObject(pool[0]);
            } else {
                this.$refs.audio.pause();
            }
        },

        // Okum Previous Track Engine: >3s rewinds to 0:00; Shuffle pops from actual historyStack
        prev() {
            const audio = this.$refs.audio;
            if (audio && audio.currentTime > 3) {
                audio.currentTime = 0;
                return;
            }

            if (this.shuffle && this.historyStack.length > 0) {
                const prevHeard = this.historyStack.pop();
                this.playTrackObject(prevHeard);
                return;
            }

            const pool = this.playbackPool.length ? this.playbackPool : this.tracks;
            if (!pool.length) return;

            const idx = pool.findIndex(t => this.current && t.id === this.current.id);
            let prevIdx = idx - 1;
            if (prevIdx < 0) {
                prevIdx = (this.loopMode === 'all' || this.loopMode === 'one') ? (pool.length - 1) : 0;
            }
            this.playTrackObject(pool[prevIdx]);
        },

        seek(e) {
            const audio = this.$refs.audio;
            if (audio.duration) {
                audio.currentTime = (e.target.value / 100) * audio.duration;
            }
        },

        setVolume(e) {
            const val = parseFloat(e.target.value);
            this.$refs.audio.volume = val;
            this.isMuted = (val === 0);
            if (val > 0) this.lastVolume = val;
        },

        toggleMute() {
            const audio = this.$refs.audio;
            if (this.isMuted) {
                this.isMuted = false;
                audio.volume = this.lastVolume || 0.85;
                if (this.$refs.volBar) this.$refs.volBar.value = audio.volume;
            } else {
                this.lastVolume = audio.volume || 0.85;
                this.isMuted = true;
                audio.volume = 0;
                if (this.$refs.volBar) this.$refs.volBar.value = 0;
            }
        },

        // Rescan Library (Okum Parity)
        rescanLibrary() {
            if (this.isRescanning) return;
            this.isRescanning = true;
            this.statusText = 'Scanning...';
            fetch('api.php?action=rescan', { method: 'POST' })
                .then(r => r.json())
                .then(res => {
                    this.isRescanning = false;
                    this.statusText = this.isPlaying ? 'Playing' : 'Ready';
                    if (res.ok) {
                        if (res.counts) this.counts = res.counts;
                        this.loadLibraryPage(1);
                        this.refreshPlaybackPool(this.query.trim(), this.activeFilter);
                        this.showToast(`Library synced: ${(res.total || 0).toLocaleString()} tracks`);
                    }
                })
                .catch(() => {
                    this.isRescanning = false;
                    this.statusText = 'Ready';
                });
        },

        // Web Audio API Master Booster & Bass Boost
        initWebAudio() {
            if (this.audioCtx) return;
            try {
                const AudioContextClass = window.AudioContext || window.webkitAudioContext;
                this.audioCtx = new AudioContextClass();
                const src = this.audioCtx.createMediaElementSource(this.$refs.audio);
                this.bassNode = this.audioCtx.createBiquadFilter();
                this.bassNode.type = 'lowshelf';
                this.bassNode.frequency.value = 115;
                this.bassNode.gain.value = 0;

                this.gainNode = this.audioCtx.createGain();
                this.gainNode.gain.value = 1.0;

                src.connect(this.bassNode);
                this.bassNode.connect(this.gainNode);
                this.gainNode.connect(this.audioCtx.destination);
                this.applyAudioBoostNodeValues();
            } catch (e) {
                console.warn('WebAudio init deferred:', e);
            }
        },

        cycleAudioBoost() {
            this.initWebAudio();
            if (this.audioCtx && this.audioCtx.state === 'suspended') {
                this.audioCtx.resume();
            }
            const order = ['normal', 'boost150', 'boost200', 'bass'];
            this.audioBoostMode = order[(order.indexOf(this.audioBoostMode) + 1) % order.length];
            this.applyAudioBoostNodeValues();
            this.showToast(`Audio Mode: ${this.audioBoostLabel()}`);
        },

        applyAudioBoostNodeValues() {
            if (!this.gainNode || !this.bassNode) return;
            if (this.audioBoostMode === 'normal') {
                this.gainNode.gain.value = 1.0;
                this.bassNode.gain.value = 0;
            } else if (this.audioBoostMode === 'boost150') {
                this.gainNode.gain.value = 1.5;
                this.bassNode.gain.value = 0;
            } else if (this.audioBoostMode === 'boost200') {
                this.gainNode.gain.value = 2.0;
                this.bassNode.gain.value = 0;
            } else if (this.audioBoostMode === 'bass') {
                this.gainNode.gain.value = 1.25;
                this.bassNode.gain.value = 7.5;
            }
        },

        audioBoostLabel() {
            if (this.audioBoostMode === 'boost150') return 'Boost 150%';
            if (this.audioBoostMode === 'boost200') return 'Boost 200%';
            if (this.audioBoostMode === 'bass') return 'Bass Boost';
            return '100%';
        },

        // Sleep Timer
        cycleSleepTimer() {
            const opts = [0, 15, 30, 60, -1]; // -1 = End of current track
            const nextOpt = opts[(opts.indexOf(this.sleepTimerMinutes) + 1) % opts.length];
            this.sleepTimerMinutes = nextOpt;
            clearInterval(this._sleepInterval);

            if (nextOpt === 0) {
                this.sleepTimerRemainingStr = '';
                this.showToast('Sleep Timer Off');
            } else if (nextOpt === -1) {
                this.sleepTimerRemainingStr = 'End of Track';
                this.showToast('Sleep Timer: Stop at End of Track');
            } else {
                this.sleepTimerEndTs = Date.now() + nextOpt * 60 * 1000;
                this.updateSleepCountdown();
                this._sleepInterval = setInterval(() => this.updateSleepCountdown(), 1000);
                this.showToast(`Sleep Timer set for ${nextOpt} minutes`);
            }
        },

        updateSleepCountdown() {
            const rem = Math.max(0, Math.floor((this.sleepTimerEndTs - Date.now()) / 1000));
            if (rem <= 0) {
                clearInterval(this._sleepInterval);
                this.sleepTimerMinutes = 0;
                this.sleepTimerRemainingStr = '';
                this.$refs.audio.pause();
                this.showToast('Sleep Timer paused playback');
                return;
            }
            const m = Math.floor(rem / 60);
            const s = rem % 60;
            this.sleepTimerRemainingStr = `${m}:${String(s).padStart(2, '0')}`;
        },

        // OS / Browser MediaSession & Linux MPRIS2 Integration
        registerMediaSessionHandlers() {
            if (!('mediaSession' in navigator)) return;
            const safeSet = (action, handler) => {
                try {
                    navigator.mediaSession.setActionHandler(action, handler);
                } catch (_) {}
            };

            safeSet('play', () => {
                const audio = this.$refs.audio;
                if (!this.current) {
                    const first = this.tracks[0] || this.playbackPool[0];
                    if (first) this.playTrackObject(first);
                    return;
                }
                audio.play().then(() => {
                    this.isPlaying = true;
                    this.statusText = 'Playing';
                    navigator.mediaSession.playbackState = 'playing';
                    this.updateMediaPositionState();
                }).catch(() => {});
            });

            safeSet('pause', () => {
                const audio = this.$refs.audio;
                audio.pause();
                this.isPlaying = false;
                this.statusText = 'Paused';
                navigator.mediaSession.playbackState = 'paused';
                this.updateMediaPositionState();
            });

            safeSet('stop', () => {
                const audio = this.$refs.audio;
                audio.pause();
                audio.currentTime = 0;
                this.isPlaying = false;
                this.statusText = 'Ready';
                navigator.mediaSession.playbackState = 'paused';
            });

            safeSet('previoustrack', () => this.prev());
            safeSet('nexttrack', () => this.next());

            safeSet('seekbackward', (details) => {
                const audio = this.$refs.audio;
                const offset = (details && details.seekOffset) ? details.seekOffset : 10;
                audio.currentTime = Math.max(0, (audio.currentTime || 0) - offset);
                this.updateMediaPositionState();
            });

            safeSet('seekforward', (details) => {
                const audio = this.$refs.audio;
                const offset = (details && details.seekOffset) ? details.seekOffset : 10;
                if (audio.duration) {
                    audio.currentTime = Math.min(audio.duration, (audio.currentTime || 0) + offset);
                    this.updateMediaPositionState();
                }
            });

            safeSet('seekto', (details) => {
                const audio = this.$refs.audio;
                if (details && typeof details.seekTime === 'number' && !isNaN(details.seekTime)) {
                    audio.currentTime = details.seekTime;
                    this.updateMediaPositionState();
                }
            });
        },

        updateMediaPositionState() {
            if (!('mediaSession' in navigator) || typeof navigator.mediaSession.setPositionState !== 'function') return;
            const audio = this.$refs.audio;
            if (!audio || !audio.duration || !isFinite(audio.duration) || audio.duration <= 0) return;
            try {
                navigator.mediaSession.setPositionState({
                    duration: audio.duration,
                    playbackRate: audio.playbackRate || 1.0,
                    position: Math.max(0, Math.min(audio.duration, audio.currentTime || 0))
                });
            } catch (_) {}
        },

        updateMediaSession() {
            if (!('mediaSession' in navigator) || !this.current) return;
            const absArtUrl = new URL(this.current.artUrl, window.location.href).href;
            navigator.mediaSession.metadata = new MediaMetadata({
                title: this.current.title || this.current.name || 'Unknown Track',
                artist: this.current.artist || 'MSpot Library',
                album: this.sourceLabel(this.current.source),
                artwork: [
                    { src: absArtUrl, sizes: '96x96', type: 'image/jpeg' },
                    { src: absArtUrl, sizes: '128x128', type: 'image/jpeg' },
                    { src: absArtUrl, sizes: '256x256', type: 'image/jpeg' },
                    { src: absArtUrl, sizes: '512x512', type: 'image/jpeg' }
                ]
            });
            navigator.mediaSession.playbackState = this.isPlaying ? 'playing' : 'paused';
            this.registerMediaSessionHandlers();
        },

        // Draggable Floating Mini Player
        startMiniDrag(e) {
            const pill = this.$refs.miniPill;
            if (!pill) return;
            this._draggingMini = true;
            const rect = pill.getBoundingClientRect();
            this._dragOffsetX = e.clientX - rect.left;
            this._dragOffsetY = e.clientY - rect.top;
        },

        onMiniDragMove(e) {
            if (!this._draggingMini) return;
            const pill = this.$refs.miniPill;
            if (!pill) return;
            const maxX = window.innerWidth - pill.offsetWidth - 8;
            const maxY = window.innerHeight - pill.offsetHeight - 8;
            const x = Math.max(8, Math.min(maxX, e.clientX - this._dragOffsetX));
            const y = Math.max(8, Math.min(maxY, e.clientY - this._dragOffsetY));
            pill.style.left = x + 'px';
            pill.style.top = y + 'px';
            pill.style.right = 'auto';
            pill.style.bottom = 'auto';
        },

        openAppModal() {
            this.showAppModal = true;
            fetch('/connect_api.php?pass=1')
                .then(r => r.json())
                .then(data => {
                    if (data && data.mspot_apk) {
                        this.appModalApk = data.mspot_apk;
                    }
                }).catch(() => {});
        },

        sourceLabel(src) {
            if (src === 'ssd') return 'Second SSD';
            if (src === 'ets2') return 'ETS2 Radio';
            if (src === 'downloads') return 'Downloads';
            return 'Music Vault';
        },

        toggleTop10View() {
            this.showTop10Mode = !this.showTop10Mode;
            if (this.showTop10Mode) {
                this.showQLinkerMode = false;
            }
            if (this.showTop10Mode && this.top10Shelves.length === 0) {
                this.loadTop10Shelves();
            }
        },

        // ── MSPOT PC QLINKER BOT METHODS ──────────────────────────────────────
        toggleQLinkerView() {
            this.showQLinkerMode = !this.showQLinkerMode;
            if (this.showQLinkerMode) {
                this.showTop10Mode = false;
                this.currentTab = 'player';
                if (this.qlMessages.length === 0) {
                    this.qlinkerStartNewChat(true);
                } else {
                    this.$nextTick(() => this.$refs.qlInputEl?.focus());
                }
                this.qlinkerLogEvent({ event_type: 'open', intent: 'menu', result_count: this.counts.all || this.totalTracks });
            }
        },

        qlinkerStartNewChat(focusInput = true) {
            this.qlSessionId = 'sess_pc_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 7);
            this.qlStep = 'root';
            this.qlHistoryMode = false;
            this.qlShowHistory = false;
            this.qlExcludeIds = [];
            this.qlMessages = [];
            fetch('api.php?action=qlinker_query', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ session_id: this.qlSessionId, command: 'init:greeting' })
            })
            .then(r => r.json())
            .then(res => {
                if (res && res.ok && res.bot_message) {
                    this.qlMessages = [res.bot_message];
                    this.qlinkerScrollBottom();
                }
            })
            .catch(() => {});
            if (focusInput) {
                this.$nextTick(() => this.$refs.qlInputEl?.focus());
            }
        },

        qlinkerSend(commandOrText, displayLabel = '') {
            const raw = String(commandOrText || '').trim();
            if (!raw || this.qlBusy) return;
            if (!displayLabel) this.qlInput = '';
            this.qlBusy = true;

            fetch('api.php?action=qlinker_query', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    session_id: this.qlSessionId,
                    command: raw,
                    display_label: displayLabel,
                    step: this.qlStep,
                    current_track_id: this.current ? this.current.id : '',
                    exclude_ids: this.qlExcludeIds.slice(-30)
                })
            })
            .then(r => r.json())
            .then(res => {
                if (res && res.ok) {
                    if (res.session_id) this.qlSessionId = res.session_id;
                    this.qlStep = res.next_step || 'root';
                    if (res.tracks_by_id && typeof res.tracks_by_id === 'object') {
                        Object.assign(this.qlTrackCache, res.tracks_by_id);
                    }
                    if (Array.isArray(res.suggested_ids) && res.suggested_ids.length) {
                        this.qlExcludeIds.push(...res.suggested_ids);
                    }
                    if (res.user_message) this.qlMessages.push(res.user_message);
                    if (res.bot_message) this.qlMessages.push(res.bot_message);
                    this.qlinkerScrollBottom();
                }
            })
            .catch(() => {
                this.showToast('QLinker could not reach local API');
            })
            .finally(() => {
                this.qlBusy = false;
                this.$nextTick(() => this.$refs.qlInputEl?.focus());
            });
        },

        qlinkerScrollBottom() {
            this.$nextTick(() => {
                const el = this.$refs.qlMessagesEl;
                if (el) el.scrollTop = el.scrollHeight + 120;
            });
        },

        qlinkerResolveTrack(card) {
            if (!card || !card.entity_id) return null;
            return this.qlTrackCache[card.entity_id]
                || this.playbackPool.find(t => t.id === card.entity_id)
                || this.tracks.find(t => t.id === card.entity_id)
                || {
                    id: card.entity_id,
                    title: card.title,
                    name: card.title,
                    artist: (card.subtitle || '').split(' • ')[0] || 'Local Music',
                    category: card.category || 'other',
                    url: 'stream.php?id=' + encodeURIComponent(card.entity_id),
                    artUrl: card.art_url || ('art.php?id=' + encodeURIComponent(card.entity_id)),
                    is_favorite: card.is_favorite || 0,
                    play_count: card.play_count || 0
                };
        },

        qlinkerInstaPlay(card) {
            const track = this.qlinkerResolveTrack(card);
            if (!track) return;

            // Ensure "The Music Never Stops" via full library continuous shuffle after requested track ends
            this.isSinglePlay = true;
            this.continuousQLinkerShuffle = true;
            if (!this.shuffle) {
                this.shuffle = true;
            }
            if (this.playbackPool.length < Math.min(20, this.counts.all || 20)) {
                this.refreshPlaybackPool('', 'all');
            }

            this.playTrackObject(track);

            const latency = card.shown_at_ms > 0 ? Math.max(0, Date.now() - card.shown_at_ms) : 0;
            this.qlinkerLogEvent({
                event_type: 'card_played',
                intent: card.source_intent || 'search',
                category: card.category || track.category || '',
                track_id: track.id,
                track_title: track.title || track.name || '',
                track_artist: track.artist || '',
                telemetry_event_id: card.telemetry_event_id || '',
                play_latency_ms: latency
            });
        },

        qlinkerQueueCard(card) {
            const track = this.qlinkerResolveTrack(card);
            if (!track) return;
            this.addToUpNext(track);
            this.qlinkerLogEvent({
                event_type: 'queue_add',
                intent: card.source_intent || 'search',
                category: card.category || track.category || '',
                track_id: track.id,
                track_title: track.title || track.name || ''
            });
        },

        qlinkerFavoriteCard(card) {
            const track = this.qlinkerResolveTrack(card);
            if (!track) return;
            this.toggleFavorite(track);
            card.is_favorite = (card.is_favorite == 1) ? 0 : 1;
            if (this.qlTrackCache[card.entity_id]) {
                this.qlTrackCache[card.entity_id].is_favorite = card.is_favorite;
            }
        },

        qlinkerLogEvent(payload) {
            fetch('api.php?action=qlinker_event', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(Object.assign({ session_id: this.qlSessionId }, payload))
            }).catch(() => {});
        },

        toggleQLinkerHistory() {
            this.qlShowHistory = !this.qlShowHistory;
            if (this.qlShowHistory) {
                fetch('api.php?action=qlinker_history')
                    .then(r => r.json())
                    .then(res => {
                        if (res && res.ok) this.qlSessions = res.sessions || [];
                    })
                    .catch(() => {});
            }
        },

        qlinkerLoadSession(sess) {
            if (!sess || !sess.id) return;
            fetch('api.php?action=qlinker_history&session_id=' + encodeURIComponent(sess.id))
                .then(r => r.json())
                .then(res => {
                    if (res && res.ok) {
                        this.qlSessionId = sess.id;
                        this.qlStep = 'root';
                        this.qlHistoryMode = true;
                        this.qlShowHistory = false;
                        if (res.tracks_by_id && typeof res.tracks_by_id === 'object') {
                            Object.assign(this.qlTrackCache, res.tracks_by_id);
                        }
                        this.qlMessages = res.messages || [];
                        this.qlinkerScrollBottom();
                    }
                })
                .catch(() => {});
        },

        qlinkerDeleteSession(sid) {
            fetch('api.php?action=qlinker_history', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ sub: 'delete', session_id: sid })
            })
            .then(r => r.json())
            .then(res => {
                if (res && res.ok) {
                    this.qlSessions = this.qlSessions.filter(s => s.id !== sid);
                    if (sid === this.qlSessionId) {
                        this.qlinkerStartNewChat(false);
                    }
                }
            })
            .catch(() => {});
        },

        qlinkerPlayFlow(cards, startIdx = 0) {
            if (!Array.isArray(cards) || !cards.length) return;
            const safeIdx = Math.max(0, Math.min(cards.length - 1, startIdx));
            const leadCard = cards[safeIdx];
            const leadTrack = this.qlinkerResolveTrack(leadCard);
            if (!leadTrack) return;

            // Stage the remaining predicted flow tracks at the front of Up Next (dynamic system-guessed queue!)
            const followCards = cards.slice(safeIdx + 1);
            const followTracks = followCards
                .map(c => this.qlinkerResolveTrack(c))
                .filter(Boolean);

            if (followTracks.length > 0) {
                const followIds = new Set(followTracks.map(t => t.id));
                // Remove duplicates & any previous auto-predicted entries so the new flow sits cleanly at the front
                const preserved = this.upNextQueue.filter(q => !q._predictedFlow && !followIds.has(q.id));
                const staged = followTracks.map(t => Object.assign({}, t, { _predictedFlow: true }));
                this.upNextQueue = [...staged, ...preserved];
            }

            this.qlinkerInstaPlay(leadCard);
            if (followTracks.length > 0) {
                this.showToast(`Playing "${leadTrack.title || leadTrack.name}" + ${followTracks.length} predicted Up Next`);
            }
        },

        qlinkerPlaceholder() {
            if (this.qlStep === 'await_search') return 'Type song title, artist, or keyword — Enter for instant results...';
            if (this.qlStep === 'await_wishlist') return 'Missing song to record (e.g. Artist - Song Title)...';
            return 'Search any song, type "recommend", "random", or "wish ..."';
        },

        qlinkerChipIcon(key) {
            const map = {
                search: '🔍',
                category: '📂',
                recommend: '✨',
                random: '🎲',
                wishlist_add: '📌',
                wishlist: '📋',
                stats: '📊',
                menu: '⊞'
            };
            return map[key] || '⚡';
        },

        mphathisiasWishlistUrl() {
            const host = window.location.hostname || 'localhost';
            return `http://${host}:9292/wishlist.php`;
        },

        mphathisiasLoadUrl(queryText, id) {
            const host = window.location.hostname || 'localhost';
            return `http://${host}:9292/mspot.php?wishlist_query=${encodeURIComponent(queryText || '')}&wishlist_id=${encodeURIComponent(id || '')}`;
        },

        loadTop10Shelves() {
            fetch('api.php?action=top10&limit=60')
                .then(r => r.json())
                .then(data => {
                    if (data && data.ok) {
                        this.top10Shelves = data.shelves || [];
                        if (data.counts) this.counts = data.counts;
                    }
                }).catch(() => {});
        },

        openReviewsModal() {
            this.showReviewsModal = true;
            this.loadMobileReviews();
        },

        loadMobileReviews() {
            fetch('api.php?action=reviews&limit=150')
                .then(r => r.json())
                .then(data => {
                    if (data && data.ok) {
                        this.reviewsData = data;
                    }
                }).catch(() => {});
        },

        fmt(s) {
            if (!s || isNaN(s)) return '0:00';
            const m = Math.floor(s / 60), sec = Math.floor(s % 60);
            return `${m}:${sec.toString().padStart(2, '0')}`;
        },

        fmtMs(ms) {
            if (!ms || ms <= 0) return '';
            const totalSec = Math.floor(ms / 1000);
            const m = Math.floor(totalSec / 60);
            const s = totalSec % 60;
            return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        }
    };
}
</script>
<script src="/gateway_qr_modal.js?v=<?= @filemtime('/var/www/html/gateway_qr_modal.js') ?: 1 ?>"></script>
</body>
</html>
