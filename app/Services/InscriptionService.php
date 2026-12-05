<?php

namespace App\Services;

use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Inscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Historique d'inscription (D08). Seul point d'écriture des inscriptions.
 *
 * Invariants : au plus une inscription active par étudiant (index unique partiel en base) ;
 * etudiants.classe_id = classe de l'inscription active ; le programme d'une inscription est celui de la
 * classe au moment de l'inscription, et doit appartenir à l'année de l'inscription. Aucune règle de
 * passage ni de redoublement n'est appliquée automatiquement : chaque inscription est une décision explicite.
 */
class InscriptionService
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @param  array{classe_id: int|string, annee_universitaire_id: int|string, date_debut?: ?string, motif?: ?string}  $donnees  Données validées (StoreInscriptionRequest).
     *
     * @throws ValidationException
     */
    public function inscrire(Etudiant $etudiant, array $donnees): Inscription
    {
        return DB::transaction(function () use ($etudiant, $donnees): Inscription {
            $verrouille = Etudiant::query()->whereKey($etudiant->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouille->inscriptionActive()->exists()) {
                throw ValidationException::withMessages(['classe_id' => ['L\'étudiant a déjà une inscription active : clôturez-la ou changez sa classe.']]);
            }

            $classe = Classe::query()->findOrFail((int) $donnees['classe_id']);
            $annee = AnneeUniversitaire::query()->findOrFail((int) $donnees['annee_universitaire_id']);

            $inscription = $this->creer($verrouille, $classe, $annee, $donnees['date_debut'] ?? null, $donnees['motif'] ?? null);
            $this->journal->enregistrer('inscription.creee', $inscription, ['etudiant_id' => $verrouille->id, 'classe_id' => $classe->id, 'annee' => $annee->libelle]);

            return $inscription;
        });
    }

    /**
     * Change la classe d'un étudiant inscrit : l'inscription active est close (« transférée ») et une
     * nouvelle est ouverte dans la même année. Sans inscription active, seule la classe courante change
     * (comportement historique). Retourne la nouvelle inscription, ou null.
     *
     * @throws ValidationException
     */
    public function changerClasse(Etudiant $etudiant, Classe $classe, ?string $motif = null): ?Inscription
    {
        return DB::transaction(function () use ($etudiant, $classe, $motif): ?Inscription {
            $verrouille = Etudiant::query()->whereKey($etudiant->getKey())->lockForUpdate()->firstOrFail();
            $active = $verrouille->inscriptionActive()->with('anneeUniversitaire')->first();

            if ($active === null) {
                $verrouille->update(['classe_id' => $classe->getKey()]);

                return null;
            }

            if ($active->classe_id === $classe->getKey()) {
                return $active;
            }

            $active->update(['statut' => StatutInscription::Transferee, 'date_fin' => $this->dateFin($active)]);
            $nouvelle = $this->creer($verrouille, $classe, $active->anneeUniversitaire, null, $motif);

            $this->journal->enregistrer('inscription.transferee', $nouvelle, [
                'etudiant_id' => $verrouille->id, 'depuis_inscription_id' => $active->id, 'depuis_classe_id' => $active->classe_id, 'classe_id' => $classe->id, 'motif' => $motif,
            ]);

            return $nouvelle;
        });
    }

    /**
     * Clôt une inscription active : « terminee » (fin d'année) ou « annulee » (erreur d'inscription,
     * refusée si des notes y sont rattachées). La classe courante de l'étudiant n'est pas modifiée.
     *
     * @throws ValidationException
     */
    public function cloturer(Inscription $inscription, StatutInscription $statut, ?string $motif = null): Inscription
    {
        if (! in_array($statut, [StatutInscription::Terminee, StatutInscription::Annulee], true)) {
            throw ValidationException::withMessages(['statut' => ['Une inscription ne peut être clôturée que comme « terminée » ou « annulée ».']]);
        }

        return DB::transaction(function () use ($inscription, $statut, $motif): Inscription {
            $verrouillee = Inscription::query()->whereKey($inscription->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouillee->statut !== StatutInscription::Active) {
                throw ValidationException::withMessages(['statut' => ['Cette inscription est déjà clôturée.']]);
            }

            if ($statut === StatutInscription::Annulee && $verrouillee->notes()->exists()) {
                throw ValidationException::withMessages(['statut' => ['Une inscription à laquelle des notes sont rattachées ne peut pas être annulée : clôturez-la comme « terminée ».']]);
            }

            $verrouillee->update(['statut' => $statut, 'date_fin' => $this->dateFin($verrouillee), 'motif' => $motif ?? $verrouillee->motif]);
            $this->journal->enregistrer('inscription.cloturee', $verrouillee, ['statut' => $statut->value, 'motif' => $motif]);

            return $verrouillee;
        });
    }

    /**
     * Crée l'inscription active de chaque étudiant qui n'en a pas, dans sa classe courante, pour l'année
     * fournie explicitement par l'administration (aucune année n'est jamais devinée).
     *
     * @return array{creees: int, ignorees: list<array{etudiant_id: int, raison: string}>}
     */
    public function initialiser(AnneeUniversitaire $annee, bool $simulation = false): array
    {
        $creees = 0;
        $ignorees = [];

        Etudiant::query()->doesntHave('inscriptionActive')->with('classe.programme')->orderBy('id')
            ->chunkById(200, function ($etudiants) use ($annee, $simulation, &$creees, &$ignorees): void {
                foreach ($etudiants as $etudiant) {
                    $raison = $this->incoherence($etudiant->classe, $annee);

                    if ($raison !== null) {
                        $ignorees[] = ['etudiant_id' => $etudiant->id, 'raison' => $raison];

                        continue;
                    }

                    if (! $simulation) {
                        $this->inscrire($etudiant, ['classe_id' => $etudiant->classe_id, 'annee_universitaire_id' => $annee->id, 'motif' => 'Initialisation de l\'historique']);
                    }

                    $creees++;
                }
            });

        return ['creees' => $creees, 'ignorees' => $ignorees];
    }

    /**
     * @throws ValidationException
     */
    private function creer(Etudiant $etudiant, Classe $classe, AnneeUniversitaire $annee, ?string $dateDebut, ?string $motif): Inscription
    {
        $raison = $this->incoherence($classe, $annee);

        if ($raison !== null) {
            throw ValidationException::withMessages(['classe_id' => [$raison]]);
        }

        $inscription = Inscription::query()->create([
            'etudiant_id' => $etudiant->getKey(),
            'annee_universitaire_id' => $annee->getKey(),
            'classe_id' => $classe->getKey(),
            'programme_id' => $classe->programme_id,
            'date_debut' => $dateDebut ?? now()->toDateString(),
            'statut' => StatutInscription::Active,
            'motif' => $motif,
        ]);

        $etudiant->update(['classe_id' => $classe->getKey()]);

        return $inscription;
    }

    private function incoherence(Classe $classe, AnneeUniversitaire $annee): ?string
    {
        if (! $classe->actif) {
            return "La classe {$classe->code} est inactive.";
        }

        $programme = $classe->programme;

        if ($programme !== null && $programme->annee_universitaire_id !== null && $programme->annee_universitaire_id !== $annee->getKey()) {
            return "Le programme de la classe {$classe->code} appartient à une autre année universitaire que {$annee->libelle}.";
        }

        return null;
    }

    /** Date de fin : aujourd'hui, jamais avant le début (contrainte inscriptions_dates_valides). */
    private function dateFin(Inscription $inscription): string
    {
        return Carbon::today()->max($inscription->date_debut)->toDateString();
    }
}
