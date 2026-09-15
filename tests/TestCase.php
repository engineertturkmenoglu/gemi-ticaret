<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Concerns\InteractsWithAudit;
use Tests\Concerns\InteractsWithTenancy;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithAudit, InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
