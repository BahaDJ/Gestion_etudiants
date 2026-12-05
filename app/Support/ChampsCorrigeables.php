<?php

namespace App\Support;

use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use BackedEnum;

/**
 * Champs d'une UE ou d'un ECUE qu'une correction D12 peut viser (liste fermée, reprise par la contrainte CHECK
 * corrections_donnees_champ_autorise) et forme texte canonique de leurs valeurs, pour comparer sans ambiguïté
 * une valeur constatée, proposée, actuelle ou importée (« 2 » et « 2.00 » sont la même valeur ; NULL reste NULL).
 * L'intitulé d'un ECUE n'en fait pas partie : il appartient à la matière, partagée entre programmes (D14).
 */
final class ChampsCorrigeables
{
    public const UE = ['code', 'intitule', 'semestre', 'credits', 'coefficient', 'regime'];

    public const ECUE = ['code_ecue', 'heures_cours', 'heures_td', 'heures_tp', 'heures_autres', 'credits', 'coefficient', 'regime'];

    private const DECIMAUX = ['coefficient', 'heures_cours', 'heures_td', 'heures_tp', 'heures_autres'];

    private const ENTIERS = ['semestre', 'credits'];

    /**
     * @return list<string>
     */
    public static function pour(string $cibleType): array
    {
        return $cibleType === 'unite' ? self::UE : self::ECUE;
    }

    public static function normaliser(string $champ, mixed $valeur): ?string
    {
        if ($valeur instanceof BackedEnum) {
            $valeur = $valeur->value;
        }

        if ($valeur === null || trim((string) $valeur) === '') {
            return null;
        }

        $texte = trim((string) $valeur);

        if (in_array($champ, self::DECIMAUX, true)) {
            $centiemes = Centiemes::depuis($texte);

            return $centiemes === null ? $texte : Centiemes::formater($centiemes, 2);
        }

        if (in_array($champ, self::ENTIERS, true) && preg_match('/^-?\d+$/', $texte) === 1) {
            return (string) (int) $texte;
        }

        return $texte;
    }

    public static function valeur(UniteEnseignement|ProgrammeMatiere $cible, string $champ): ?string
    {
        return self::normaliser($champ, $cible->getAttribute($champ));
    }

    /**
     * Instantané des valeurs corrigeables (provenance de l'import).
     *
     * @return array<string, string|null>
     */
    public static function instantane(UniteEnseignement|ProgrammeMatiere $cible): array
    {
        $champs = $cible instanceof UniteEnseignement ? self::UE : self::ECUE;

        return array_combine($champs, array_map(static fn (string $champ): ?string => self::valeur($cible, $champ), $champs));
    }

    /** Libellé lisible de l'élément visé, aussi conservé sur la correction (trace si l'élément est supprimé). */
    public static function libelleCible(UniteEnseignement|ProgrammeMatiere $cible): string
    {
        return $cible instanceof UniteEnseignement
            ? "UE {$cible->code} · {$cible->intitule}"
            : "UE {$cible->unite->code} / ECUE n° {$cible->ordre} · {$cible->matiere->intitule}";
    }

    public static function libelle(string $champ): string
    {
        return match ($champ) {
            'code' => 'code de l\'UE',
            'intitule' => 'intitulé',
            'semestre' => 'semestre',
            'credits' => 'crédits',
            'coefficient' => 'coefficient',
            'regime' => 'régime d\'évaluation',
            'code_ecue' => 'code ECUE',
            'heures_cours' => 'heures de cours',
            'heures_td' => 'heures de TD',
            'heures_tp' => 'heures de TP',
            'heures_autres' => 'autres heures',
            default => $champ,
        };
    }
}
