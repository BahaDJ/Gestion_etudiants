<?php

namespace App\Services;

use App\Enums\TypeNote;
use App\Models\Etudiant;
use App\Models\Note;
use App\Models\ProgrammeMatiere;
use App\Support\Centiemes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement d'une note rattachée à la configuration de matière exacte qui s'applique à l'étudiant.
 *
 * Contexte applicable (décision D08 en attente) : à défaut d'historique d'inscription, le contexte d'un
 * étudiant est le programme de sa classe ACTUELLE. Une note n'est donc acceptée que si cette classe est
 * rattachée à un programme VALIDE et que la matière appartient à ce programme. Les notes déjà
 * enregistrées gardent leur programme_matiere_id : elles ne changent pas quand l'étudiant change de classe.
 */
class NoteService
{
    /** 20,00 exprimé en centièmes. */
    private const NOTE_MAX = 2000;

    /**
     * @param  string|int|float  $valeur  note sur 20 (deux décimales au plus)
     *
     * @throws ValidationException
     */
    public function enregistrer(Etudiant $etudiant, ProgrammeMatiere $programmeMatiere, string|int|float $valeur, TypeNote $type): Note
    {
        $centiemes = Centiemes::depuis($valeur);

        if ($centiemes === null || $centiemes > self::NOTE_MAX) {
            throw ValidationException::withMessages(['valeur' => ['La note doit être comprise entre 0 et 20 (deux décimales au plus).']]);
        }

        return DB::transaction(function () use ($etudiant, $programmeMatiere, $centiemes, $type): Note {
            $this->verifierContexte($etudiant, $programmeMatiere);

            return Note::query()->create([
                'etudiant_id' => $etudiant->getKey(),
                'matiere_id' => $programmeMatiere->matiere_id,
                'programme_matiere_id' => $programmeMatiere->getKey(),
                'valeur' => Centiemes::formater($centiemes, 2),
                'type' => $type,
            ]);
        });
    }

    /**
     * @throws ValidationException
     */
    public function verifierContexte(Etudiant $etudiant, ProgrammeMatiere $programmeMatiere): void
    {
        $programmeDeLEtudiant = $etudiant->classe()->first()?->programme_id;

        if ($programmeDeLEtudiant === null) {
            throw ValidationException::withMessages(['programme_matiere_id' => ['La classe de l\'étudiant n\'est rattachée à aucun programme : aucune note rattachée à un programme ne peut être saisie.']]);
        }

        $programmeDeLaMatiere = $programmeMatiere->unite()->with('programme')->first()?->programme;

        if ($programmeDeLaMatiere === null || $programmeDeLaMatiere->getKey() !== $programmeDeLEtudiant) {
            throw ValidationException::withMessages(['programme_matiere_id' => ['Cette matière ne fait pas partie du programme applicable à l\'étudiant.']]);
        }

        if (! $programmeDeLaMatiere->estValide()) {
            throw ValidationException::withMessages(['programme_matiere_id' => ['Le programme de cette matière n\'est pas validé : aucune note ne peut y être saisie.']]);
        }
    }
}
