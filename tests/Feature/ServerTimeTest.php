<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ServerTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_responses_carry_the_server_time_in_milliseconds(): void
    {
        Carbon::setTestNow('2026-01-02 03:04:05.678');

        $this->actingAs(User::factory()->create())
            ->getJson('/api/settings')
            ->assertForbidden()
            ->assertHeader('X-Server-Time', (string) Carbon::now()->getTimestampMs());
    }
}
