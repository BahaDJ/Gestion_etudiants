<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Courriel d'invitation à activer un compte créé par l'administration. Ne contient jamais de mot de passe ; le lien
 * est construit sur l'URL configurée (app.url), jamais sur l'hôte de la requête. Envoi synchrone (non mis en file)
 * pour que le résultat réel du transport soit enregistré.
 */
class InvitationCompteNotification extends Notification
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $jeton,
        private readonly CarbonInterface $expireLe,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function lien(): string
    {
        return rtrim((string) config('app.url'), '/').route('activation.show', ['jeton' => $this->jeton], false);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Votre compte « '.config('scolarite.etablissement.plateforme').' » a été créé')
            ->greeting('Bonjour '.($notifiable->name ?? '').',')
            ->line('Le service de la scolarité de la '.config('scolarite.etablissement.nom').' vous a créé un compte pour accéder à votre espace (dossier, notes, affectations selon votre profil).')
            ->line('Pour l\'activer, ouvrez le lien ci-dessous et choisissez vous-même votre mot de passe. Aucun mot de passe ne vous est envoyé.')
            ->action('Activer mon compte', $this->lien())
            ->line('Ce lien est personnel, utilisable une seule fois, et expire le '.$this->expireLe->timezone(config('app.timezone'))->format('d/m/Y à H:i').'.')
            ->line('Si vous n\'attendiez pas ce message, ignorez-le : aucun accès n\'est ouvert tant que le compte n\'est pas activé.');
    }
}
