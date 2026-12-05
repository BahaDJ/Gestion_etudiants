<?php

namespace App\Services;

use App\Exceptions\ConflitAcademiqueException;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\ProgrammeMatiere;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Affectation des enseignants aux configurations de matière, avec historique.
 *
 * Règles : une affectation a une date de début et une date de fin optionnelle (période inclusive,
 * fin ≥ début) ; deux affectations d'une même configuration ne se chevauchent jamais ; un remplacement
 * clôture l'affectation précédente (la veille de la date d'effet) et en crée une nouvelle, sans rien supprimer.
 * Garde-fous : transaction + verrou sur la configuration de matière, et contrainte d'exclusion PostgreSQL
 * lorsque l'extension btree_gist est disponible (SQLSTATE 23P01 converti en conflit).
 */
class AffectationEnseignantService
{
    /**
     * @param  CarbonInterface|string  $dateDebut  date (AAAA-MM-JJ)
     * @param  CarbonInterface|string|null  $dateFin  date (AAAA-MM-JJ) ou null si l'affectation est en cours
     *
     * @throws ValidationException
     * @throws ConflitAcademiqueException
     */
    public function affecter(
        ProgrammeMatiere $programmeMatiere,
        Enseignant $enseignant,
        CarbonInterface|string $dateDebut,
        CarbonInterface|string|null $dateFin = null,
    ): AffectationEnseignant {
        $debut = $this->date($dateDebut, 'date_debut');
        $fin = $dateFin === null ? null : $this->date($dateFin, 'date_fin');

        $this->verifierPeriode($debut, $fin);
        $this->verifierEnseignantActif($enseignant);

        return $this->ecrire(function () use ($programmeMatiere, $enseignant, $debut, $fin): AffectationEnseignant {
            $this->verrouiller($programmeMatiere->getKey());

            return $this->creerSansChevauchement($programmeMatiere->getKey(), $enseignant->getKey(), $debut, $fin);
        });
    }

    /**
     * Remplace l'enseignant d'une affectation à partir de $dateEffet : l'affectation actuelle est clôturée
     * la veille, la nouvelle commence à $dateEffet et reprend la date de fin de l'ancienne.
     *
     * @param  CarbonInterface|string  $dateEffet  date (AAAA-MM-JJ)
     *
     * @throws ValidationException
     * @throws ConflitAcademiqueException
     */
    public function remplacer(AffectationEnseignant $actuelle, Enseignant $nouvelEnseignant, CarbonInterface|string $dateEffet): AffectationEnseignant
    {
        $effet = $this->date($dateEffet, 'date_effet');
        $this->verifierEnseignantActif($nouvelEnseignant);

        return $this->ecrire(function () use ($actuelle, $nouvelEnseignant, $effet): AffectationEnseignant {
            $this->verrouiller($actuelle->programme_matiere_id);

            $courante = AffectationEnseignant::query()->whereKey($actuelle->getKey())->lockForUpdate()->firstOrFail();

            if ($courante->enseignant_id === $nouvelEnseignant->getKey()) {
                throw ValidationException::withMessages(['enseignant_id' => ['Le nouvel enseignant est déjà affecté à cette matière sur cette période.']]);
            }

            if ($effet->lessThanOrEqualTo($courante->date_debut)) {
                throw ValidationException::withMessages(['date_effet' => ['La date d\'effet doit être postérieure au début de l\'affectation actuelle.']]);
            }

            if ($courante->date_fin !== null && $effet->greaterThan($courante->date_fin)) {
                throw ValidationException::withMessages(['date_effet' => ['La date d\'effet doit se situer dans la période de l\'affectation actuelle.']]);
            }

            $ancienneFin = $courante->date_fin;

            $courante->update(['date_fin' => $effet->copy()->subDay()->toDateString()]);

            return $this->creerSansChevauchement(
                $courante->programme_matiere_id,
                $nouvelEnseignant->getKey(),
                $effet,
                $ancienneFin === null ? null : Carbon::instance($ancienneFin)->startOfDay(),
            );
        });
    }

    /**
     * Historique complet (du plus ancien au plus récent), affectations closes comprises.
     *
     * @return Collection<int, AffectationEnseignant>
     */
    public function historique(ProgrammeMatiere $programmeMatiere): Collection
    {
        return AffectationEnseignant::query()
            ->with('enseignant')
            ->where('programme_matiere_id', $programmeMatiere->getKey())
            ->orderBy('date_debut')
            ->orderBy('id')
            ->get();
    }

