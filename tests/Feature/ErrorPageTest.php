<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_unknown_pages_render_the_game_error_page(): void
    {
        $this->withoutVite()->get('/no-such-page')->assertNotFound()
            ->assertSee('data-status="404"', false)
            ->assertSee('404 · Naval Battle', false);
    }

    public function test_api_errors_stay_json(): void
    {
        $this->getJson('/api/no-such-endpoint')->assertNotFound()->assertJsonStructure(['message']);
    }
}
