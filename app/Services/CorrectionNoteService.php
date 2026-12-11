<?php

namespace App\Services;

use App\Enums\StatutCorrectionNote;
use App\Enums\StatutSaisie;
use App\Models\CorrectionNote;
use App\Models\Note;
use App\Models\SaisieNote;
use App\Support\Centiemes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Correction d'une saisie publiée : demande motivée → décision (approbation ou rejet). La valeur d'origine reste
 * dans la demande (statut_avant, valeur_avant) et dans le journal ; seule une approbation change la saisie et
 * la note officielle correspondante, dans la même transaction. Rien n'est jamais réécrit silencieusement.
 */
class CorrectionNoteService
{
    private const NOTE_MAX = 2000;

    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly ResultatsAcademiquesService $resultats,
    ) {}

    /**
     * @throws ValidationException
     */
    public function demander(SaisieNote $saisie, string $statut, string|int|float|null $valeur, string $motif): CorrectionNote
    {
        $propose = StatutSaisie::tryFrom($statut)
            ?? throw ValidationException::withMessages(['statut_propose' => ['Statut proposé invalide.']]);
        $motif = trim($motif);

        if ($motif === '') {
            throw ValidationException::withMessages(['motif' => ['Le motif de la correction est obligatoire.']]);
        }

        $valeurProposee = null;

        if ($propose === StatutSaisie::Note) {
            $centiemes = $valeur === null ? null : Centiemes::depuis(str_replace(',', '.', trim((string) $valeur)));

            if ($centiemes === null || $centiemes > self::NOTE_MAX) {
                throw ValidationException::withMessages(['valeur_proposee' => ['La note doit être comprise entre 0 et 20 (deux décimales au plus).']]);
            }

            $valeurProposee = Centiemes::formater($centiemes, 2);
        }

        try {
            return DB::transaction(function () use ($saisie, $propose, $valeurProposee, $motif): CorrectionNote {
                $verrouillee = SaisieNote::query()->with('feuille')->whereKey($saisie->getKey())->lockForUpdate()->firstOrFail();

                if (! $verrouillee->feuille->statut->estPubliee()) {
                    throw ValidationException::withMessages(['statut_propose' => ['Seule une note publiée se corrige par une demande ; un brouillon se modifie directement.']]);
                }

                if ($verrouillee->statut === $propose && $verrouillee->valeur === $valeurProposee) {
                    throw ValidationException::withMessages(['valeur_proposee' => ['La valeur proposée est identique à la valeur publiée.']]);
                }

                $correction = new CorrectionNote([
                    'saisie_note_id' => $verrouillee->id,
                    'statut_avant' => $verrouillee->statut,
                    'valeur_avant' => $verrouillee->valeur,
                    'statut_propose' => $propose,
                    'valeur_proposee' => $valeurProposee,
                    'motif' => $motif,
                ]);
                $correction->demandee_par = Auth::user()?->id;
                $correction->save();

                $this->journal->enregistrer('feuille.correction_demandee', $verrouillee->feuille, [
                    'correction_id' => $correction->id, 'etudiant_id' => $verrouillee->etudiant_id, 'motif' => $motif,
                ]);

                return $correction;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['valeur_proposee' => ['Une demande de correction est déjà en attente pour cette note.']]);
            }

            throw $e;
        }
    }

    /**
     * @throws ValidationException
     */
    public function decider(CorrectionNote $correction, bool $approuver, ?string $motifDecision = null): CorrectionNote
    {
        $motifDecision = trim((string) $motifDecision);

        if (! $approuver && $motifDecision === '') {
            throw ValidationException::withMessages(['motif_decision' => ['Le motif du rejet est obligatoire.']]);
        }

        return DB::transaction(function () use ($correction, $approuver, $motifDecision): CorrectionNote {
            $verrouillee = CorrectionNote::query()->whereKey($correction->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouillee->statut !== StatutCorrectionNote::EnAttente) {
                throw ValidationException::withMessages(['motif_decision' => ['Cette demande a déjà été traitée.']]);
            }

            if ($verrouillee->demandee_par !== null && $verrouillee->demandee_par === Auth::user()?->id) {
                throw ValidationException::withMessages(['motif_decision' => ['La décision exige un autre compte que celui du demandeur.']]);
            }

            $saisie = SaisieNote::query()->with('feuille.programmeMatiere', 'etudiant')->whereKey($verrouillee->saisie_note_id)->lockForUpdate()->firstOrFail();

            if ($approuver) {
                // La saisie a pu changer depuis la demande (autre correction) : jamais d'écrasement silencieux.
                if ($saisie->statut !== $verrouillee->statut_avant || $saisie->valeur !== $verrouillee->valeur_avant) {
                    throw ValidationException::withMessages(['motif_decision' => ['La note a changé depuis la demande : rejetez-la et formulez une nouvelle demande.']]);
                }

                $this->appliquer($saisie, $verrouillee);
                // Résultats figés concernés : signalés « à recalculer », jamais modifiés silencieusement.
                $this->resultats->signalerCorrection($saisie->etudiant_id, $saisie->feuille->programmeMatiere, "Correction de note approuvée (demande n° {$verrouillee->id}).");
            }

            $verrouillee->statut = $approuver ? StatutCorrectionNote::Approuvee : StatutCorrectionNote::Rejetee;
            $verrouillee->decidee_par = Auth::user()?->id;
            $verrouillee->decidee_le = now();
            $verrouillee->motif_decision = $motifDecision === '' ? null : $motifDecision;
            $verrouillee->save();

            $this->journal->enregistrer($approuver ? 'feuille.correction_approuvee' : 'feuille.correction_rejetee', $saisie->feuille, [
                'correction_id' => $verrouillee->id,
                'etudiant_id' => $saisie->etudiant_id,
                'avant' => $verrouillee->statut_avant === StatutSaisie::Note ? $verrouillee->valeur_avant : $verrouillee->statut_avant->value,
                'apres' => $verrouillee->statut_propose === StatutSaisie::Note ? $verrouillee->valeur_proposee : $verrouillee->statut_propose->value,
            ]);

            return $verrouillee;
        });
    }

    /**
     * Met à jour la saisie et synchronise la note officielle (création, nouvelle valeur ou retrait).
     * Seul chemin d'écriture d'une note publiée : NoteService refuse de modifier ces notes.
     */
    private function appliquer(SaisieNote $saisie, CorrectionNote $correction): void
    {
        $saisie->statut = $correction->statut_propose;
        $saisie->valeur = $correction->valeur_proposee;
        $saisie->save();

        $feuille = $saisie->feuille;
        $officielle = Note::query()->where('feuille_notes_id', $feuille->id)->where('etudiant_id', $saisie->etudiant_id)->lockForUpdate()->first();

        // CHECK en base : une saisie « note » a toujours une valeur, absent et dispensé jamais.
        $valeur = $correction->valeur_proposee;
        if ($correction->statut_propose !== StatutSaisie::Note || $valeur === null) {
            $officielle?->delete();

            return;
        }

        if ($officielle !== null) {
            $officielle->valeur = $valeur;
            $officielle->save();

            return;
        }

        $note = new Note([
            'etudiant_id' => $saisie->etudiant_id,
            'matiere_id' => $feuille->programmeMatiere->matiere_id,
            'programme_matiere_id' => $feuille->programme_matiere_id,
            'inscription_id' => $saisie->etudiant->inscriptionActive()->value('id'),
            'valeur' => $correction->valeur_proposee,
            'type' => $feuille->type,
        ]);
        $note->feuille_notes_id = $feuille->id;
        $note->save();
    }
}
