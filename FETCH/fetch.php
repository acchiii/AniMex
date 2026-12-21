#!/usr/bin/env php
<?php

require __DIR__.'/lib/Log.php';
require __DIR__.'/lib/Http.php';
require __DIR__.'/lib/Env.php';
require __DIR__.'/lib/Db.php';
require __DIR__.'/lib/AniListClient.php';
require __DIR__.'/lib/AnivexaClient.php';
require __DIR__.'/lib/Importer.php';

function fetch_usage(): void
{
    $script = basename(__FILE__);

    fwrite(STDOUT, <<<TXT
AnimeHell FETCH - import popular anime + one sub video source and subtitles per episode

Usage:
  php {$script} [options]

Options:
  --limit=N          Number of popular anime to import (default: 10, max per page: 50)
  --page=N           Starting AniList popular page (default: 1)
  --max-episodes=N   Only process the first N episodes (default: 0 = all)
  --sleep=N          Seconds to wait between anime (default: 1)
  --dry-run          Fetch data and print the plan without writing to the database
  --repair           For existing anime, add missing episodes and fill missing video sources/subtitles
  --flush-cache      Clear the app cache after importing (file/database stores)
  --env=PATH         Path to the .env file (default: ../.env)
  --mal-id=N         Import a single anime by MyAnimeList id (for testing)
  -h, --help         Show this help

Examples:
  php {$script} --dry-run --limit=1
  php {$script} --limit=10
  php {$script} --repair --mal-id=16498
  php {$script} --mal-id=16498 --dry-run

TXT);
}

/**
 * @return array<string,mixed>
 */
function fetch_parse_args(array $argv): array
{
    $options = [
        'limit'       => 10,
        'page'        => 1,
        'sleep'       => 1.0,
        'max_episodes' => 0,
        'dry_run'     => false,
        'repair'      => false,
        'flush_cache' => false,
        'env'         => __DIR__.'/../.env',
        'mal_id'      => 0,
        'help'        => false,
    ];

    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            $options['help'] = true;

            continue;
        }

        if ($arg === '--dry-run') {
            $options['dry_run'] = true;

            continue;
        }

        if ($arg === '--repair') {
            $options['repair'] = true;

            continue;
        }

        if ($arg === '--flush-cache') {
            $options['flush_cache'] = true;

            continue;
        }

        if (str_starts_with($arg, '--')) {
            $parts = explode('=', substr($arg, 2), 2);
            $key = $parts[0];
            $value = $parts[1] ?? '';

            switch ($key) {
                case 'limit':
                    $options['limit'] = (int) $value;
                    break;
                case 'page':
                    $options['page'] = (int) $value;
                    break;
                case 'sleep':
                    $options['sleep'] = (float) $value;
                    break;
                case 'max-episodes':
                    $options['max_episodes'] = (int) $value;
                    break;
                case 'env':
                    $options['env'] = $value;
                    break;
                case 'mal-id':
                    $options['mal_id'] = (int) $value;
                    break;
                default:
                    throw new InvalidArgumentException("Unknown option: --{$key}");
            }

            continue;
        }

        throw new InvalidArgumentException("Unknown argument: {$arg}");
    }

    return $options;
}

try {
    $options = fetch_parse_args($argv);
} catch (Throwable $e) {
    Log::error($e->getMessage());
    fetch_usage();
    exit(1);
}

if (! empty($options['help'])) {
    fetch_usage();
    exit(0);
}

try {
    Env::load((string) $options['env']);

    $pdo = Db::connect();

    $anilist = new AniListClient(
        (string) Env::get('ANILIST_GRAPHQL_URL', 'https://graphql.anilist.co'),
        12
    );

    $providers = array_values(array_filter(array_map(
        'trim',
        explode(',', (string) Env::get('ANIVEXA_PROVIDERS', ''))
    )));

    $anivexa = new AnivexaClient(
        (string) Env::get('ANIVEXA_BASE_URL', ''),
        $providers
    );

    if (! $anivexa->isEnabled()) {
        throw new RuntimeException('ANIVEXA_BASE_URL is empty; cannot import sources.');
    }

    $importer = new Importer($pdo, $anilist, $anivexa, $options);

    exit($importer->run());
} catch (Throwable $e) {
    Log::error($e->getMessage());
    exit(1);
}
