<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StatutEvaluation;
use App\Enums\StatutRegleAcademique;
use App\Models\AnneeUniversitaire;
use App\Models\ComposanteEvaluation;
use App\Models\Programme;
use App\Models\RegleAcademique;
use App\Models\User;
use App\Support\ParametresAcademiques;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Versions de règles académiques : brouillon modifiable → soumise (complète) → approuvée par un AUTRE compte que
 * l'auteur et le soumettant → retirée (archivée) à l'approbation suivante. Une seule version en vigueur par année ;
 * une version approuvée est immuable ; une version incomplète n'est jamais soumise ni activée. Tout est journalisé.
 */
class RegleAcademiqueService
{
    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly RegleEvaluationService $configurations,
    ) {}

    /**
     * @param  array<string, mixed>  $parametres
     *
     * @throws ValidationException
     */
    public function creer(AnneeUniversitaire $annee, string $libelle, array $parametres, ?string $source = null, ?string $applicableDu = null, ?string $applicableAu = null): RegleAcademique
    {
        $this->valider($libelle, $parametres, $applicableDu, $applicableAu);

        return DB::transaction(function () use ($annee, $libelle, $parametres, $source, $applicableDu, $applicableAu): RegleAcademique {
            AnneeUniversitaire::query()->whereKey($annee->id)->lockForUpdate()->first();
            $version = new RegleAcademique(['libelle' => trim($libelle), 'parametres' => $parametres, 'source' => $source, 'applicable_du' => $applicableDu, 'applicable_au' => $applicableAu]);
            $version->annee_universitaire_id = $annee->id;
            $version->version = (int) RegleAcademique::query()->where('annee_universitaire_id', $annee->id)->max('version') + 1;
            $version->creee_par = Auth::user()?->id;
            $version->save();
            $this->journal->enregistrer('regles_academiques.creee', $version, ['annee' => $annee->libelle, 'version' => $version->version, 'parametres' => $parametres]);

            return $version;
        });
    }

    /**
     * @param  array<string, mixed>  $parametres
     *
     * @throws ValidationException
     */
    public function modifier(RegleAcademique $version, string $libelle, array $parametres, ?string $source = null, ?string $applicableDu = null, ?string $applicableAu = null): RegleAcademique
    {
        $this->valider($libelle, $parametres, $applicableDu, $applicableAu);

        return DB::transaction(function () use ($version, $libelle, $parametres, $source, $applicableDu, $applicableAu): RegleAcademique {
            $courante = $this->verrouiller($version);

            if ($courante->statut !== StatutRegleAcademique::Brouillon) {
                throw ValidationException::withMessages(['statut' => ['Seul un brouillon se modifie : une version soumise doit être renvoyée, une version approuvée est immuable.']]);
            }

            $avant = $courante->parametres;
            $courante->fill(['libelle' => trim($libelle), 'parametres' => $parametres, 'source' => $source, 'applicable_du' => $applicableDu, 'applicable_au' => $applicableAu])->save();
            $this->journal->enregistrer('regles_academiques.modifiee', $courante, ['avant' => $avant, 'apres' => $parametres]);

            return $courante;
        });
    }

    /**
     * Soumission à l'approbation : uniquement une version complète (aucun paramètre non décidé).
     *
     * @throws ValidationException
     */
    public function soumettre(RegleAcademique $version): RegleAcademique
    {
        return DB::transaction(function () use ($version): RegleAcademique {
            $courante = $this->verrouiller($version);

            if ($courante->statut !== StatutRegleAcademique::Brouillon) {
                throw ValidationException::withMessages(['statut' => ['Seul un brouillon peut être soumis.']]);
            }

            $this->exigerComplete($courante);
            $courante->statut = StatutRegleAcademique::Soumise;
            $courante->soumise_par = Auth::user()?->id;
            $courante->soumise_le = now();
            $courante->motif_renvoi = null;
            $courante->save();
            $this->journal->enregistrer('regles_academiques.soumise', $courante, ['version' => $courante->version]);

            return $courante;
        });
    }

    /**
     * @throws ValidationException
     */
    public function renvoyer(RegleAcademique $version, string $motif): RegleAcademique
    {
        $motif = trim($motif);

        if ($motif === '') {
            throw ValidationException::withMessages(['motif_renvoi' => ['Le motif du renvoi est obligatoire.']]);
        }

        return DB::transaction(function () use ($version, $motif): RegleAcademique {
            $courante = $this->verrouiller($version);

            if ($courante->statut !== StatutRegleAcademique::Soumise) {
                throw ValidationException::withMessages(['statut' => ['Seule une version soumise peut être renvoyée.']]);
            }

            $courante->statut = StatutRegleAcademique::Brouillon;
            $courante->motif_renvoi = $motif;
            $courante->save();
            $this->journal->enregistrer('regles_academiques.renvoyee', $courante, ['motif' => $motif]);

            return $courante;
        });
    }

    /**
     * @throws ValidationException
     */
    public function approuver(RegleAcademique $version): RegleAcademique
    {
        return DB::transaction(function () use ($version): RegleAcademique {
            // Sérialise les approbations d'une même année (l'index unique partiel reste le dernier rempart).
            AnneeUniversitaire::query()->whereKey($version->annee_universitaire_id)->lockForUpdate()->first();
            $courante = $this->verrouiller($version);

            if ($courante->statut !== StatutRegleAcademique::Soumise) {
                throw ValidationException::withMessages(['statut' => ['Seule une version soumise peut être approuvée.']]);
            }

            $acteur = Auth::user()?->id;

            if ($acteur === null || in_array($acteur, [$courante->creee_par, $courante->soumise_par], true)) {
                throw ValidationException::withMessages(['statut' => ['L\'auteur ou le soumettant d\'une version de règles ne peut pas l\'approuver lui-même.']]);
            }

            $this->valider($courante->libelle, $courante->parametres, $courante->applicable_du?->toDateString(), $courante->applicable_au?->toDateString());
            $this->exigerComplete($courante);

            $precedente = RegleAcademique::query()->where('annee_universitaire_id', $courante->annee_universitaire_id)
                ->where('statut', StatutRegleAcademique::Approuvee->value)->lockForUpdate()->first();

            if ($precedente !== null) {
                $precedente->statut = StatutRegleAcademique::Retiree;
                $precedente->save();
                $this->journal->enregistrer('regles_academiques.retiree', $precedente, ['remplacee_par' => $courante->id]);
            }

            $courante->statut = StatutRegleAcademique::Approuvee;
            $courante->approuvee_par = $acteur;
            $courante->approuvee_le = now();
            $courante->save();
            $this->journal->enregistrer('regles_academiques.approuvee', $courante, ['version' => $courante->version, 'remplace' => $precedente?->id]);

            return $courante;
        });
    }

    /**
     * Comptes pouvant approuver cette version (actifs, permission de gestion, ni auteur ni soumettant).
     * Vide : l'approbation est impossible tant qu'un second approbateur n'a pas été désigné (via RoleService).
     *
     * @return Builder<User>
     */
    public function approbateursPossibles(RegleAcademique $version): Builder
    {
        $roles = array_values(array_map(fn (Role $r): string => $r->value, array_filter(Role::cases(), fn (Role $r): bool => in_array(Permission::ReglesAcademiquesGerer, $r->permissions(), true))));

        return User::query()->where('actif', true)
            ->whereHas('attributionsRoles', fn (Builder $q) => $q->whereIn('role', $roles))
            ->whereNotIn('id', array_values(array_filter([$version->creee_par, $version->soumise_par])));
    }

    /**
     * Version en vigueur pour l'année du programme ; null si l'année ou la version manque.
     */
    public function enVigueur(Programme $programme): ?RegleAcademique
    {
        if ($programme->annee_universitaire_id === null) {
            return null;
        }

        return RegleAcademique::query()->where('annee_universitaire_id', $programme->annee_universitaire_id)
            ->where('statut', StatutRegleAcademique::Approuvee->value)->first();
    }

    /**
     * Configurations incomplètes ou invalides d'un programme, pour la version donnée (ou sans version).
     *
     * @return list<array{niveau: string, code: string, probleme: string}>
     */
    public function diagnostic(Programme $programme, ?RegleAcademique $version = null): array
    {
        $programme->loadMissing(['unites.matieres.matiere', 'unites.matieres.regles']);
        $p = $version === null ? null : ParametresAcademiques::depuis($version->parametres);
        $groupees = DB::table('groupe_option_unites')->whereIn('unite_enseignement_id', $programme->unites->pluck('id'))->pluck('unite_enseignement_id')->all();
        $problemes = [];

        if ($programme->annee_universitaire_id === null) {
            $problemes[] = ['niveau' => 'programme', 'code' => $programme->libelleCourt(), 'probleme' => 'Aucune année universitaire (D01) : aucune version de règles ne s\'applique.'];
        } elseif ($this->enVigueur($programme) === null) {
            $problemes[] = ['niveau' => 'programme', 'code' => $programme->libelleCourt(), 'probleme' => 'Aucune version de règles approuvée pour l\'année.'];
        }

        foreach ($programme->unites->sortBy(['semestre', 'code']) as $unite) {
            if ($unite->optionnelle && ! in_array($unite->id, $groupees, true)) {
                $problemes[] = ['niveau' => 'ue', 'code' => $unite->code, 'probleme' => 'UE optionnelle hors de tout groupe d\'options (D-OPT-01) : exclue des calculs, semestre non calculable.'];
            }

            if ($p?->ponderationSemestre === 'coefficient' && $unite->coefficient === null) {
                $problemes[] = ['niveau' => 'ue', 'code' => $unite->code, 'probleme' => 'Coefficient d\'UE manquant.'];
            }

            if (($p?->ponderationSemestre === 'credits' || $p?->ponderationAnnee === 'credits' || $p?->progression === 'credits_minimum') && $unite->credits === null) {
                $problemes[] = ['niveau' => 'ue', 'code' => $unite->code, 'probleme' => 'Crédits d\'UE manquants.'];
            }

            foreach ($unite->matieres as $pm) {
                $code = $pm->code_ecue ?? $pm->matiere->intitule;

                if (! $this->configurations->estCalculable($pm)) {
                    $statut = $pm->evaluation_statut === StatutEvaluation::Verifie ? 'pondérations invalides' : $pm->evaluation_statut->value;
                    $problemes[] = ['niveau' => 'ecue', 'code' => $code, 'probleme' => "Configuration d'évaluation non calculable ({$statut})."];
                }

                if ($p?->ponderationUe === 'coefficient' && $pm->coefficient === null) {
                    $problemes[] = ['niveau' => 'ecue', 'code' => $code, 'probleme' => 'Coefficient d\'ECUE manquant.'];
                }

                if ($p?->ponderationUe === 'credits' && $pm->credits === null) {
                    $problemes[] = ['niveau' => 'ecue', 'code' => $code, 'probleme' => 'Crédits d\'ECUE manquants.'];
                }
            }
        }

        return $problemes;
    }

    /**
     * Paramètres non décidés d'une version (affichés comme « en attente de décision »).
     *
     * @return list<string>
     */
    public function parametresNonDecides(RegleAcademique $version): array
    {
        return ParametresAcademiques::depuis($version->parametres)->nonDecides();
    }

    private function verrouiller(RegleAcademique $version): RegleAcademique
    {
        return RegleAcademique::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws ValidationException
     */
    private function exigerComplete(RegleAcademique $version): void
    {
        $manquants = $this->parametresNonDecides($version);

        if ($manquants !== []) {
            throw ValidationException::withMessages(['parametres' => ['Version incomplète, paramètres non décidés : '.implode(' ; ', $manquants).'.']]);
        }
    }

    /**
     * @param  array<string, mixed>  $parametres
     *
     * @throws ValidationException
     */
    private function valider(string $libelle, array $parametres, ?string $applicableDu, ?string $applicableAu): void
    {
        $erreurs = ParametresAcademiques::erreurs($parametres, array_values(ComposanteEvaluation::query()->get()->map(fn (ComposanteEvaluation $c): string => $c->code)->all()));

        if (trim($libelle) === '' || mb_strlen(trim($libelle)) > 150) {
            $erreurs['libelle'] = ['Libellé obligatoire (150 caractères au plus).'];
        }

        foreach (['applicable_du' => $applicableDu, 'applicable_au' => $applicableAu] as $champ => $date) {
            if ($date !== null && $date !== '' && strtotime($date) === false) {
                $erreurs[$champ] = ['Date invalide.'];
            }
        }

        if ($applicableDu && $applicableAu && strtotime($applicableDu) > strtotime($applicableAu)) {
            $erreurs['applicable_au'] = ['La fin d\'application précède son début.'];
        }

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }
    }
}
