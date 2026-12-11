<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Services\InvitationCompteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Activation d'un compte par invitation (premier accès), distincte de la réinitialisation du mot de passe.
 * Routes publiques réservées aux invités et limitées par IP ; un jeton invalide, expiré, utilisé ou révoqué
 * donne toujours la même réponse. Le titulaire choisit son mot de passe ; il n'est pas connecté automatiquement.
 */
class ActivationCompteController extends Controller
{
    use PasswordValidationRules;

    public function show(string $jeton, InvitationCompteService $invitations): View
    {
        $invitation = $invitations->valide($jeton);

        return view('auth.activation', [
            'jeton' => $jeton,
            'utilisateur' => $invitation?->user,
            'expireLe' => $invitation?->expire_le,
        ]);
    }

    public function store(Request $request, string $jeton, InvitationCompteService $invitations): RedirectResponse
    {
        $request->validate(['password' => $this->passwordRules()]);
        $invitations->activer($jeton, (string) $request->input('password'));

        return redirect()->route('login')->with('status', 'Votre compte est activé. Connectez-vous avec votre adresse e-mail et le mot de passe choisi.');
    }
}
