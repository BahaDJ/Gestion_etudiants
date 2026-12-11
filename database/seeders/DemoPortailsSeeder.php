<?php

namespace Database\Seeders;

use App\Enums\Niveau;
use App\Enums\Role;
use App\Enums\StatutProgramme;
use App\Enums\TypeNote;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\AffectationEnseignantService;
use App\Services\CompteEnseignantService;
use App\Services\CompteEtudiantService;
use App\Services\FeuilleNotesService;
use App\Services\OptionService;
use App\Services\RegleEvaluationService;
use App\Services\RoleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Jeu de démonstration des espaces enseignant et étudiant (DÉVELOPPEMENT UNIQUEMENT, jamais appelé par
 * DatabaseSeeder). Exécution explicite : `php artisan db:seed --class=DemoPortailsSeeder`.
 *
 * - Refuse de s'exécuter en production et si le jeu existe déjà (aucune donnée existante n'est modifiée) ;
 *   réinitialiser = restaurer la sauvegarde prise avant l'exécution.
 * - Tout est isolé dans une spécialité « DEMO » ; comptes en @exemple.test ; mot de passe aléatoire affiché une
 *   seule fois (aucun identifiant dans le code).
 * - Les feuilles suivent le vrai cycle de vie (FeuilleNotesService) : création, saisie, soumission par l'enseignant,
 *   revue, approbation et publication par un autre compte.
 * - Aucune décision académique fabriquée : ni version de règles, ni résultat figé, ni session de contrôle, ni
 *   décision de progression (ces étapes exigent des valeurs institutionnelles et une double validation humaine).
 */
class DemoPortailsSeeder extends Seeder
{
    public const SPECIALITE = 'DEMO';

