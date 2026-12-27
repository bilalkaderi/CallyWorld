<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_an_unknown_address_shows_the_404_page()
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('Back to the shop')
            ->assertSee(route('explorevideos'));
    }

    public function test_other_error_pages_still_show_their_code()
    {
        foreach (['419', '429', '500', '503'] as $code) {
            $this->view("errors.$code")
                ->assertSee($code)
                ->assertSee('Back to the shop');
        }
    }
}
