<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Support/helpers.php';

/*
| Feature tests boot the Laravel application on a fresh database; unit tests stay framework-free.
*/
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
