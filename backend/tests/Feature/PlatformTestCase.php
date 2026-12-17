<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

abstract class PlatformTestCase extends TestCase
{
    use DatabaseTransactions;
}

