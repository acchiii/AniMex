<?php

namespace App\Services;

use App\Models\Episode;
use App\Models\EpisodeSource;
use RuntimeException;
use Symfony\Component\Process\Process;

class FfmpegDownloadService
{
    private const MAX_OUTPUT_BYTES = 1073741824;

    public function build(Episode $episode, EpisodeSource $source, string $workDirectory): string
    {
        if (! mkdir($workDirectory, 0775, true) && ! is_dir($workDirectory)) {
            throw new RuntimeException('Unable to create the temporary download directory');
        }

        $outputPath = $workDirectory.DIRECTORY_SEPARATOR.'episode.mkv';
        $command = [
            (string) config('services.downloads.ffmpeg_binary', 'ffmpeg'),
            '-nostdin',
            '-hide_banner',
            '-loglevel',
            'error',
            '-y',
            '-allowed_extensions',
            'ALL',
            '-f',
            'hls',
            '-i',
            route('proxy.source', ['source' => $source->id]),
            '-map',
            '0:v:0',
            '-map',
            '0:a?',
            '-map',
            '0:s?',
        ];

        $inputIndex = 1;
        foreach ($episode->subtitles as $subtitle) {
            $subtitleUrl = trim((string) $subtitle->file_path);
            if ($subtitleUrl === '') {
                continue;
            }
            if (! filter_var($subtitleUrl, FILTER_VALIDATE_URL)) {
                $subtitleUrl = url($subtitleUrl);
            }

            $command[] = '-f';
            $command[] = 'webvtt';
            $command[] = '-i';
            $command[] = route('proxy.subtitle', [
                'url' => $subtitleUrl,
                'source' => $source->id,
            ]);
            $command[] = '-map';
            $command[] = $inputIndex.':0';
            $inputIndex++;
        }

        $command = array_merge($command, [
            '-c:v',
            'copy',
            '-c:a',
            'copy',
            '-c:s',
            'srt',
            '-max_muxing_queue_size',
            '4096',
            '-fs',
            (string) self::MAX_OUTPUT_BYTES,
            '-f',
            'matroska',
            $outputPath,
        ]);

        $process = new Process($command);
        $process->setTimeout((float) config('services.downloads.ffmpeg_timeout', 1080));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('FFmpeg failed to assemble the episode download');
        }

        $size = filesize($outputPath);
        if ($size === false || $size === 0) {
            throw new RuntimeException('FFmpeg produced an empty episode download');
        }
        if ($size >= self::MAX_OUTPUT_BYTES) {
            throw new RuntimeException('The episode download exceeded the size limit');
        }

        return $outputPath;
    }
}
