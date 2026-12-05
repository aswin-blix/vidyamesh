<?php

use App\Platform\Approvals\Approvals;
use App\Platform\Console\Actions\SyncAccessCatalog;
use App\Platform\Console\Actions\TopUpCredit;
use App\Platform\Console\Dashboard\UsageSummary;
use App\Platform\Console\Domains\CustomDomains;
use App\Platform\Console\SignUps\SignUps;
use App\Platform\Console\Subscriptions\OrganizationPlan;
use App\Platform\Console\Subscriptions\Subscriptions;
use App\Platform\Files\FileStorage;
use App\Platform\Messaging\DeliveryReceipts;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Tenancy\Database\Partitions;
use App\Platform\Tenancy\Queue\SchoolFanOut;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Brick\Math\Exception\MathException;
use Brick\Money\Money;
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
    $this->info("Plan features: {$result['features']} defined.");
})->purpose('Make the permission catalogue, the plan feature catalogue and every scope\'s default roles match the code (run on every deploy)');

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

Artisan::command('messaging:topup {school : The school\'s slug} {channel : sms, whatsapp or voice} {amount : Rupees, such as 5000.00} {--note= : Why, such as the invoice number}', function (TopUpCredit $topUp) {
    $input = array_map(fn ($value) => is_string($value) ? $value : '', $this->arguments());
    $note = $this->option('note');
    $channel = Channel::tryFrom($input['channel']);

    if ($channel === null || ! $channel->isPaid()) {
        $this->error('The channel must be sms, whatsapp or voice.');

        return 1;
    }

    try {
        $entry = $topUp->handle($input['school'], $channel, Money::of($input['amount'], 'INR'), is_string($note) && $note !== '' ? $note : 'Top-up');
    } catch (InvalidArgumentException|MathException $exception) {
        $this->error($exception->getMessage());

        return 1;
    }

    $this->info("Added ₹{$entry->amount}. The {$channel->value} balance is now ₹{$entry->balance_after}.");

    return 0;
})->purpose('Add message credit to a school\'s wallet for a paid channel');

Artisan::command('messaging:check-receipts', function (SchoolFanOut $schools, DeliveryReceipts $receipts) {
    $moved = 0;
    $schools->eachActiveSchool(function () use ($receipts, &$moved) {
        $moved += $receipts->expireOverdue(CarbonImmutable::now('UTC'));
    });

    $this->info("Messages with no delivery receipt moved to the next channel: {$moved}.");
})->purpose('Treat messages still waiting for a delivery receipt past their wait as failed and try the next channel');

Artisan::command('subscriptions:advance', function (Tenancy $tenancy, Subscriptions $subscriptions) {
    // Run in the platform's context so the audit log records each change, with no person.
    $result = $tenancy->run(TenantContext::platform(), fn () => $subscriptions->advance(OrganizationPlan::today()));

    $this->info("Subscriptions moved to grace: {$result['grace']}. Expired: {$result['expired']}.");
})->purpose('Move ended trials and paid periods to grace, and lapsed grace periods to expired (organization read-only)');

Artisan::command('signups:prune', function (SignUps $signUps) {
    $result = $signUps->prune(CarbonImmutable::now('UTC'));
    $this->info("Unfinished sign-ups deleted: {$result['signups']}. Abandoned uploads deleted: {$result['uploads']}.");
})->purpose('Delete sign-ups whose email was never confirmed (7 days) or that were never sent (60 days)');

Artisan::command('domains:check', function (Tenancy $tenancy, CustomDomains $domains) {
    // In the platform's context, so each verification is audited, with no person.
    $verified = $tenancy->run(TenantContext::platform(), fn () => $domains->checkRecent(CarbonImmutable::now('UTC')->subDays(7)));
    $this->info("Custom domains verified: {$verified}.");
})->purpose('Check DNS again for custom domains added in the last 7 days and not yet verified');

Artisan::command('usage:summarise', function (UsageSummary $usage) {
    $days = $usage->run();
    $this->info("Days of message usage summarised: {$days}.");
})->purpose('Count messages per day and channel across the platform for the console dashboard (the recent days again, and any missing day)');

Schedule::command('partitions:ensure')->dailyAt('01:00');
Schedule::command('signups:prune')->dailyAt('03:00');
Schedule::command('domains:check')->hourly();
Schedule::command('usage:summarise')->dailyAt('00:15')->timezone('Asia/Kolkata');
Schedule::command('subscriptions:advance')->dailyAt('00:30')->timezone('Asia/Kolkata');
Schedule::command('approvals:escalate')->hourly();
Schedule::command('files:prune')->dailyAt('02:00');
Schedule::command('messaging:check-receipts')->everyMinute()->withoutOverlapping();
