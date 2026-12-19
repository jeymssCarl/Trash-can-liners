<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_public_layout_links_to_staff_login(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSeeText(config('app.name'))
            ->assertSeeText('Our catalog is')
            ->assertSeeText('Staff login')
            ->assertSee('href="'.url('/admin').'"', false)
            ->assertSee('id="main"', false);
    }
}
