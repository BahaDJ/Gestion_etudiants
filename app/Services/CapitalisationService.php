<?php

namespace App\Services;

use App\Enums\StatutCapitalisation;
use App\Models\Etudiant;
use App\Models\ResultatAcademique;
use App\Models\UeCapitalisee;
use App\Models\UniteEnseignement;
use App\Support\NoeudResultat;
use App\Support\ParametresAcademiques;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Capitalisation d'UE (D-CAP) : une UE acquise dans un résultat officiel figé (contexte d'origine conservé) est
 * reconnue pour une UE du programme suivi ensuite, par une décision EXPLICITE : proposition motivée, approbation
 * par un autre compte, révocation motivée. Aucune équivalence n'est déduite (même code ou non) ; l'éligibilité suit
 * la version de règles du résultat d'origine. Une décision signale les résultats figés concernés « à recalculer ».
 */
class CapitalisationService
{
    public function __construct(
        private readonly ResultatsAcademiquesService $resultats,
        private readonly JournalAuditService $journal,
    ) {}

    /**
     * UE acquises dans d'autres programmes, capitalisables selon les règles de leur année, pas encore capitalisées.
     *
     * @return list<array{resultat: ResultatAcademique, ue: array<string, mixed>, unite: UniteEnseignement, eligible: bool|null, raison: string}>
     */
    public function candidates(Etudiant $etudiant): array
    {
        $programmeActuel = $etudiant->classe->programme_id;
        $prises = UeCapitalisee::query()->where('etudiant_id', $etudiant->id)
            ->whereIn('statut', [StatutCapitalisation::Proposee->value, StatutCapitalisation::Approuvee->value])->pluck('unite_enseignement_id')->all();
        $candidates = [];

        $resultats = ResultatAcademique::query()->with('regleAcademique', 'programme.anneeUniversitaire')->where('etudiant_id', $etudiant->id)
            ->where('actif', true)->where('periode', '!=', 'ANNEE')->where('programme_id', '!=', $programmeActuel ?? 0)
            ->orderByRaw("session = 'controle' DESC")->get()
            ->unique(fn (ResultatAcademique $r) => $r->programme_id.'-'.$r->periode);

        foreach ($resultats as $resultat) {
            foreach ($resultat->detail['arbre']['enfants'] ?? [] as $ue) {
                $unite = UniteEnseignement::query()->find((int) ($ue['ref'] ?? 0));

                if ($unite === null || in_array($unite->id, $prises, true) || $ue['statut'] !== NoeudResultat::CALCULE
                    || ! in_array($ue['decision'], [NoeudResultat::VALIDEE, NoeudResultat::VALIDEE_COMPENSATION], true)) {
                    continue;
                }

                [$eligible, $raison] = $this->eligibilite($resultat, $ue);
                $candidates[] = ['resultat' => $resultat, 'ue' => $ue, 'unite' => $unite, 'eligible' => $eligible, 'raison' => $raison];
            }
        }

        return $candidates;
    }

    /**
     * @throws ValidationException
     */
    public function proposer(Etudiant $etudiant, ResultatAcademique $source, int $uniteSourceId, UniteEnseignement $cible, string $motif): UeCapitalisee
    {
        $motif = trim($motif);

        if ($motif === '') {
            throw ValidationException::withMessages(['motif' => ['La justification de la reconnaissance est obligatoire.']]);
        }

        if (! $source->actif || $source->etudiant_id !== $etudiant->id) {
            throw ValidationException::withMessages(['resultat' => ['Le résultat d\'origine doit être un résultat officiel actif de cet étudiant.']]);
        }

        $ue = array_find($source->detail['arbre']['enfants'] ?? [], fn (array $n): bool => ($n['ref'] ?? null) === $uniteSourceId);

        if ($ue === null || $ue['statut'] !== NoeudResultat::CALCULE || $ue['moyenne_exacte'] === null) {
            throw ValidationException::withMessages(['resultat' => ['Cette UE n\'a pas de résultat officiel calculé dans le résultat d\'origine.']]);
        }

        [$eligible, $raison] = $this->eligibilite($source, $ue);

        if ($eligible !== true) {
            throw ValidationException::withMessages(['resultat' => ["UE non capitalisable : {$raison}"]]);
        }

        if ($cible->programme_id !== $etudiant->classe->programme_id || $cible->programme_id === $source->programme_id) {
            throw ValidationException::withMessages(['ue_reconnue_id' => ['L\'UE reconnue doit appartenir au programme actuellement suivi par l\'étudiant (autre que celui d\'origine).']]);
        }

        $origine = UniteEnseignement::query()->with('programme')->findOrFail($uniteSourceId);
        $differences = array_values(array_filter([
            $origine->code !== $cible->code ? "code {$origine->code} → {$cible->code}" : null,
            $origine->credits !== $cible->credits ? "crédits {$origine->credits} → {$cible->credits}" : null,
            (string) $origine->coefficient !== (string) $cible->coefficient ? "coefficient {$origine->coefficient} → {$cible->coefficient}" : null,
        ]));

        try {
            return DB::transaction(function () use ($etudiant, $source, $origine, $ue, $cible, $motif, $differences): UeCapitalisee {
                Etudiant::query()->whereKey($etudiant->id)->lockForUpdate()->first();
                $capitalisation = new UeCapitalisee;
                $capitalisation->forceFill([
                    'etudiant_id' => $etudiant->id, 'unite_enseignement_id' => $origine->id, 'resultat_academique_id' => $source->id,
                    'annee_universitaire_id' => $origine->programme->annee_universitaire_id, 'code_ue' => $origine->code, 'intitule_ue' => $origine->intitule,
                    'credits' => $origine->credits, 'coefficient' => $origine->coefficient, 'moyenne_exacte' => $ue['moyenne_exacte'], 'moyenne' => $ue['moyenne'],
                    'decision' => $ue['decision'], 'ue_reconnue_id' => $cible->id, 'statut' => StatutCapitalisation::Proposee, 'motif' => $motif,
                    'proposee_par' => Auth::user()?->id,
                ])->save();
                $this->journal->enregistrer('capitalisation.proposee', $capitalisation, ['etudiant_id' => $etudiant->id, 'ue_origine' => $origine->code, 'ue_reconnue' => $cible->code, 'resultat' => $source->id, 'differences' => $differences, 'motif' => $motif]);

                return $capitalisation;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['ue_reconnue_id' => ['Cette UE fait déjà l\'objet d\'une capitalisation en cours ou approuvée.']]);
            }

            throw $e;
        }
    }

