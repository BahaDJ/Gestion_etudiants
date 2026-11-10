<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Suppression refusée : la matière est référencée par des notes.
 * Rendue en HTTP 409 (voir bootstrap/app.php).
 */
class MatiereNonSupprimableException extends RuntimeException
{
    public static function parceQuElleADesNotes(int $nombreDeNotes): self
    {
        return new self(
            "Impossible de supprimer cette matière : {$nombreDeNotes} note(s) lui sont rattachée(s). "
            .'Les notes doivent être traitées avant la suppression de la matière.'
        );
    }

    public static function parceQueDesDonneesLaReferencent(): self
    {
        return new self('Impossible de supprimer cette matière : des données académiques la référencent.');
    }
}
