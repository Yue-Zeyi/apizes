<?php

namespace Tests\Feature;

use Tests\TestCase;

class WelcomePageTest extends TestCase
{
    public function test_the_api_root_serves_a_landing_page_without_a_build_step(): void
    {
        $this->get('/')->assertOk()->assertSee('/docs', false);
    }
}
