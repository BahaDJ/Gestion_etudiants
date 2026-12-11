<?php

use App\Models\User;

test('the public home page presents the platform and links to the login', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(config('scolarite.etablissement.nom'))
        ->assertSee(config('scolarite.etablissement.plateforme'))
        ->assertSee(route('login'), false)
        ->assertDontSee('Laravel');
});

test('the home page sends a signed-in user to their space without showing any account data', function () {
    $user = User::factory()->admin()->create(['name' => 'Nom Très Privé']);

    $this->actingAs($user)->get(route('home'))
        ->assertOk()
        ->assertSee(route('dashboard'), false)
        ->assertDontSee('Nom Très Privé');
});
