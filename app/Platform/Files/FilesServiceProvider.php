<?php

namespace App\Platform\Files;

use App\Platform\Audit\AuditSubjects;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Files\Scanning\ClamAvScanner;
use App\Platform\Files\Scanning\SkipScanner;
use App\Platform\Files\Scanning\VirusScanner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use LogicException;

/** Modules declare the files they accept with FileCategories::define() in their own providers. */
class FilesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(VirusScanner::class, function ($app): VirusScanner {
            $driver = (string) config('files.scanner');

            if ($driver === 'clamav') {
                return ClamAvScanner::tcp((string) config('files.clamav.host'), (int) config('files.clamav.port'));
            }

            if ($driver === 'skip' && $app->environment(['local', 'testing'])) {
                return new SkipScanner;
            }

            // A server never stores files unscanned (decision 59).
            throw new LogicException("File scanner [{$driver}] is not allowed in the [{$app->environment()}] environment. Use clamav.");
        });
    }

    public function boot(): void
    {
        AuditSubjects::register('file', StoredFile::class);

        // Generous for a person; stops a script filling the bucket with signed URLs.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(120)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
