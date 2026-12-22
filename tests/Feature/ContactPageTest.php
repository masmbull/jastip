<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContactPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cache::flush();
        Http::fake();
    }

    public function test_contact_page_renders_contact_cards_and_form(): void
    {
        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('Mau nitip atau tanya dulu?')
            ->assertSee('Chat via WhatsApp')
            ->assertSee('Kirim Pesan Cepat')
            ->assertSee('Kirim ke WhatsApp Admin');
    }

    public function test_footer_shows_store_location(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Jakarta Barat, ID');
    }
}
