<?php

namespace App\Services;

use App\Enums\StatutFeuille;
use App\Enums\StatutSaisie;
use App\Enums\TypeNote;
use App\Http\Requests\IndexNoteRequest;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\ProgrammeMatiere;
use App\Models\SaisieNote;
use App\Support\Centiemes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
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

    private const PER_PAGE_DEFAUT = 15;

    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * Seule écriture d'une note de matière de programme : appelée par FeuilleNotesService::publier pendant la
     * publication d'une feuille approuvée. La feuille est relue sous verrou et la note doit reproduire
     * exactement une saisie « note » de cette feuille : aucun appel direct ne peut créer une note hors cycle.
     *
     * @param  string|int|float  $valeur  note sur 20 (deux décimales au plus)
     *
     * @throws ValidationException
     */
    public function enregistrer(Etudiant $etudiant, ProgrammeMatiere $programmeMatiere, string|int|float $valeur, TypeNote $type, FeuilleNotes $feuille): Note
    {
        $centiemes = $this->centiemesValides($valeur);

        return DB::transaction(function () use ($etudiant, $programmeMatiere, $centiemes, $type, $feuille): Note {
            $this->verifierContexte($etudiant, $programmeMatiere);
            $this->verifierPublication($feuille, $etudiant, $programmeMatiere, $type, $centiemes);

            $note = new Note([
                'etudiant_id' => $etudiant->getKey(),
                'matiere_id' => $programmeMatiere->matiere_id,
                'programme_matiere_id' => $programmeMatiere->getKey(),
                'inscription_id' => $etudiant->inscriptionActive()->value('id'),
                'valeur' => Centiemes::formater($centiemes, 2),
                'type' => $type,
            ]);
            // Rattachement à la feuille : jamais assignable en masse.
            $note->feuille_notes_id = $feuille->getKey();
            $note->save();

            return $note;
        });
    }

    /**
     * @throws ValidationException
     */
    private function verifierPublication(FeuilleNotes $feuille, Etudiant $etudiant, ProgrammeMatiere $programmeMatiere, TypeNote $type, int $centiemes): void
    {
        $courante = FeuilleNotes::query()->whereKey($feuille->getKey())->lockForUpdate()->first();

        if ($courante === null || $courante->statut !== StatutFeuille::Approuvee
            || $courante->programme_matiere_id !== $programmeMatiere->getKey() || $courante->type !== $type) {
            throw ValidationException::withMessages(['statut' => ['Une note de matière de programme n\'est enregistrée qu\'à la publication d\'une feuille de notes approuvée.']]);
        }

        $saisie = SaisieNote::query()->where('feuille_notes_id', $courante->id)->where('etudiant_id', $etudiant->getKey())
            ->where('statut', StatutSaisie::Note->value)->first();

        if ($saisie === null || Centiemes::depuis((string) $saisie->valeur) !== $centiemes) {
            throw ValidationException::withMessages(['valeur' => ['Cette note ne correspond à aucune saisie approuvée de la feuille.']]);
        }
    }

    /**
     * Une note rattachée à une matière de programme ne se modifie ni ne se supprime par la gestion directe :
     * publiée, elle ne change que par une demande de correction (CorrectionNoteService).
     *
     * @throws ValidationException
     */
    private function verifierModifiable(Note $note): void
    {
        if ($note->feuille_notes_id !== null) {
            throw ValidationException::withMessages(['valeur' => ['Cette note est publiée : elle ne peut être changée que par une demande de correction.']]);
        }

        if ($note->programme_matiere_id !== null) {
            throw ValidationException::withMessages(['valeur' => ['Cette note est rattachée à une matière de programme : elle ne se modifie que par le cycle des feuilles de notes.']]);
        }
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

    /**
     * Liste paginée et filtrable des notes (administration). Les champs de tri sont limités
     * à IndexNoteRequest::TRIS_AUTORISES.
     *
     * @param  array<string, mixed>  $filtres
     * @return LengthAwarePaginator<int, Note>
     */
    public function paginer(array $filtres): LengthAwarePaginator
    {
        $tri = $filtres['sort_by'] ?? 'created_at';
        $tri = in_array($tri, IndexNoteRequest::TRIS_AUTORISES, true) ? $tri : 'created_at';
        $sens = ($filtres['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return Note::query()
            ->with(['etudiant', 'matiere'])
            ->when(filled($filtres['search'] ?? null), fn (Builder $query) => $query->whereHas(
                'etudiant',
                fn (Builder $etudiant) => app(EtudiantService::class)->appliquerRecherche($etudiant, (string) $filtres['search']),
            ))
            ->when(filled($filtres['etudiant_id'] ?? null), fn (Builder $query) => $query->where('etudiant_id', (int) $filtres['etudiant_id']))
            ->when(filled($filtres['matiere_id'] ?? null), fn (Builder $query) => $query->where('matiere_id', (int) $filtres['matiere_id']))
            ->when(filled($filtres['programme_matiere_id'] ?? null), fn (Builder $query) => $query->where('programme_matiere_id', (int) $filtres['programme_matiere_id']))
            ->when(filled($filtres['type'] ?? null), fn (Builder $query) => $query->where('type', (string) $filtres['type']))
            ->orderBy($tri, $sens)
            ->orderBy('id', $sens)
            ->paginate((int) ($filtres['per_page'] ?? self::PER_PAGE_DEFAUT))
            ->withQueryString();
    }

    /**
     * Création d'une note à partir de données validées (StoreNoteRequest ou formulaire) : le chemin
     * « programme » (programme_matiere_id) est prioritaire, à défaut le chemin historique (matiere_id).
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     */
    public function creer(array $donnees): Note
    {
        $etudiant = Etudiant::query()->findOrFail((int) $donnees['etudiant_id']);
        $type = TypeNote::fromInput($donnees['type'] ?? null)
            ?? throw ValidationException::withMessages(['type' => ['Le type de note doit être DS, EXAMEN ou TP.']]);

        // Chemin programme : uniquement par une feuille de notes (saisie, revue, approbation, publication).
        if (filled($donnees['programme_matiere_id'] ?? null)) {
            throw ValidationException::withMessages(['programme_matiere_id' => [
                'Les notes d\'une matière de programme se saisissent dans une feuille de notes, puis sont publiées après approbation.',
            ]]);
        }

        $note = $this->enregistrerHistorique($etudiant, Matiere::query()->findOrFail((int) ($donnees['matiere_id'] ?? 0)), $donnees['valeur'], $type);

        return $note->load(['etudiant', 'matiere']);
    }

    /**
     * Chemin historique (sans programme) : la note est rattachée à la matière seule. Il n'est ouvert
     * qu'aux étudiants dont la classe n'a pas de programme, afin qu'un même étudiant n'ait jamais
     * des notes saisies par deux chemins différents (décision D11 : le chemin historique est conservé).
     */
    public function enregistrerHistorique(Etudiant $etudiant, Matiere $matiere, string|int|float $valeur, TypeNote $type): Note
    {
        $centiemes = $this->centiemesValides($valeur);

        return DB::transaction(function () use ($etudiant, $matiere, $centiemes, $type): Note {
            if ($etudiant->classe()->first()?->programme_id !== null) {
                throw ValidationException::withMessages(['matiere_id' => [
                    'La classe de l\'étudiant est rattachée à un programme : la note doit être saisie sur une matière du programme (champ programme_matiere_id).',
                ]]);
            }

            $note = Note::query()->create([
                'etudiant_id' => $etudiant->getKey(),
                'matiere_id' => $matiere->getKey(),
                'programme_matiere_id' => null,
                'inscription_id' => $etudiant->inscriptionActive()->value('id'),
                'valeur' => Centiemes::formater($centiemes, 2),
                'type' => $type,
            ]);
            $this->journal->enregistrer('note.creee', $note, ['etudiant_id' => $note->etudiant_id, 'matiere_id' => $note->matiere_id, 'valeur' => $note->valeur, 'type' => $type->value]);

            return $note;
        });
    }

    /**
     * Seules la valeur et le type sont modifiables : l'étudiant et la matière d'une note ne changent
     * jamais (une erreur de rattachement se corrige en supprimant puis en ressaisissant la note).
     *
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(Note $note, array $donnees): Note
    {
        $this->verifierModifiable($note);
        $changements = [];

        if (array_key_exists('valeur', $donnees)) {
            $changements['valeur'] = Centiemes::formater($this->centiemesValides($donnees['valeur']), 2);
        }

        if (array_key_exists('type', $donnees)) {
            $changements['type'] = TypeNote::fromInput($donnees['type'])
                ?? throw ValidationException::withMessages(['type' => ['Le type de note doit être DS, EXAMEN ou TP.']]);
        }

        DB::transaction(function () use ($note, $changements): void {
            $avant = ['valeur' => $note->valeur, 'type' => $note->type->value];
            $note->update($changements);
            $this->journal->enregistrer('note.modifiee', $note, ['avant' => $avant, 'apres' => ['valeur' => $note->valeur, 'type' => $note->type->value]]);
        });

        return $note->refresh()->load(['etudiant', 'matiere']);
    }

    public function supprimer(Note $note): void
    {
        $this->verifierModifiable($note);

        DB::transaction(function () use ($note): void {
            $this->journal->enregistrer('note.supprimee', $note, ['etudiant_id' => $note->etudiant_id, 'matiere_id' => $note->matiere_id, 'valeur' => $note->valeur, 'type' => $note->type->value]);
            $note->delete();
        });
    }

    private function centiemesValides(mixed $valeur): int
    {
        $centiemes = is_string($valeur) || is_int($valeur) || is_float($valeur) ? Centiemes::depuis($valeur) : null;

        if ($centiemes === null || $centiemes > self::NOTE_MAX) {
            throw ValidationException::withMessages(['valeur' => ['La note doit être comprise entre 0 et 20 (deux décimales au plus).']]);
        }

        return $centiemes;
    }
}