    public const DOMAINE = 'exemple.test';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Jeu de démonstration refusé en production.');
        }

        if (Specialite::query()->whereRaw('lower(code) = ?', [mb_strtolower(self::SPECIALITE)])->exists()
            || User::query()->where('email', 'like', '%.demo@'.self::DOMAINE)->exists()) {
            throw new RuntimeException('Jeu de démonstration déjà présent : restaurez la sauvegarde prise avant son exécution pour le recréer.');
        }

        $motDePasse = Str::password(16, symbols: false);
        $comptes = DB::transaction(fn (): array => $this->creer($motDePasse));
        Auth::forgetUser();

        $this->command?->info('Jeu de démonstration créé (spécialité '.self::SPECIALITE.'). Mot de passe commun, affiché une seule fois :');
        $this->command?->line('  '.$motDePasse);
        $this->command?->table(['Rôle', 'E-mail'], $comptes);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function creer(string $motDePasse): array
    {
        $debutAnnee = now()->month >= 9 ? now()->year : now()->year - 1;
        $annee = AnneeUniversitaire::query()->firstOrCreate(
            ['libelle' => $debutAnnee.'-'.($debutAnnee + 1)],
            ['date_debut' => $debutAnnee.'-09-01', 'date_fin' => ($debutAnnee + 1).'-08-31', 'actif' => true],
        );
        $specialite = Specialite::query()->forceCreate(['code' => self::SPECIALITE, 'intitule' => 'Informatique (démonstration)', 'actif' => true]);
        $programme = Programme::query()->forceCreate(['specialite_id' => $specialite->id, 'annee_universitaire_id' => $annee->id, 'niveau' => Niveau::L1, 'statut' => StatutProgramme::Valide]);

        $ue = fn (string $code, string $intitule, int $semestre, string $coef, int $credits, bool $option = false): UniteEnseignement => UniteEnseignement::query()->create([
            'programme_id' => $programme->id, 'code' => $code, 'intitule' => $intitule, 'semestre' => $semestre, 'coefficient' => $coef, 'credits' => $credits, 'optionnelle' => $option,
        ]);
        $ordre = 0;
        $ecue = function (UniteEnseignement $unite, string $code, string $intitule, int $credits, array $poids) use (&$ordre): ProgrammeMatiere {
            $matiere = Matiere::query()->forceCreate(['intitule' => $intitule.' (démo)', 'actif' => true]);
            $pm = ProgrammeMatiere::query()->forceCreate(['unite_enseignement_id' => $unite->id, 'matiere_id' => $matiere->id, 'ordre' => ++$ordre, 'code_ecue' => $code, 'coefficient' => '1', 'credits' => $credits]);
            app(RegleEvaluationService::class)->definir($pm, $poids);

            return $pm->fresh() ?? $pm;
        };

        $ue1 = $ue('DEMO-UE1', 'Fondements de l\'informatique', 1, '2', 6);
        $ue2 = $ue('DEMO-UE2', 'Mathématiques pour l\'informatique', 1, '1', 4);
        $algo = $ecue($ue1, 'DEMO-ALGO', 'Algorithmique', 3, ['CONTROLE_CONTINU' => 40, 'EXAMEN_FINAL' => 60]);
        $prog = $ecue($ue1, 'DEMO-PROG', 'Programmation', 3, ['EXAMEN_FINAL' => 100]);
        $maths = $ecue($ue2, 'DEMO-MATH', 'Mathématiques discrètes', 4, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);
        $opt1 = $ue('DEMO-OPT1', 'Anglais professionnel', 2, '1', 3, true);
        $opt2 = $ue('DEMO-OPT2', 'Communication écrite', 2, '1', 3, true);
        $ecue($opt1, 'DEMO-ANG', 'Anglais professionnel', 3, ['EXAMEN_FINAL' => 100]);
        $ecue($opt2, 'DEMO-COM', 'Communication écrite', 3, ['EXAMEN_FINAL' => 100]);

        $classe = Classe::query()->forceCreate(['code' => 'DEMO-L1', 'nom' => 'Licence 1 Informatique – démonstration', 'actif' => true, 'programme_id' => $programme->id]);
        $etudiants = collect([['Sarra', 'Ben Ali'], ['Mehdi', 'Jaziri'], ['Ines', 'Karoui'], ['Omar', 'Chebbi'], ['Nour', 'Hamdi'], ['Aziz', 'Ferchichi']])
            ->map(fn (array $n, int $i) => Etudiant::query()->create(['classe_id' => $classe->id, 'prenom' => $n[0], 'nom' => $n[1], 'email' => 'etudiant'.($i + 1).'.fiche@'.self::DOMAINE]));

        $compte = function (string $nom, string $local, Role $role) use ($motDePasse): User {
            $user = User::query()->forceCreate(['name' => $nom, 'email' => $local.'.demo@'.self::DOMAINE, 'password' => $motDePasse, 'email_verified_at' => now()]);
            app(RoleService::class)->attribuer($user, $role);

            return $user;
        };
        $admin = $compte('Administration (démo)', 'admin', Role::AdminAcademique);
        $userEnseignant = $compte('Leila Mansour', 'enseignant', Role::Enseignant);
        $userEtudiant = $compte('Sarra Ben Ali', 'etudiant', Role::Etudiant);
        $userEtudiant2 = $compte('Mehdi Jaziri', 'etudiant2', Role::Etudiant);

        $enseignant = Enseignant::query()->forceCreate(['nom' => 'Mansour', 'prenom' => 'Leila', 'email' => 'leila.mansour@'.self::DOMAINE, 'actif' => true]);
        $collegue = Enseignant::query()->forceCreate(['nom' => 'Haddad', 'prenom' => 'Youssef', 'email' => 'youssef.haddad@'.self::DOMAINE, 'actif' => true]);
        app(CompteEnseignantService::class)->lier($enseignant, $userEnseignant);
        app(CompteEtudiantService::class)->lier($etudiants[0], $userEtudiant);
        app(CompteEtudiantService::class)->lier($etudiants[1], $userEtudiant2);

        // Affectations : deux en cours, une terminée (historique en lecture seule) reprise par un collègue.
        $affectations = app(AffectationEnseignantService::class);
        $debut = $annee->date_debut->toDateString();
        $finHistorique = now()->subDays(7)->toDateString();
        $affectations->affecter($algo, $enseignant, $debut);
        $affectations->affecter($prog, $enseignant, $debut);
        $affectations->affecter($maths, $enseignant, $debut, $finHistorique);
        $affectations->affecter($maths, $collegue, now()->subDays(6)->toDateString());

        $feuilles = app(FeuilleNotesService::class);
        $saisir = function (ProgrammeMatiere $pm, TypeNote $type, string $libelle, array $valeurs) use ($feuilles, $etudiants): FeuilleNotes {
            $feuille = $feuilles->creer($pm, $type, $libelle);
            $lignes = [];

            foreach (array_filter($valeurs, fn (string $v) => $v !== '') as $i => $valeur) {
                $lignes[$etudiants[$i]->id] = in_array($valeur, ['absent', 'dispense'], true) ? ['statut' => $valeur, 'valeur' => ''] : ['statut' => 'note', 'valeur' => $valeur];
            }

            return $feuilles->enregistrerSaisies($feuille, $lignes);
        };

        // Feuilles de l'enseignante (saisie et soumission), revues par l'administration (autre compte).
        Auth::setUser($userEnseignant);
        $ds = $feuilles->soumettre($saisir($algo, TypeNote::DS, 'DS 1', ['14.5', '11', '9.75', '16', 'absent', '12']));
        $examen = $feuilles->soumettre($saisir($algo, TypeNote::EXAMEN, 'Examen final', ['13', '8.5', '10', '17.25', '11', '6']));
        $dsMaths = $feuilles->soumettre($saisir($maths, TypeNote::DS, 'DS 1', ['12', '15.5', '7', '13', '10.25', '9']));
        $saisir($prog, TypeNote::EXAMEN, 'Examen final', ['15', '12.5', '', '', '', '']);

        Auth::setUser($admin);
        foreach ([$ds, $dsMaths] as $feuille) {
            $feuilles->publier($feuilles->approuver($feuilles->prendreEnRevue($feuille)));
        }
        $feuilles->renvoyer($feuilles->prendreEnRevue($examen), 'Copie d\'Omar Chebbi recorrigée : vérifiez sa note avant de soumettre à nouveau.');

        // Choix d'options ouvert (période de 30 jours) : aucun choix n'est fait à la place des étudiants.
        $options = app(OptionService::class);
        $groupe = $options->creerGroupe($programme, 2, 'Langue et communication', 1, [$opt1->id, $opt2->id]);
        $options->changerStatut($groupe, 'ouvert', now()->subDay()->toDateTimeString(), now()->addDays(30)->toDateTimeString());

        return [
            ['Administrateur académique (revue, publication)', $admin->email],
            ['Enseignante (Leila Mansour)', $userEnseignant->email],
            ['Étudiante (Sarra Ben Ali)', $userEtudiant->email],
            ['Étudiant (Mehdi Jaziri)', $userEtudiant2->email],
        ];
    }
}
