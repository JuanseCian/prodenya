<?php

use App\Models\User;

/*
 * El sistema solo tiene modo claro: una cookie "appearance" que haya quedado de cuando
 * existía el modo oscuro no debe cambiar nada.
 */

test('the login page always renders in light mode, even with an old dark appearance cookie', function () {
    $response = $this->withUnencryptedCookie('appearance', 'dark')->get(route('login'));

    $response->assertOk();
    $response->assertDontSee('class="dark"', false);
    $response->assertDontSee("localStorage.getItem('appearance')", false);
});

test('authenticated pages always render in light mode', function () {
    $response = $this->actingAs(User::factory()->create())
        ->withUnencryptedCookie('appearance', 'dark')
        ->get(route('home'));

    $response->assertOk();
    $response->assertDontSee('class="dark"', false);
});

test('the appearance settings page no longer exists', function () {
    $this->actingAs(User::factory()->create())
        ->get('/settings/appearance')
        ->assertNotFound();
});
