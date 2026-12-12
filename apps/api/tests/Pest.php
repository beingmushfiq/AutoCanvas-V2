<?php

declare(strict_types=1);

use Tests\TestCase;

/*
| Feature tests boot the Laravel application; unit tests stay framework-free.
*/
pest()->extend(TestCase::class)->in('Feature');
