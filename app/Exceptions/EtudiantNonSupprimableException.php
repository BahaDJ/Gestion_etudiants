<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Suppression refusée : l'étudiant possède des données académiques (notes).
 * Rendue en HTTP 409 (voir bootstrap/app.php).
 */
class EtudiantNonSupprimableException extends RuntimeException
{
    public static function parceQuIlADesNotes(int $nombreDeNotes): self
    {
        return new self(
            "Impossible de supprimer cet étudiant : {$nombreDeNotes} note(s) lui sont rattachée(s). "
            .'Les notes doivent être traitées avant la suppression du dossier.'
        );
    }

    public static function parceQueDesDonneesLeReferencent(): self
    {
        return new self('Impossible de supprimer cet étudiant : des données académiques le référencent.');
    }
}
