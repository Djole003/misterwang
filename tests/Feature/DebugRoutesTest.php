<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DebugRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_debug_and_test_routes_are_removed(): void
    {
        $this->get('/debug-session')->assertNotFound();
        $this->get('/debug-time')->assertNotFound();
        $this->get('/api/test')->assertNotFound();
    }

    public function test_unused_delivery_check_route_is_removed(): void
    {
        $this->postJson('/delivery/check', ['address' => 'Knez Mihailova 5'])->assertNotFound();
    }
}
