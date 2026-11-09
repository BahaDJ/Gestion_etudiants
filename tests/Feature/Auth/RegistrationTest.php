<?php

use App\Models\User;

// L'inscription publique est volontairement désactivée (décision d'architecture) :
// ces tests remplacent les anciens tests « new users can register ».

test('registration screen is not available', function () {
    $this->get('/register')->assertNotFound();
});

test('public users cannot create accounts through HTTP requests', function () {
    $response = $this->post('/register', [
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'admin',
    ]);

    expect($response->getStatusCode())->toBeIn([404, 405]);
    $this->assertGuest();
    expect(User::query()->where('email', 'john@example.com')->exists())->toBeFalse();
});

test('login screen does not link to registration', function () {
    $this->get(route('login'))->assertOk()->assertDontSee('Sign up');
});
