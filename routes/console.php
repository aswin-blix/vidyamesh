<?php

use App\Platform\Approvals\Approvals;
use App\Platform\Console\Actions\SyncAccessCatalog;
use App\Platform\Files\FileStorage;
use App\Platform\Tenancy\Database\Partitions;
use App\Platform\Tenancy\Queue\SchoolFanOut;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

// Scheduled tasks and console commands are registered here as they are built.

Artisan::command('access:sync', function (SyncAccessCatalog $sync) {
    $result = $sync->handle();

    $this->info("Permissions: {$result['permissions']} defined, {$result['removed']} removed.");
    $this->info("Default roles: {$result['roles_added']} added, {$result['roles_updated']} updated to match their template.");
})->purpose('Make the permission catalogue and every scope\'s default roles match the code (run on every deploy)');

Artisan::command('partitions:ensure {--months=3 : How many months ahead to create}', function () {
    // Creating tables is the owner's work (decision 34).
    $created = DB::usingConnection('owner', fn () => collect(Partitions::MONTHLY)
        ->sum(fn (string $table) => Partitions::ensureMonthly($table, now()->utc(), (int) $this->option('months'))));

    $this->info("Monthly partitions created: {$created}.");
})->purpose('Create next months\' partitions of the monthly-partitioned tables ahead of time');

Artisan::command('files:prepare-bucket', function () {
    $bucket = (string) config('filesystems.disks.files.bucket');
    /** @var AwsS3V3Adapter $disk */
    $disk = Storage::disk(FileStorage::DISK);
    $client = $disk->getClient();

    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
        $this->info("Bucket {$bucket} created.");
    }

    // Browsers upload straight to the bucket from a school's address and read files by signed URL.
    $client->putBucketCors(['Bucket' => $bucket, 'CORSConfiguration' => ['CORSRules' => [[
        'AllowedOrigins' => config('files.upload_origins'),
        'AllowedMethods' => ['PUT', 'GET', 'HEAD'],
        'AllowedHeaders' => ['content-type'],
        'MaxAgeSeconds' => 3600,
    ]]]]);

    $this->info("Browser access to {$bucket} allowed from: ".implode(', ', config('files.upload_origins')));
})->purpose('Create the files bucket if missing and set the addresses that may upload to it');

Artisan::command('files:prune', function (SchoolFanOut $schools, FileStorage $storage) {
    $removed = 0;
    $schools->eachActiveSchool(function () use ($storage, &$removed) {
        $removed += $storage->pruneAbandoned(CarbonImmutable::now('UTC')->subDay());
    });

    $this->info("Unfinished uploads removed: {$removed}.");
})->purpose('Remove uploads that were started more than a day ago and never confirmed');

Artisan::command('approvals:escalate', function (SchoolFanOut $schools, Approvals $approvals) {
    $escalated = 0;
    $schools->eachActiveSchool(function () use ($approvals, &$escalated) {
        $escalated += $approvals->escalateOverdue(CarbonImmutable::now('UTC'));
    });

    $this->info("Approval requests escalated: {$escalated}.");
})->purpose('Hand approval steps that waited too long to their escalation role');

Schedule::command('partitions:ensure')->dailyAt('01:00');
Schedule::command('approvals:escalate')->hourly();
Schedule::command('files:prune')->dailyAt('02:00');