    /**
     * @throws ValidationException
     */
    public function decider(UeCapitalisee $capitalisation, bool $approuver, ?string $motif = null): UeCapitalisee
    {
        $motif = trim((string) $motif);

        if (! $approuver && $motif === '') {
            throw ValidationException::withMessages(['motif_decision' => ['Le motif du rejet est obligatoire.']]);
        }

        return DB::transaction(function () use ($capitalisation, $approuver, $motif): UeCapitalisee {
            $courante = UeCapitalisee::query()->with('ueReconnue')->whereKey($capitalisation->id)->lockForUpdate()->firstOrFail();

            if ($courante->statut !== StatutCapitalisation::Proposee) {
                throw ValidationException::withMessages(['statut' => ['Seule une proposition en attente se décide.']]);
            }

            if ($courante->proposee_par !== null && $courante->proposee_par === Auth::user()?->id) {
                throw ValidationException::withMessages(['statut' => ['La décision exige un autre compte que celui qui a proposé la capitalisation.']]);
            }

            $courante->forceFill([
                'statut' => $approuver ? StatutCapitalisation::Approuvee : StatutCapitalisation::Rejetee,
                'decidee_par' => Auth::user()?->id, 'decidee_le' => now(), 'motif_decision' => $motif === '' ? null : $motif,
            ])->save();
            $this->journal->enregistrer($approuver ? 'capitalisation.approuvee' : 'capitalisation.rejetee', $courante, ['etudiant_id' => $courante->etudiant_id, 'motif' => $motif]);

            if ($approuver) {
                $this->resultats->signaler($courante->etudiant_id, $courante->ueReconnue->programme_id, "Capitalisation approuvée (n° {$courante->id}).");
            }

            return $courante;
        });
    }

    /**
     * @throws ValidationException
     */
    public function revoquer(UeCapitalisee $capitalisation, string $motif): UeCapitalisee
    {
        $motif = trim($motif);

        if ($motif === '') {
            throw ValidationException::withMessages(['motif_revocation' => ['Le motif de la révocation est obligatoire.']]);
        }

        return DB::transaction(function () use ($capitalisation, $motif): UeCapitalisee {
            $courante = UeCapitalisee::query()->with('ueReconnue')->whereKey($capitalisation->id)->lockForUpdate()->firstOrFail();

            if ($courante->statut !== StatutCapitalisation::Approuvee) {
                throw ValidationException::withMessages(['statut' => ['Seule une capitalisation approuvée peut être révoquée.']]);
            }

            $courante->forceFill(['statut' => StatutCapitalisation::Revoquee, 'revoquee_par' => Auth::user()?->id, 'revoquee_le' => now(), 'motif_revocation' => $motif])->save();
            $this->journal->enregistrer('capitalisation.revoquee', $courante, ['etudiant_id' => $courante->etudiant_id, 'motif' => $motif]);
            $this->resultats->signaler($courante->etudiant_id, $courante->ueReconnue->programme_id, "Capitalisation révoquée (n° {$courante->id}).");

            return $courante;
        });
    }

    /**
     * @return Collection<int, UeCapitalisee>
     */
    public function pour(Etudiant $etudiant): Collection
    {
        return UeCapitalisee::query()->with(['ueReconnue', 'anneeUniversitaire'])->where('etudiant_id', $etudiant->id)->orderByDesc('id')->get()->toBase();
    }

    /**
     * Éligibilité selon la version de règles du résultat d'origine : [true|false|null (non décidé), raison].
     *
     * @param  array<string, mixed>  $ue
     * @return array{0: bool|null, 1: string}
     */
    private function eligibilite(ResultatAcademique $resultat, array $ue): array
    {
        $regle = ParametresAcademiques::depuis($resultat->regleAcademique->parametres)->capitalisation;

        return match (true) {
            $regle === null => [null, 'Règle de capitalisation non décidée pour l\'année d\'origine (D-CAP-01).'],
            $regle === 'aucune' => [false, 'Les règles de l\'année d\'origine ne prévoient aucune capitalisation.'],
            $ue['decision'] === NoeudResultat::VALIDEE => [true, 'UE validée.'],
            $ue['decision'] === NoeudResultat::VALIDEE_COMPENSATION && $regle === 'ue_validee' => [true, 'UE validée par compensation (capitalisable selon les règles).'],
            $ue['decision'] === NoeudResultat::VALIDEE_COMPENSATION => [false, 'UE validée par compensation : non capitalisable selon les règles de l\'année d\'origine.'],
            default => [false, 'UE non validée.'],
        };
    }
}
