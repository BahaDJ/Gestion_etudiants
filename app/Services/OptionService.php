<?php

namespace App\Services;

use App\Enums\StatutChoixOption;
use App\Models\ChoixOption;
use App\Models\Etudiant;
use App\Models\GroupeOption;
use App\Models\Programme;
use App\Models\UniteEnseignement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Choix des UE optionnelles (D-OPT) : un groupe d'UE optionnelles d'un semestre, un nombre de choix exact, une
 * période. L'étudiant choisit (dans la période, dans son programme, sans doublon ni dépassement), l'administration
 * valide ou rejette (motif) ; un choix validé n'est annulé que par l'administration (motif). Aucun choix automatique.
 * Prérequis et incompatibilités entre groupes : non modélisés (aucune règle définie). Tout est journalisé.
 */
class OptionService
{
    public function __construct(
        private readonly ResultatsAcademiquesService $resultats,
        private readonly JournalAuditService $journal,
    ) {}

    /**
     * @param  list<int>  $uniteIds
     *
     * @throws ValidationException
     */
    public function creerGroupe(Programme $programme, int $semestre, string $libelle, int $nombreChoix, array $uniteIds, ?string $debut = null, ?string $fin = null): GroupeOption
    {
        $libelle = trim($libelle);
        $unites = UniteEnseignement::query()->whereIn('id', $uniteIds)->get();

        $erreurs = array_filter([
            'libelle' => $libelle === '' || mb_strlen($libelle) > 150 ? 'Libellé obligatoire (150 caractères au plus).' : null,
            'unites' => $unites->count() !== count(array_unique($uniteIds)) || $unites->contains(fn (UniteEnseignement $u) => $u->programme_id !== $programme->id || $u->semestre !== $semestre || ! $u->optionnelle)
                ? 'Seules des UE optionnelles de ce programme et de ce semestre peuvent former un groupe.' : null,
            'nombre_choix' => $nombreChoix < 1 || $nombreChoix > $unites->count() ? 'Le nombre de choix doit être compris entre 1 et le nombre d\'UE du groupe.' : null,
            'choix_fin' => $debut && $fin && strtotime($debut) >= strtotime($fin) ? 'La fin de la période doit suivre son début.' : null,
        ]);

        if ($erreurs !== []) {
            throw ValidationException::withMessages(array_map(fn (string $m) => [$m], $erreurs));
        }

        try {
            return DB::transaction(function () use ($programme, $semestre, $libelle, $nombreChoix, $unites, $debut, $fin): GroupeOption {
                $groupe = new GroupeOption;
                $groupe->forceFill(['programme_id' => $programme->id, 'semestre' => $semestre, 'libelle' => $libelle, 'nombre_choix' => $nombreChoix, 'choix_debut' => $debut ?: null, 'choix_fin' => $fin ?: null])->save();
                $groupe->unites()->attach($unites->pluck('id'));
                $this->journal->enregistrer('options.groupe_cree', $groupe, ['semestre' => $semestre, 'nombre_choix' => $nombreChoix, 'unites' => $unites->pluck('code')->all()]);

                return $groupe;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['unites' => ['Une de ces UE appartient déjà à un autre groupe d\'options.']]);
            }

            throw $e;
        }
    }

