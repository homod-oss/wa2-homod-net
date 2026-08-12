<?php

namespace Tests\Feature;

use Tests\TestCase;

class BootSmokeTest extends TestCase
{
    public function test_application_boots(): void
    {
        $this->assertTrue(app()->bound('db'));
    }
}
