<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Opération refusée parce qu'elle entrerait en conflit avec des données académiques existantes
 * (affectation chevauchante, configuration verrouillée par des notes…). Rendue en HTTP 409
 * (voir bootstrap/app.php).
 */
class ConflitAcademiqueException extends RuntimeException
{
    public static function affectationChevauchante(): self
    {
        return new self('Une autre affectation couvre déjà tout ou partie de cette période pour cette matière.');
    }

    public static function configurationVerrouillee(int $nombreDeNotes): self
    {
        return new self(
            "Configuration non modifiable : {$nombreDeNotes} note(s) lui sont rattachée(s). "
            .'Modifier le coefficient ou les pondérations changerait silencieusement les moyennes existantes.'
        );
    }
}
