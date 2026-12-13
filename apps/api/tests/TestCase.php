<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Media\Application\MediaStorage;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\FakeMediaStorage;

abstract class TestCase extends BaseTestCase
{
    public FakeMediaStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();

        // Behave like the first-party SPA so Sanctum treats requests as stateful (session cookies).
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);

        // Never touch real object storage from tests.
        $this->storage = new FakeMediaStorage;
        $this->app->instance(MediaStorage::class, $this->storage);
    }
}
