<?php

use App\Models\User;
use App\Notifications\InvitationCompteNotification;
use Illuminate\Auth\Notifications\ResetPassword;

test('the password reset email is branded and keeps the framework reset link', function () {
    $user = User::factory()->create();

    $html = (string) (new ResetPassword('jeton-test'))->toMail($user)->render();

    expect($html)
        ->toContain(config('scolarite.etablissement.nom'))
        ->toContain('images/etablissement/logo-fst-sidi-bouzid-horizontal.png')
        ->toContain(e(url(route('password.reset', ['token' => 'jeton-test', 'email' => $user->email], false))))
        ->not->toContain('laravel.com/img')
        ->not->toContain('Regards');
});

test('the invitation email keeps its activation link inside the institutional layout', function () {
    $user = User::factory()->create();
    $notification = new InvitationCompteNotification('jeton-invitation', now()->addDay());

    $mail = $notification->toMail($user);

    expect($mail->subject)->toContain(config('scolarite.etablissement.plateforme'))
        ->and((string) $mail->render())
        ->toContain(e($notification->lien()))
        ->toContain('Le service de la scolarité');
});