    /**
     * brouillon → ouvert → ferme (et ferme → ouvert pour prolonger, journalisé).
     *
     * @throws ValidationException
     */
    public function changerStatut(GroupeOption $groupe, string $statut, ?string $debut = null, ?string $fin = null): GroupeOption
    {
        if (! in_array($statut, ['ouvert', 'ferme'], true)) {
            throw ValidationException::withMessages(['statut' => ['Statut invalide.']]);
        }

        return DB::transaction(function () use ($groupe, $statut, $debut, $fin): GroupeOption {
            $courant = GroupeOption::query()->whereKey($groupe->id)->lockForUpdate()->firstOrFail();
            $avant = ['statut' => $courant->statut, 'choix_debut' => $courant->choix_debut?->toIso8601String(), 'choix_fin' => $courant->choix_fin?->toIso8601String()];
            $courant->forceFill(['statut' => $statut, 'choix_debut' => $debut ?: $courant->choix_debut, 'choix_fin' => $fin ?: $courant->choix_fin])->save();
            $this->journal->enregistrer('options.groupe_statut', $courant, ['avant' => $avant, 'apres' => ['statut' => $statut, 'choix_debut' => $courant->choix_debut?->toIso8601String(), 'choix_fin' => $courant->choix_fin?->toIso8601String()]]);

            return $courant;
        });
    }

    /**
     * @throws ValidationException
     */
    public function choisir(GroupeOption $groupe, Etudiant $etudiant, UniteEnseignement $unite): ChoixOption
    {
        try {
            return DB::transaction(function () use ($groupe, $etudiant, $unite): ChoixOption {
                $courant = GroupeOption::query()->with('unites:id')->whereKey($groupe->id)->lockForUpdate()->firstOrFail();
                Etudiant::query()->whereKey($etudiant->id)->lockForUpdate()->first();

                if (! $courant->periodeOuverte()) {
                    throw ValidationException::withMessages(['groupe' => ['La période de choix de ce groupe n\'est pas ouverte.']]);
                }

                if ($etudiant->classe->programme_id !== $courant->programme_id) {
                    throw ValidationException::withMessages(['groupe' => ['Ce groupe d\'options n\'appartient pas à votre programme.']]);
                }

                if (! $courant->unites->contains('id', $unite->id)) {
                    throw ValidationException::withMessages(['unite' => ['Cette UE ne fait pas partie du groupe.']]);
                }

                $actifs = ChoixOption::query()->where('groupe_option_id', $courant->id)->where('etudiant_id', $etudiant->id)->whereIn('statut', StatutChoixOption::actifs())->get();

                if ($actifs->contains('unite_enseignement_id', $unite->id)) {
                    throw ValidationException::withMessages(['unite' => ['UE déjà choisie.']]);
                }

                if ($actifs->count() >= $courant->nombre_choix) {
                    throw ValidationException::withMessages(['unite' => ["Nombre maximal de choix atteint ({$courant->nombre_choix})."]]);
                }

                $choix = new ChoixOption;
                $choix->forceFill(['groupe_option_id' => $courant->id, 'etudiant_id' => $etudiant->id, 'unite_enseignement_id' => $unite->id, 'statut' => StatutChoixOption::Soumis])->save();
                $this->journal->enregistrer('options.choix_soumis', $choix, ['etudiant_id' => $etudiant->id, 'ue' => $unite->code]);

                return $choix;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['unite' => ['UE déjà choisie.']]);
            }

            throw $e;
        }
    }

    /**
     * Retrait par l'étudiant d'un choix encore en attente, pendant la période.
     *
     * @throws ValidationException
     */
    public function retirer(ChoixOption $choix): ChoixOption
    {
        return DB::transaction(function () use ($choix): ChoixOption {
            $courant = $this->verrouiller($choix);

            if ($courant->statut !== StatutChoixOption::Soumis || ! $courant->groupe->periodeOuverte()) {
                throw ValidationException::withMessages(['choix' => ['Seul un choix en attente peut être retiré, pendant la période de choix. Un choix validé ne change que par décision administrative.']]);
            }

            return $this->changer($courant, StatutChoixOption::Retire, null, 'options.choix_retire');
        });
    }

