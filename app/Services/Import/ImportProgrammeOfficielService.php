<?php

namespace App\Services\Import;

use App\Enums\AnomalieAcademique;
use App\Enums\Niveau;
use App\Enums\RegimeEvaluation;
use App\Enums\StatutDonnees;
use App\Enums\StatutEvaluation;
use App\Enums\StatutProgramme;
use App\Models\ComposanteEvaluation;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\RegleEvaluation;
use App\Models\UniteEnseignement;
use App\Services\RegleEvaluationService;
use App\Support\Centiemes;
use App\Support\ChampsCorrigeables;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Import idempotent des fiches matières officielles (database/data/academic/*.json).
 *
 * Principes :
 * - le fichier contient uniquement ce qui est lu dans les documents ; toute valeur douteuse y est NULL ou
 *   accompagnée d'un code d'anomalie (jamais corrigée) ;
 * - les programmes importés sont des BROUILLONS sans spécialité ni année (décisions D01 et D06) ;
 * - mode « création seule » : un enregistrement déjà présent n'est JAMAIS modifié ; s'il diffère du
 *   fichier, la divergence est signalée dans le rapport. Rien de validé manuellement n'est écrasé ;
 * - identité : programme par « reference_import », UE par (programme, code), configuration par (UE, ordre),
 *   matière par « import_key » stable. Ni le code ECUE (non unique) ni l'intitulé seuls ne servent de clé ;
 *   une matière non importée portant déjà le même intitulé n'est jamais fusionnée : l'ECUE est exclu et signalé ;
 * - provenance (D12) : chaque UE / ECUE créé garde dans « valeurs_importees » l'instantané des valeurs écrites,
 *   qu'aucune correction ni édition ne modifie ensuite.
 */
class ImportProgrammeOfficielService
{
    public function __construct(private readonly ?string $cheminDonnees = null) {}

    public function cheminParDefaut(): string
    {
        return database_path('data/academic/glsi_fiches_matieres.json');
    }

    /**
     * @throws RuntimeException fichier illisible ou données invalides (aucune écriture n'est alors conservée)
     */
    public function importer(bool $simulation = false): ImportRapport
    {
        $donnees = $this->charger($this->cheminDonnees ?? $this->cheminParDefaut());
        $rapport = new ImportRapport;
        $rapport->simulation = $simulation;

        DB::beginTransaction();

        try {
            foreach ($donnees['programmes'] as $programme) {
                $this->importerProgramme($programme, $donnees, $rapport);
            }

            $simulation ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return $rapport;
    }

    /**
     * @return array<string, mixed>
     */
    private function charger(string $chemin): array
    {
        if (! is_file($chemin) || ! is_readable($chemin)) {
            throw new RuntimeException("Fichier de données introuvable ou illisible : {$chemin}");
        }

        $donnees = json_decode((string) file_get_contents($chemin), true);

        if (! is_array($donnees) || ($donnees['version'] ?? null) !== 1 || ! is_array($donnees['programmes'] ?? null) || ! is_array($donnees['documents'] ?? null)) {
            throw new RuntimeException('Fichier de données invalide (version 1 attendue, avec « documents » et « programmes »).');
        }

        return $donnees;
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  array<string, mixed>  $donnees
     */
    private function importerProgramme(array $source, array $donnees, ImportRapport $rapport): void
    {
        $niveau = Niveau::tryFrom((string) ($source['niveau'] ?? ''))
            ?? throw new RuntimeException('Niveau invalide dans le fichier de données.');
        $reference = (string) ($source['reference_import'] ?? '');
        $fichier = (string) ($donnees['documents'][$source['document'] ?? '']['fichier'] ?? '');

        if ($reference === '' || $fichier === '') {
            throw new RuntimeException('Programme sans référence d\'import ou sans document source.');
        }

        $programme = Programme::query()->where('reference_import', $reference)->first();

        if ($programme === null) {
            $programme = Programme::query()->create([
                'niveau' => $niveau,
                'statut' => StatutProgramme::Brouillon,
                'reference_import' => $reference,
                'intitule_source' => $source['intitule_source'] ?? null,
                'source_document' => $fichier,
            ]);
            $rapport->compteurs['programmes_crees']++;
        } else {
            $rapport->compteurs['programmes_existants']++;
        }

        // Un programme validé ou archivé a pu être revu manuellement : il n'est pas touché.
        if ($programme->statut !== StatutProgramme::Brouillon) {
            $rapport->exclure($reference, 'Programme déjà validé ou archivé : contenu non modifié par l\'import.');

            return;
        }

        foreach ($source['unites'] as $unite) {
            $this->importerUnite($programme, $niveau, $unite, $fichier, $reference, $rapport);
        }
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function importerUnite(Programme $programme, Niveau $niveau, array $source, string $fichier, string $reference, ImportRapport $rapport): void
    {
        $code = (string) $source['code'];
        $semestre = (int) $source['semestre'];

        if (! $niveau->accepteSemestre($semestre)) {
            throw new RuntimeException("UE {$code} : le semestre {$semestre} n'appartient pas au niveau {$niveau->value}.");
        }

        $anomalies = $this->anomaliesValides($source['anomalies'] ?? [], $code);

        $unite = $programme->unites()->where('code', $code)->first();

        if ($unite === null) {
            $unite = $programme->unites()->make([
                'code' => $code,
                'intitule' => $source['intitule'],
                'semestre' => $semestre,
                'credits' => $source['credits'] ?? null,
                'coefficient' => $source['coefficient'] ?? null,
                'optionnelle' => (bool) ($source['optionnelle'] ?? false),
                'regime' => ($source['regime'] ?? null) === null ? null : RegimeEvaluation::from($source['regime']),
                'statut_donnees' => StatutDonnees::from($source['statut_donnees']),
                'anomalies' => $anomalies === [] ? null : $anomalies,
                'source_document' => $fichier,
                'source_section' => "Fiche UE {$code} : en-tête, §3.1 (heures, crédits), §6.1 (régime), §6.2 (coefficients, pondérations)",
            ]);
            $unite->valeurs_importees = ChampsCorrigeables::instantane($unite);
            $unite->save();
            $rapport->compteurs['unites_creees']++;
        } else {
            $rapport->compteurs['unites_existantes']++;
            $this->signalerDivergences("UE {$code}", $rapport, [
                'semestre' => $unite->semestre === $semestre,
                'credits' => $this->egal($unite->credits === null ? null : (string) $unite->credits, isset($source['credits']) ? (string) $source['credits'] : null),
                'coefficient' => $this->egal($unite->coefficient, isset($source['coefficient']) ? (string) $source['coefficient'] : null),
            ]);
        }

        $rapport->enregistrerDonnees("UE {$code}", $source['statut_donnees'], $anomalies, 'unites');

        foreach ($source['ecues'] as $ecue) {
            $this->importerEcue($unite, $ecue, $fichier, $reference, $rapport);
        }
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function importerEcue(UniteEnseignement $unite, array $source, string $fichier, string $reference, ImportRapport $rapport): void
    {
        $ordre = (int) $source['ordre'];
        $ref = "UE {$unite->code} / ECUE n°{$ordre} ({$source['intitule']})";
        $anomalies = $this->anomaliesValides($source['anomalies'] ?? [], $ref);

        $existante = $unite->matieres()->where('ordre', $ordre)->first();

        if ($existante !== null) {
            $rapport->compteurs['configurations_existantes']++;
            $this->signalerDivergences($ref, $rapport, [
                'credits' => $this->egal($existante->credits === null ? null : (string) $existante->credits, isset($source['credits']) ? (string) $source['credits'] : null),
                'coefficient' => $this->egal($existante->coefficient, $source['coefficient'] ?? null),
                'heures_cours' => $this->egal($existante->heures_cours, $source['heures_cours'] ?? null),
                'heures_td' => $this->egal($existante->heures_td, $source['heures_td'] ?? null),
                'heures_tp' => $this->egal($existante->heures_tp, $source['heures_tp'] ?? null),
                'evaluation_statut' => $existante->evaluation_statut->value === $source['evaluation_statut'],
            ]);
            $rapport->enregistrerDonnees($ref, $source['statut_donnees'], $anomalies, 'ecue');

            return;
        }

        $cle = "{$reference}:{$unite->code}:{$ordre}";
        $matiere = Matiere::query()->where('import_key', $cle)->first();

        if ($matiere === null) {
            $homonyme = Matiere::query()->whereRaw('lower(intitule) = ?', [mb_strtolower((string) $source['intitule'])])->exists();

            if ($homonyme) {
                $rapport->exclure($ref, 'Une matière non importée porte déjà cet intitulé : aucune fusion automatique, à traiter manuellement.');

                return;
            }

            $matiere = Matiere::query()->create(['intitule' => $source['intitule'], 'import_key' => $cle, 'actif' => true]);
            $rapport->compteurs['matieres_creees']++;
        }

        $regles = $this->reglesValides($source, $ref);

        $configuration = ProgrammeMatiere::query()->make([
            'unite_enseignement_id' => $unite->getKey(),
            'matiere_id' => $matiere->getKey(),
            'ordre' => $ordre,
            'code_ecue' => $source['code_ecue'] ?? null,
            'code_ecue_annexe' => $source['code_ecue_annexe'] ?? null,
            'intitule_annexe' => $source['intitule_annexe'] ?? null,
            'heures_cours' => $source['heures_cours'] ?? null,
            'heures_td' => $source['heures_td'] ?? null,
            'heures_tp' => $source['heures_tp'] ?? null,
            'heures_autres' => $source['heures_autres'] ?? null,
            'credits' => $source['credits'] ?? null,
            'coefficient' => $source['coefficient'] ?? null,
            'regime' => ($source['regime'] ?? null) === null ? null : RegimeEvaluation::from($source['regime']),
            'evaluation_statut' => StatutEvaluation::from($source['evaluation_statut']),
            'statut_donnees' => StatutDonnees::from($source['statut_donnees']),
            'anomalies' => $anomalies === [] ? null : $anomalies,
            'source_document' => $fichier,
            'source_section' => "Fiche UE {$unite->code} : §3.1 (heures, crédits), §6.2 (coefficient, pondérations), annexe ECUE",
        ]);
        $configuration->valeurs_importees = ChampsCorrigeables::instantane($configuration);
        $configuration->save();
        $rapport->compteurs['configurations_creees']++;

        $composantes = ComposanteEvaluation::query()->pluck('id', 'code');

        foreach ($regles as $code => $poids) {
            RegleEvaluation::query()->create([
                'programme_matiere_id' => $configuration->getKey(),
                'composante_evaluation_id' => $composantes[$code] ?? throw new RuntimeException("{$ref} : composante inconnue « {$code} »."),
                'poids' => Centiemes::formater($poids, 2),
            ]);
            $rapport->compteurs['regles_creees']++;
        }

        $rapport->enregistrerDonnees($ref, $source['statut_donnees'], $anomalies, 'ecue');
    }

    /**
     * Pondérations du fichier : un statut « vérifié » doit totaliser exactement 100, sinon le fichier est
     * refusé (on n'importe jamais une règle présentée comme vérifiée mais incomplète).
     *
     * @param  array<string, mixed>  $source
     * @return array<string, int> code => poids en centièmes
     */
    private function reglesValides(array $source, string $ref): array
    {
        $regles = [];
        $total = 0;

        foreach ($source['evaluation'] ?? [] as $ligne) {
            $poids = Centiemes::depuis((string) ($ligne['poids'] ?? ''));

            if ($poids === null || $poids <= 0 || $poids > RegleEvaluationService::TOTAL_ATTENDU) {
                throw new RuntimeException("{$ref} : poids d'évaluation invalide.");
            }

            $regles[(string) $ligne['composante']] = $poids;
            $total += $poids;
        }

        $statut = StatutEvaluation::from($source['evaluation_statut']);

        if ($statut === StatutEvaluation::Verifie && $total !== RegleEvaluationService::TOTAL_ATTENDU) {
            throw new RuntimeException("{$ref} : une évaluation « vérifiée » doit totaliser 100.");
        }

        if ($total > RegleEvaluationService::TOTAL_ATTENDU) {
            throw new RuntimeException("{$ref} : le total des pondérations dépasse 100.");
        }

        return $regles;
    }

    /**
     * @return list<string>
     */
    private function anomaliesValides(mixed $codes, string $ref): array
    {
        $valides = [];

        foreach ((array) $codes as $code) {
            if (AnomalieAcademique::tryFrom((string) $code) === null) {
                throw new RuntimeException("{$ref} : code d'anomalie inconnu « {$code} ».");
            }

            $valides[] = (string) $code;
        }

        return $valides;
    }

    /**
     * @param  array<string, bool>  $egalites  nom du champ => valeur identique à celle du fichier ?
     */
    private function signalerDivergences(string $ref, ImportRapport $rapport, array $egalites): void
    {
        $champs = array_keys(array_filter($egalites, static fn (bool $egal): bool => ! $egal));

        if ($champs !== []) {
            $rapport->diverger($ref, $champs);
        }
    }

    private function egal(?string $a, ?string $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return Centiemes::depuis($a) === Centiemes::depuis($b);
    }
}
