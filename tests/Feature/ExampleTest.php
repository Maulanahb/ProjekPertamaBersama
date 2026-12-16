<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('Public/Welcome')
            ->where('seoTitle', 'FoodFlow — Dapur Sentral Katering Kota Kediri')
            ->where('hero.image', asset('images/hero/katering.webp'))
            ->where('hero.mobile', asset('images/hero/katering-mobile.webp'))
            ->has('menu', 5)
            ->where('menu.0.img', asset('images/menu/nasi-lemak.webp'))
            ->has('profile', 6)
            ->has('packages', 3)
            ->where('packages.0.2', 22000)
            ->where('packages.1.2', 45000)
            ->where('packages.2.2', 28000)
        )->assertSee('"priceRange":"Rp22.000 - Rp45.000"', false);
    }
}
