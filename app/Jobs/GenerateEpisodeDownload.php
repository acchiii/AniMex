<?php

namespace App\Jobs;

use App\Models\Download;
use App\Models\Episode;
use App\Models\EpisodeSource;
use App\Services\FfmpegDownloadService;
use App\Services\VercelBlobService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class GenerateEpisodeDownload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 1320;

    public array $backoff = [60, 180];

    public function __construct(
        public int $downloadId,
        public int $sourceId
    ) {}

    public function handle(FfmpegDownloadService $ffmpeg, VercelBlobService $blob): void
    {
        set_time_limit(0);

        $download = Download::findOrFail($this->downloadId);
        if ($download->status === 'ready' && $download->download_url) {
            return;
        }

        $episode = Episode::findOrFail($download->episode_id);
        $source = EpisodeSource::query()
            ->where('id', $this->sourceId)
            ->where('episode_id', $episode->id)
            ->where('type', 'hls')
            ->firstOrFail();

        $download->forceFill([
            'status' => 'processing',
            'download_url' => null,
            'file_size' => null,
            'expires_at' => null,
        ])->save();

        $workDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'animex-download-'.$download->id.'-'.Str::uuid();

        try {
            $filePath = $ffmpeg->build($episode, $source, $workDirectory);
            $fileSize = filesize($filePath);
            if ($fileSize === false) {
                throw new RuntimeException('Unable to read the completed episode download');
            }

            $file = fopen($filePath, 'rb');
            if ($file === false) {
                throw new RuntimeException('Unable to open the completed episode download');
            }

            try {
                $url = $blob->put(
                    'downloads/'.$download->id.'/'.Str::uuid().'.mkv',
                    $file,
                    'video/x-matroska'
                );
            } finally {
                fclose($file);
            }

            $download->forceFill([
                'status' => 'ready',
                'download_url' => $url,
                'file_size' => $fileSize,
                'expires_at' => now()->addDay(),
            ])->save();
        } finally {
            if (is_dir($workDirectory) && ! app('files')->deleteDirectory($workDirectory)) {
                Log::warning('Temporary episode download files could not be removed', [
                    'download_id' => $download->id,
                ]);
            }
        }
    }

    public function failed(Throwable $exception): void
    {
        $download = Download::find($this->downloadId);
        if ($download && $download->status !== 'ready') {
            $download->forceFill([
                'status' => 'failed',
                'download_url' => null,
                'file_size' => null,
            ])->save();
        }

        Log::warning('Queued episode download failed', [
            'download_id' => $this->downloadId,
            'exception' => $exception::class,
        ]);
    }
}