    /**
     * @throws ValidationException
     */
    public function decider(ChoixOption $choix, bool $valider, ?string $motif = null): ChoixOption
    {
        $motif = trim((string) $motif);

        if (! $valider && $motif === '') {
            throw ValidationException::withMessages(['motif_decision' => ['Le motif du rejet est obligatoire.']]);
        }

        return DB::transaction(function () use ($choix, $valider, $motif): ChoixOption {
            $courant = $this->verrouiller($choix);

            if ($courant->statut !== StatutChoixOption::Soumis) {
                throw ValidationException::withMessages(['choix' => ['Seul un choix en attente se décide.']]);
            }

            if ($valider && ChoixOption::query()->where('groupe_option_id', $courant->groupe_option_id)->where('etudiant_id', $courant->etudiant_id)
                ->where('statut', StatutChoixOption::Valide->value)->count() >= $courant->groupe->nombre_choix) {
                throw ValidationException::withMessages(['choix' => ['Le nombre de choix validés est déjà atteint pour cet étudiant.']]);
            }

            $this->changer($courant, $valider ? StatutChoixOption::Valide : StatutChoixOption::Rejete, $motif, $valider ? 'options.choix_valide' : 'options.choix_rejete');

            // Un choix validé change les UE retenues : un résultat déjà figé (non calculable faute de choix) est signalé.
            if ($valider) {
                $this->resultats->signaler($courant->etudiant_id, $courant->groupe->programme_id, "Choix d'option validé (n° {$courant->id}).");
            }

            return $courant;
        });
    }

    /**
     * Annulation administrative d'un choix validé (motif) ; les résultats figés concernés sont signalés.
     *
     * @throws ValidationException
     */
    public function annuler(ChoixOption $choix, string $motif): ChoixOption
    {
        $motif = trim($motif);

        if ($motif === '') {
            throw ValidationException::withMessages(['motif_decision' => ['Le motif de l\'annulation est obligatoire.']]);
        }

        return DB::transaction(function () use ($choix, $motif): ChoixOption {
            $courant = $this->verrouiller($choix);

            if ($courant->statut !== StatutChoixOption::Valide) {
                throw ValidationException::withMessages(['choix' => ['Seul un choix validé peut être annulé.']]);
            }

            $this->changer($courant, StatutChoixOption::Annule, $motif, 'options.choix_annule');
            $this->resultats->signaler($courant->etudiant_id, $courant->groupe->programme_id, "Choix d'option annulé (n° {$courant->id}).");

            return $courant;
        });
    }

    /**
     * Étudiants du programme dont le nombre de choix validés dans le groupe n'est pas atteint.
     *
     * @return Collection<int, array{etudiant: Etudiant, valides: int}>
     */
    public function incomplets(GroupeOption $groupe): Collection
    {
        $valides = ChoixOption::query()->where('groupe_option_id', $groupe->id)->where('statut', StatutChoixOption::Valide->value)
            ->selectRaw('etudiant_id, count(*) as n')->groupBy('etudiant_id')->pluck('n', 'etudiant_id');

        return Etudiant::query()->whereHas('classe', fn ($q) => $q->where('programme_id', $groupe->programme_id))->orderBy('nom')->orderBy('prenom')->get()
            ->map(fn (Etudiant $e) => ['etudiant' => $e, 'valides' => (int) ($valides[$e->id] ?? 0)])
            ->filter(fn (array $l) => $l['valides'] < $groupe->nombre_choix)->values()->toBase();
    }

    private function verrouiller(ChoixOption $choix): ChoixOption
    {
        return ChoixOption::query()->with('groupe')->whereKey($choix->id)->lockForUpdate()->firstOrFail();
    }

    private function changer(ChoixOption $choix, StatutChoixOption $statut, ?string $motif, string $action): ChoixOption
    {
        $avant = $choix->statut->value;
        $choix->forceFill(['statut' => $statut, 'decide_par' => Auth::user()?->id, 'decide_le' => now(), 'motif_decision' => $motif === '' ? null : $motif])->save();
        $this->journal->enregistrer($action, $choix, ['etudiant_id' => $choix->etudiant_id, 'de' => $avant, 'vers' => $statut->value, 'motif' => $motif]);

        return $choix;
    }
}
