<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Feature tests render Inertia pages whose entry points live in the Vite
        // manifest. Bypass Vite so tests do not depend on a prior `npm run build`.
        $this->withoutVite();
    }
}
