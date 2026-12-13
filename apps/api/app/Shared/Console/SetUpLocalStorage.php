<?php

declare(strict_types=1);

namespace App\Shared\Console;

use Aws\S3\S3Client;
use Illuminate\Console\Command;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

/**
 * Local development only: creates the private media bucket and a CORS rule so the web app can
 * upload directly with presigned URLs. Deployed buckets are managed by infrastructure, not code.
 */
final class SetUpLocalStorage extends Command
{
    protected $signature = 'autocanvas:storage-setup';

    protected $description = 'Create the local media bucket and its CORS rule (development only)';

    public function handle(): int
    {
        if ($this->laravel->environment('production', 'staging')) {
            $this->error('Refusing to change bucket settings outside local development.');

            return self::FAILURE;
        }

        $disk = Storage::disk((string) config('media.disk'));
        if (! $disk instanceof AwsS3V3Adapter) {
            $this->error('The media disk is not S3-compatible.');

            return self::FAILURE;
        }
        /** @var S3Client $client */
        $client = $disk->getClient();
        $bucket = (string) config('filesystems.disks.'.config('media.disk').'.bucket');

        if (! $client->doesBucketExistV2($bucket)) {
            $client->createBucket(['Bucket' => $bucket]);
            $this->info("Created bucket {$bucket}.");
        }
        $client->putBucketCors([
            'Bucket' => $bucket,
            'CORSConfiguration' => ['CORSRules' => [[
                'AllowedOrigins' => [rtrim((string) config('app.web_url'), '/')],
                'AllowedMethods' => ['PUT', 'GET'],
                'AllowedHeaders' => ['*'],
                'MaxAgeSeconds' => 600,
            ]]],
        ]);
        $this->info('CORS allows uploads from '.config('app.web_url').'.');

        return self::SUCCESS;
    }
}