    /**
     * Affectation en vigueur à une date donnée (aujourd'hui par défaut), ou null.
     */
    public function enVigueur(ProgrammeMatiere $programmeMatiere, CarbonInterface|string|null $date = null): ?AffectationEnseignant
    {
        $jour = ($date === null ? Carbon::today() : $this->date($date, 'date'))->toDateString();

        return AffectationEnseignant::query()
            ->with('enseignant')
            ->where('programme_matiere_id', $programmeMatiere->getKey())
            ->where('date_debut', '<=', $jour)
            ->where(fn ($requete) => $requete->whereNull('date_fin')->orWhere('date_fin', '>=', $jour))
            ->first();
    }

    private function creerSansChevauchement(int $programmeMatiereId, int $enseignantId, Carbon $debut, ?Carbon $fin): AffectationEnseignant
    {
        $chevauche = AffectationEnseignant::query()
            ->where('programme_matiere_id', $programmeMatiereId)
            ->where(fn ($requete) => $requete->whereNull('date_fin')->orWhere('date_fin', '>=', $debut->toDateString()))
            ->when($fin !== null, fn ($requete) => $requete->where('date_debut', '<=', $fin?->toDateString()))
            ->exists();

        if ($chevauche) {
            throw ConflitAcademiqueException::affectationChevauchante();
        }

        return AffectationEnseignant::query()->create([
            'programme_matiere_id' => $programmeMatiereId,
            'enseignant_id' => $enseignantId,
            'date_debut' => $debut->toDateString(),
            'date_fin' => $fin?->toDateString(),
        ]);
    }

    /**
     * Verrou de ligne sur la configuration : deux affectations concurrentes de la même matière s'exécutent
     * l'une après l'autre, la seconde voyant la première lors de la vérification de chevauchement.
     */
    private function verrouiller(int $programmeMatiereId): void
    {
        ProgrammeMatiere::query()->whereKey($programmeMatiereId)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  callable(): AffectationEnseignant  $ecriture
     */
    private function ecrire(callable $ecriture): AffectationEnseignant
    {
        try {
            return DB::transaction($ecriture);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23P01') {
                throw ConflitAcademiqueException::affectationChevauchante();
            }

            if ($exception->getCode() === '23514') {
                throw ValidationException::withMessages(['date_fin' => ['La date de fin ne peut pas précéder la date de début.']]);
            }

            throw $exception;
        }
    }

    private function verifierPeriode(Carbon $debut, ?Carbon $fin): void
    {
        if ($fin !== null && $fin->lessThan($debut)) {
            throw ValidationException::withMessages(['date_fin' => ['La date de fin ne peut pas précéder la date de début.']]);
        }
    }

    private function verifierEnseignantActif(Enseignant $enseignant): void
    {
        if (! $enseignant->exists || ! $enseignant->actif) {
            throw ValidationException::withMessages(['enseignant_id' => ['L\'enseignant sélectionné n\'existe pas ou est inactif.']]);
        }
    }

    private function date(CarbonInterface|string $valeur, string $champ): Carbon
    {
        if ($valeur instanceof CarbonInterface) {
            return Carbon::instance($valeur)->startOfDay();
        }

        return $this->dateExacte($valeur)
            ?? throw ValidationException::withMessages([$champ => ['La date doit être une date valide au format AAAA-MM-JJ.']]);
    }

    /**
     * Date au format exact AAAA-MM-JJ, ou null. Carbon::hasFormat() ne contrôle que la forme (deux chiffres
     * pour le mois et le jour) et createFromFormat() « déborde » silencieusement (30 février → 2 mars,
     * mois 13 → janvier suivant) : on exige donc que la date relue soit strictement identique à la saisie.
     */
    private function dateExacte(string $valeur): ?Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valeur) !== 1) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $valeur);
        } catch (InvalidFormatException) {
            return null;
        }

        return $date !== false && $date->format('Y-m-d') === $valeur ? $date : null;
    }

    /**
     * Affectations en vigueur aujourd'hui (ou à la date donnée) pour plusieurs matières de programme,
     * en une seule requête, indexées par programme_matiere_id.
     *
     * @param  list<int>  $programmeMatiereIds
     * @return Collection<int, AffectationEnseignant>
     */
    public function enVigueurPourMatieres(array $programmeMatiereIds, CarbonInterface|string|null $date = null): Collection
    {
        $jour = ($date === null ? Carbon::today() : $this->date($date, 'date'))->toDateString();

        return AffectationEnseignant::query()
            ->with('enseignant')
            ->whereIn('programme_matiere_id', $programmeMatiereIds)
            ->where('date_debut', '<=', $jour)
            ->where(fn ($requete) => $requete->whereNull('date_fin')->orWhere('date_fin', '>=', $jour))
            ->get()
            ->keyBy('programme_matiere_id');
    }
}
