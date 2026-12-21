<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class InternalCronController extends Controller
{
    public function checkNewEpisodes(Request $request)
    {
        $secret = (string) config('services.cron.secret', '');
        $provided = (string) ($request->header('X-Cron-Secret') ?: $request->query('secret', ''));
        $isVercelCron = $request->header('x-vercel-cron') === '1';

        $authorized = $isVercelCron;
        if (! $authorized && $secret !== '' && $provided !== '' && hash_equals($secret, $provided)) {
            $authorized = true;
        }

        if (! $authorized) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $limit = max(1, min(100, (int) $request->query('limit', 50)));
        $dryRun = $request->boolean('dry_run');

        $exitCode = Artisan::call('animex:check-new-episodes', array_filter([
            '--limit' => $limit,
            '--dry-run' => $dryRun,
        ], fn ($v) => $v !== false && $v !== null));

        return response()->json([
            'ok' => $exitCode === 0,
            'exit_code' => $exitCode,
            'output' => trim(Artisan::output()),
        ], $exitCode === 0 ? 200 : 502);
    }
}
