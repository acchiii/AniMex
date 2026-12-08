# FETCH — standalone popular-anime importer

A self-contained PHP CLI (no Laravel, no Composer) that imports the most popular
anime from AniList, one **sub** video source per episode, and English/Japanese
subtitle tracks when available. It reads its database credentials from the
project's `.env`.

## What it does

For each popular anime:

1. Skips the anime entirely if `mal_id` or `anilist_id` already exists, unless
   `--repair` is used.
2. Fetches full metadata from AniList and creates the anime, studio, genres and
   `anime_genre` rows (same mapping as the admin import).
3. Fetches the episode list from Anivexa and inserts missing episodes
   (falls back to metadata placeholders when Anivexa has no list).
4. For every episode without a sub video source, imports **one** source
   (720p preferred, otherwise the first).
5. Stores English and Japanese subtitles when available. An episode counts as
   subtitled when at least one `en` or `ja` row exists.
6. Optionally clears the app cache so new titles appear immediately.

With `--repair`, existing anime are not skipped. FETCH refreshes the Anivexa
episode list, inserts newly aired episodes, fills missing video sources, and
fills missing subtitles for episodes that already have a video source.

The import is idempotent: re-running it skips existing anime, episodes, video
sources, and subtitle languages that are already present.

## Requirements

- PHP **8.0+** CLI with extensions: `pdo_pgsql`, `curl`, `json`, `mbstring`.
- Network access to `https://graphql.anilist.co` and `ANIVEXA_BASE_URL`.
- Root `.env` containing:

```
DB_CONNECTION=pgsql
DB_HOST=...
DB_PORT=5432
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...
DB_SSLMODE=require
DB_SCHEMA=public

ANILIST_GRAPHQL_URL=https://graphql.anilist.co
ANIVEXA_BASE_URL=https://animehell-api.onrender.com
ANIVEXA_PROVIDERS=anihq,reanime,anikoto,animegg,animenosub,anizone,aniwaves,pahenime,kaa,animedunya,animeonsen,anipm
CACHE_STORE=file
```

XAMPP on Windows: enable `extension=pdo_pgsql` (and `extension=curl`) in
`C:\xampp\php\php.ini`, then restart Apache/CLI.

> The script writes to the database configured in `.env`. Run `--dry-run` first
> to confirm what it will do.

## Usage

```bash
# Preview only (no writes)
php FETCH/fetch.php --dry-run --limit=1

# Import the top 10 popular anime, all episodes
php FETCH/fetch.php --limit=10

# Test a single anime by MAL id
php FETCH/fetch.php --mal-id=16498 --dry-run

# Repair an existing anime: add missing episodes, video sources and subtitles
php FETCH/fetch.php --repair --mal-id=63409

# Repair the top 10 (existing anime are checked instead of skipped)
php FETCH/fetch.php --repair --limit=10

# Show all options
php FETCH/fetch.php --help
```

### Options

| Option | Default | Description |
| --- | --- | --- |
| `--limit=N` | `10` | Number of popular anime to import. |
| `--page=N` | `1` | Starting AniList popular page. |
| `--max-episodes=N` | `0` | Only process the first N episodes (`0` = all). |
| `--sleep=N` | `1` | Seconds to wait between anime. |
| `--dry-run` | off | Fetch/print the plan, write nothing. |
| `--repair` | off | For existing anime, add missing episodes and fill missing video/subtitles. |
| `--flush-cache` | off | Clear the app cache after import (file/database). |
| `--env=PATH` | `../.env` | Alternate `.env` file. |
| `--mal-id=N` | `0` | Import a single anime by MAL id (testing). |

## How sources are chosen

Anivexa is queried once per anime for its episode index, then up to three
provider candidates per episode are requested in parallel (four episodes per
batch). Responses are normalised like the Laravel admin flow (HLS/MP4/embed
detection, referer headers, client-IP token filtering). The first 720p source is
stored, otherwise the first valid source. English/Japanese subtitles from any
successful candidate are stored, up to one track per language. Each source row
carries `language = sub`, `expires_at = now + 6h`, and the provider metadata
used by the player.

Transient failures (timeouts, HTTP 429/5xx, invalid JSON) are retried twice with
backoff. HTTP 400/403/404 candidates are not retried. Episodes that still have no
source or subtitle are reported in the summary and can be retried with
`--repair`.

## Notes

- AniList itself is used for metadata; Anivexa is used only for episodes and
  playable sources (no AniPub fallback).
- Anivexa runs on Render and can be slow or intermittently return 500/502. The
  client uses longer timeouts, bounded concurrency, and retries; `--repair` is
  safe to run again later for any remaining gaps.
- Homepage/list caches expire on their own within 10–60 minutes; use
  `--flush-cache` to refresh immediately when running on the same host.
- Timestamps are written in UTC, matching Laravel's default application
  timezone.
