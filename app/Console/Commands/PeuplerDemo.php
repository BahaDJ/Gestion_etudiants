<?php

namespace App\Console\Commands;

use App\Enums\Niveau;
use App\Enums\Role;
use App\Enums\StatutProgramme;
use App\Enums\TypeNote;
use App\Enums\UserRole;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\GroupeOption;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\SaisieNote;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\AffectationEnseignantService;
use App\Services\CompteEnseignantService;
use App\Services\CompteEtudiantService;
use App\Services\CorrectionNoteService;
use App\Services\FeuilleNotesService;
use App\Services\InscriptionService;
use App\Services\OptionService;
use App\Services\ProgrammeService;
use App\Services\RegleEvaluationService;
use App\Services\RoleService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Peuple la base COURANTE avec un établissement de démonstration (DÉVELOPPEMENT UNIQUEMENT) : spécialités,
 * programmes validés (UE/ECUE, pondérations), classes, enseignants, étudiants inscrits, affectations, feuilles de
 * notes passées par le vrai cycle (saisie → soumission → revue par un autre compte → publication), choix d'options
 * et demandes de correction. Tout passe par les services de l'application.
 *
 * - Idempotent : chaque élément a une clé stable (code, e-mail en @fst-demo.test, libellé de feuille) ; ce qui
 *   existe déjà est ignoré, jamais modifié. Aucune donnée existante n'est touchée ni supprimée.
 * - Tout ou rien : une seule transaction.
 * - Aucune décision académique inventée (D02–D08) : ni version de règles, ni résultat figé, ni session de contrôle,
 *   ni décision de progression. Moyennes, mentions et statut indicatifs viennent de ResultatEtudiantService.
 * - Mot de passe commun lu dans --password ou DEMO_PASSWORD (jamais dans le code) ; les identifiants sont écrits
 *   dans DEMO_CREDENTIALS.md (ignoré par Git).
 */
#[Signature('demo:populate {--password= : Mot de passe commun des comptes créés (sinon DEMO_PASSWORD)}')]
#[Description('Peuple la base actuelle avec des données de démonstration réalistes (idempotent, sans rien supprimer)')]
class PeuplerDemo extends Command
{
    public const DOMAINE = 'fst-demo.test';

    public const DOMAINE_ETUDIANTS = 'etud.fst-demo.test';

    private const FICHIER_IDENTIFIANTS = 'DEMO_CREDENTIALS.md';

    /** @var array<string, array{creees: int, ignorees: int}> */
    private array $bilan = [];

    private string $empreinte = '';

    /** @var array<string, Enseignant> */
    private array $enseignants = [];

    /** @var array<string, User> */
    private array $comptesEnseignants = [];

    private User $relecteur;

    /** Enseignants : clé => [prénom, nom, compte coordinateur]. */
    private const ENSEIGNANTS = [
        't1' => ['Mohamed Ali', 'Ben Amor', false],
        't2' => ['Sonia', 'Gharsalli', false],
        't3' => ['Nizar', 'Hamrouni', false],
        't4' => ['Rim', 'Ben Youssef', true],
        't5' => ['Kamel', 'Jlassi', false],
        't6' => ['Faten', 'Ouerghi', false],
        't7' => ['Anis', 'Mabrouk', false],
        't8' => ['Héla', 'Saidi', false],
        't9' => ['Mourad', 'Hajji', false],
        't10' => ['Imen', 'Khemiri', false],
        't11' => ['Walid', 'Ben Romdhane', false],
        't12' => ['Sami', 'Ghodbane', false],
    ];

    /**
     * Programmes : spécialité, niveau, UE [semestre, code, intitulé, coef, optionnelle, ECUE[code, intitulé, crédits,
     * coef, évaluation (tp | ecrit | cc), enseignant]]. Seul le premier semestre de chaque niveau est noté.
     */
    private const PROGRAMMES = [
        'LSI-L1' => ['LSI', Niveau::L1, [
            [1, 'UEF11', 'Algorithmique et programmation 1', '3', false, [
                ['LSI1-ASD1', 'Algorithmique et structures de données 1', 5, '2', 'tp', 't1'],
                ['LSI1-PROGC', 'Programmation en langage C', 4, '1.5', 'tp', 't4'],
            ]],
            [1, 'UEF12', 'Mathématiques pour l\'informatique 1', '2', false, [
                ['LSI1-ANA1', 'Analyse mathématique 1', 4, '1.5', 'ecrit', 't5'],
                ['LSI1-ALG1', 'Algèbre linéaire 1', 4, '1.5', 'ecrit', 't6'],
            ]],
            [1, 'UEF13', 'Architecture et systèmes 1', '2', false, [
                ['LSI1-ARCHI', 'Architecture des ordinateurs', 4, '1.5', 'tp', 't7'],
                ['LSI1-LOGIQ', 'Logique et circuits numériques', 4, '1.5', 'ecrit', 't12'],
            ]],
            [1, 'UET14', 'Langues et culture numérique', '1', false, [
                ['LSI1-ANG1', 'Anglais général 1', 2, '1', 'cc', 't8'],
                ['LSI1-C2I', 'Culture et compétences numériques', 3, '1', 'cc', 't10'],
            ]],
            [2, 'UEF21', 'Algorithmique et programmation 2', '3', false, [
                ['LSI1-ASD2', 'Algorithmique et structures de données 2', 5, '2', 'tp', 't1'],
                ['LSI1-POO', 'Programmation orientée objet', 4, '1.5', 'tp', 't4'],
            ]],
            [2, 'UEF22', 'Mathématiques pour l\'informatique 2', '2', false, [
                ['LSI1-ANA2', 'Analyse mathématique 2', 4, '1.5', 'ecrit', 't5'],
                ['LSI1-PROBA', 'Probabilités et statistiques', 4, '1.5', 'ecrit', 't6'],
            ]],
            [2, 'UEF23', 'Systèmes et réseaux 1', '2', false, [
                ['LSI1-SE1', 'Systèmes d\'exploitation 1', 4, '1.5', 'tp', 't12'],
                ['LSI1-RES1', 'Introduction aux réseaux', 4, '1.5', 'tp', 't3'],
            ]],
            [2, 'UET24', 'Langues et communication 2', '1', false, [
                ['LSI1-ANG2', 'Anglais général 2', 2, '1', 'cc', 't8'],
                ['LSI1-TEC', 'Techniques de communication', 3, '1', 'cc', 't10'],
            ]],
        ]],
        'LSI-L2' => ['LSI', Niveau::L2, [
            [3, 'UEF31', 'Bases de données', '3', false, [
                ['LSI2-BD', 'Conception des bases de données', 5, '2', 'tp', 't2'],
                ['LSI2-SQL', 'Langage SQL avancé', 3, '1', 'tp', 't2'],
            ]],
            [3, 'UEF32', 'Génie logiciel 1', '2', false, [
                ['LSI2-UML', 'Modélisation UML', 4, '1.5', 'ecrit', 't4'],
                ['LSI2-JAVA', 'Programmation Java', 4, '1.5', 'tp', 't1'],
            ]],
            [3, 'UEF33', 'Systèmes et réseaux 2', '2', false, [
                ['LSI2-RES', 'Réseaux informatiques', 4, '1.5', 'tp', 't3'],
                ['LSI2-SE2', 'Systèmes d\'exploitation 2', 4, '1.5', 'tp', 't12'],
            ]],
            [3, 'UET34', 'Langues et compétences 3', '1', false, [
                ['LSI2-ANG3', 'Anglais scientifique', 2, '1', 'cc', 't8'],
                ['LSI2-GEST', 'Gestion de projet', 3, '1', 'cc', 't10'],
            ]],
            [4, 'UEF41', 'Développement web et mobile', '3', false, [
                ['LSI2-WEB', 'Technologies du web', 5, '2', 'tp', 't4'],
                ['LSI2-MOB', 'Développement mobile', 4, '1.5', 'tp', 't11'],
            ]],
            [4, 'UEF42', 'Mathématiques appliquées', '2', false, [
                ['LSI2-RO', 'Recherche opérationnelle', 4, '1.5', 'ecrit', 't9'],
                ['LSI2-ANUM', 'Analyse numérique', 4, '1.5', 'ecrit', 't9'],
            ]],
            [4, 'UET43', 'Langues et compétences 4', '1', false, [
                ['LSI2-ANG4', 'Anglais professionnel', 2, '1', 'cc', 't8'],
                ['LSI2-DROIT', 'Droit de l\'informatique', 3, '1', 'cc', 't10'],
            ]],
        ]],
        'LSI-L3' => ['LSI', Niveau::L3, [
            [5, 'UEF51', 'Ingénierie des données', '3', false, [
                ['LSI3-BDA', 'Entrepôts de données et décisionnel', 5, '2', 'tp', 't2'],
                ['LSI3-FOUIL', 'Fouille de données', 4, '1.5', 'tp', 't11'],
            ]],
            [5, 'UEF52', 'Génie logiciel 2', '2', false, [
                ['LSI3-FWK', 'Frameworks de développement web', 4, '1.5', 'tp', 't4'],
                ['LSI3-TEST', 'Tests et qualité logicielle', 4, '1.5', 'ecrit', 't1'],
            ]],
            [5, 'UEF53', 'Réseaux et sécurité', '2', false, [
                ['LSI3-SECU', 'Sécurité informatique', 4, '1.5', 'tp', 't12'],
                ['LSI3-ADMR', 'Administration des réseaux', 4, '1.5', 'tp', 't3'],
            ]],
            [5, 'UET54', 'Insertion professionnelle', '1', false, [
                ['LSI3-ANG5', 'Anglais des affaires', 2, '1', 'cc', 't8'],
                ['LSI3-ENTR', 'Entrepreneuriat', 3, '1', 'cc', 't10'],
            ]],
            [6, 'UEF61', 'Projet de fin d\'études', '4', false, [
                ['LSI3-PFE', 'Projet de fin d\'études', 15, '4', 'cc', 't4'],
            ]],
            [6, 'UEO62', 'Option : Intelligence artificielle', '2', true, [
                ['LSI3-IA', 'Apprentissage automatique', 5, '2', 'ecrit', 't11'],
            ]],
            [6, 'UEO63', 'Option : Cybersécurité', '2', true, [
                ['LSI3-CYB', 'Sécurité des applications web', 5, '2', 'ecrit', 't12'],
            ]],
        ]],
        'LMA-L1' => ['LMA', Niveau::L1, [
            [1, 'UEF11', 'Analyse 1', '3', false, [
                ['LMA1-ANA1', 'Analyse réelle 1', 5, '2', 'ecrit', 't5'],
                ['LMA1-SUITES', 'Suites et séries numériques', 4, '1.5', 'ecrit', 't9'],
            ]],
            [1, 'UEF12', 'Algèbre 1', '3', false, [
                ['LMA1-ALG1', 'Algèbre générale', 5, '2', 'ecrit', 't6'],
                ['LMA1-ALGL', 'Algèbre linéaire et calcul matriciel', 4, '1.5', 'ecrit', 't6'],
            ]],
            [1, 'UEF13', 'Informatique 1', '2', false, [
                ['LMA1-PY', 'Algorithmique et programmation Python', 4, '1.5', 'tp', 't11'],
            ]],
            [1, 'UET14', 'Langues et méthodologie 1', '1', false, [
                ['LMA1-ANG1', 'Anglais pour les sciences', 2, '1', 'cc', 't8'],
                ['LMA1-MTU', 'Méthodologie du travail universitaire', 3, '1', 'cc', 't10'],
            ]],
            [2, 'UEF21', 'Analyse 2', '3', false, [
                ['LMA1-ANA2', 'Analyse réelle 2', 5, '2', 'ecrit', 't5'],
                ['LMA1-EQD', 'Intégration et équations différentielles', 4, '1.5', 'ecrit', 't9'],
            ]],
            [2, 'UEF22', 'Probabilités 1', '2', false, [
                ['LMA1-PROBA', 'Probabilités élémentaires', 4, '1.5', 'ecrit', 't6'],
            ]],
        ]],
    ];

    /** Pondérations par mode d'évaluation (configuration « vérifiée », total 100). */
    private const PONDERATIONS = [
        'tp' => ['CONTROLE_CONTINU' => 40, 'EXAMEN_FINAL' => 60],
        'ecrit' => ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70],
        'cc' => ['CONTROLE_CONTINU' => 100],
    ];

    private const SPECIALITES = [
        'LSI' => 'Licence en Sciences de l\'Informatique',
        'LMA' => 'Licence en Mathématiques Appliquées',
    ];

    /** Classes : code => [programme, nom, effectif]. */
    private const CLASSES = [
        'L1INFO-G1' => ['LSI-L1', 'Licence 1 Sciences de l\'Informatique – Groupe 1', 12],
        'L1INFO-G2' => ['LSI-L1', 'Licence 1 Sciences de l\'Informatique – Groupe 2', 12],
        'L2INFO-G1' => ['LSI-L2', 'Licence 2 Sciences de l\'Informatique – Groupe 1', 11],
        'L2INFO-G2' => ['LSI-L2', 'Licence 2 Sciences de l\'Informatique – Groupe 2', 11],
        'L3INFO-G1' => ['LSI-L3', 'Licence 3 Sciences de l\'Informatique – Groupe 1', 10],
        'L3INFO-G2' => ['LSI-L3', 'Licence 3 Sciences de l\'Informatique – Groupe 2', 10],
        'L1MA-G1' => ['LMA-L1', 'Licence 1 Mathématiques Appliquées – Groupe 1', 9],
        'L1MA-G2' => ['LMA-L1', 'Licence 1 Mathématiques Appliquées – Groupe 2', 9],
    ];

    /** Feuilles qui ne vont pas jusqu'à la publication (le reste est publié) : « ECUE:TYPE » => état visé. */
    private const ETATS_PARTICULIERS = [
        'LSI2-SE2:EXAMEN' => 'en_revue',
        'LSI2-RES:EXAMEN' => 'renvoyee',
        'LSI3-SECU:EXAMEN' => 'soumise',
        'LMA1-ALGL:EXAMEN' => 'brouillon',
    ];

    /** Demandes de correction en attente sur des notes publiées : « ECUE:TYPE ». */
    private const CORRECTIONS = ['LSI1-ASD1:EXAMEN', 'LSI3-BDA:DS'];

    private const PRENOMS = [
        'Ahmed', 'Mohamed', 'Youssef', 'Amine', 'Aymen', 'Hamza', 'Skander', 'Wassim', 'Firas', 'Bilel', 'Oussama', 'Rayen',
        'Yassine', 'Malek', 'Iheb', 'Seifeddine', 'Houssem', 'Khalil', 'Nader', 'Ghassen', 'Anis', 'Montassar', 'Achraf', 'Zied',
        'Mariem', 'Yasmine', 'Eya', 'Nour', 'Rania', 'Amira', 'Salma', 'Fatma', 'Chaima', 'Ons', 'Rahma', 'Asma', 'Hiba',
        'Emna', 'Ines', 'Sirine', 'Molka', 'Khouloud', 'Wiem', 'Arij', 'Nesrine', 'Oumaima', 'Sana', 'Imen', 'Dorra',
    ];

    private const NOMS = [
        'Ben Salem', 'Trabelsi', 'Gharbi', 'Hammami', 'Jebali', 'Ayari', 'Dridi', 'Mejri', 'Sassi', 'Khelifi', 'Bouazizi',
        'Ben Ahmed', 'Chaouch', 'Mansouri', 'Ferjani', 'Hamdi', 'Jaziri', 'Karoui', 'Laabidi', 'Mbarki', 'Nasri', 'Omri',
        'Rezgui', 'Selmi', 'Tlili', 'Zouari', 'Baccouche', 'Chebbi', 'Dhaouadi', 'Ezzine', 'Fourati', 'Guesmi', 'Hosni',
        'Jlassi', 'Kefi', 'Louati', 'Marzouki', 'Nefzi', 'Ouni', 'Riahi', 'Slimani', 'Toumi', 'Yahyaoui', 'Zaghdoudi',
        'Abidi', 'Brahmi', 'Cherif', 'Daoud', 'Haddad', 'Amri',
    ];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Données de démonstration refusées en production.');

            return self::FAILURE;
        }

        $motDePasse = (string) ($this->option('password') ?: config('scolarite.demo.mot_de_passe', ''));

        if (mb_strlen($motDePasse) < 8) {
            $this->error('Mot de passe commun manquant : passez --password=… ou définissez DEMO_PASSWORD (8 caractères au moins) dans .env.');

            return self::FAILURE;
        }

        // shortcut: une seule empreinte bcrypt partagée par tous les comptes de démo (même mot de passe), pour la vitesse.
        $this->empreinte = Hash::make($motDePasse);

        try {
            DB::transaction(function (): void {
                $annee = $this->annee();
                $programmes = $this->programmes($annee);
                $this->comptesAdministration();
                $this->enseignantsEtAffectations($programmes, $annee);
                $etudiants = $this->classesEtEtudiants($programmes, $annee);
                $this->feuilles($programmes);
                $this->groupesOptions($programmes['LSI-L3'], $etudiants['LSI-L3']);
            });
        } finally {
            Auth::forgetUser();
        }

        $this->table(['Élément', 'Créés', 'Ignorés (existants)'], collect($this->bilan)->map(fn (array $b, string $k) => [$k, $b['creees'], $b['ignorees']])->values()->all());
        // Les tests ne doivent pas écraser le fichier local d'identifiants du développeur.
        if (! app()->runningUnitTests()) {
            $this->ecrireIdentifiants($motDePasse);
            $this->info('Identifiants de démonstration écrits dans '.self::FICHIER_IDENTIFIANTS.' (non versionné).');
        }

        return self::SUCCESS;
    }

    private function compter(string $element, bool $cree): void
    {
        $this->bilan[$element] ??= ['creees' => 0, 'ignorees' => 0];
        $this->bilan[$element][$cree ? 'creees' : 'ignorees']++;
    }

    private function annee(): AnneeUniversitaire
    {
        $debut = now()->month >= 9 ? now()->year : now()->year - 1;
        $annee = AnneeUniversitaire::query()->firstOrCreate(
            ['libelle' => $debut.'-'.($debut + 1)],
            ['date_debut' => $debut.'-09-01', 'date_fin' => ($debut + 1).'-08-31', 'actif' => true],
        );
        $this->compter('Années universitaires', $annee->wasRecentlyCreated);

        return $annee;
    }

    /**
     * @return array<string, array{programme: Programme, ecues: array<string, ProgrammeMatiere>}>
     */
    private function programmes(AnneeUniversitaire $annee): array
    {
        $service = app(ProgrammeService::class);
        $resultat = [];
        $specialites = [];

        foreach (self::SPECIALITES as $code => $intitule) {
            $specialite = Specialite::query()->whereRaw('lower(code) = ?', [mb_strtolower($code)])->first();
            $this->compter('Spécialités', $specialite === null);
            $specialite ??= Specialite::query()->forceCreate(['code' => $code, 'intitule' => $intitule, 'actif' => true]);
            $specialites[$code] = $specialite;
        }

        foreach (self::PROGRAMMES as $cle => [$codeSpecialite, $niveau, $unites]) {
            $programme = Programme::query()->where('specialite_id', $specialites[$codeSpecialite]->id)
                ->where('annee_universitaire_id', $annee->id)->where('niveau', $niveau->value)->first();
            $this->compter('Programmes', $programme === null);

            if ($programme === null) {
                $programme = $service->creer(['specialite_id' => $specialites[$codeSpecialite]->id, 'annee_universitaire_id' => $annee->id, 'niveau' => $niveau->value]);

                foreach ($unites as [$semestre, $codeUe, $intituleUe, $coefUe, $optionnelle, $ecues]) {
                    $unite = $service->ajouterUnite($programme, [
                        'code' => $codeUe, 'intitule' => $intituleUe, 'semestre' => $semestre, 'coefficient' => $coefUe,
                        'credits' => array_sum(array_column($ecues, 2)), 'optionnelle' => $optionnelle,
                    ]);
                    $this->compter('Unités d\'enseignement', true);

                    foreach ($ecues as $ordre => [$codeEcue, $intitule, $credits, $coef, $evaluation, $enseignant]) {
                        $matiere = Matiere::query()->where('code', $codeEcue)->first();
                        $this->compter('Matières', $matiere === null);
                        // Coefficient de la matière = celui de l'ECUE : alimente la moyenne indicative (ResultatEtudiantService).
                        $matiere ??= Matiere::query()->create(['code' => $codeEcue, 'intitule' => $intitule, 'coefficient' => $coef, 'actif' => true]);

                        $pm = $service->ajouterMatiere($unite, $matiere, [
                            'ordre' => $ordre + 1, 'code_ecue' => $codeEcue, 'credits' => $credits, 'coefficient' => $coef,
                            'heures_cours' => '21', 'heures_td' => $evaluation === 'cc' ? '21' : '10.5', 'heures_tp' => $evaluation === 'tp' ? '21' : '0',
                            'regime' => $evaluation === 'cc' ? 'controle_continu' : 'mixte',
                        ]);
                        app(RegleEvaluationService::class)->definir($pm, self::PONDERATIONS[$evaluation]);
                        $this->compter('ECUE (matières de programme)', true);
                    }
                }

                $programme = $service->valider($programme);
            }

            if ($programme->statut !== StatutProgramme::Valide) {
                throw new \RuntimeException("Le programme existant {$cle} n'est pas validé : impossible d'y publier des notes.");
            }

            $ecues = ProgrammeMatiere::query()->whereHas('unite', fn ($q) => $q->where('programme_id', $programme->id))->get()->keyBy('code_ecue')->all();
            $resultat[$cle] = ['programme' => $programme, 'ecues' => $ecues];
        }

        return $resultat;
    }

    /**
     * Compte actif, déjà activé (mot de passe de démonstration connu), avec ses rôles. Un compte existant est conservé tel quel.
     *
     * @param  list<Role>  $roles
     */
    private function compte(string $nom, string $email, array $roles, UserRole $roleHistorique, string $element): User
    {
        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
        $this->compter($element, $user === null);

        if ($user !== null) {
            return $user;
        }

        $user = new User(['name' => $nom, 'email' => mb_strtolower($email)]);
        $user->forceFill(['password' => $this->empreinte, 'role' => $roleHistorique, 'actif' => true, 'active_le' => now(), 'email_verified_at' => now()])->save();

        foreach ($roles as $role) {
            app(RoleService::class)->attribuer($user, $role);
        }

        return $user;
    }

    private function comptesAdministration(): void
    {
        $this->compte('Lotfi Ben Hassine', 'directeur.etudes@'.self::DOMAINE, [Role::SuperAdmin, Role::AdminAcademique], UserRole::Admin, 'Comptes administration');
        // Relecteur des feuilles : un compte distinct de leurs auteurs (séparation des tâches D-GOV-01).
        $this->relecteur = $this->compte('Najet Bouslama', 'admin.academique@'.self::DOMAINE, [Role::AdminAcademique], UserRole::Admin, 'Comptes administration');
        $this->compte('Raoudha Hmidi', 'scolarite@'.self::DOMAINE, [Role::Scolarite], UserRole::Admin, 'Comptes administration');
    }

    /**
     * @param  array<string, array{programme: Programme, ecues: array<string, ProgrammeMatiere>}>  $programmes
     */
    private function enseignantsEtAffectations(array $programmes, AnneeUniversitaire $annee): void
    {
        foreach (self::ENSEIGNANTS as $cle => [$prenom, $nom, $coordinateur]) {
            $email = Str::slug($prenom.' '.$nom, '.').'@'.self::DOMAINE;
            $enseignant = Enseignant::query()->whereRaw('lower(email) = ?', [$email])->first();
            $this->compter('Enseignants', $enseignant === null);
            $enseignant ??= Enseignant::query()->create(['prenom' => $prenom, 'nom' => $nom, 'email' => $email, 'actif' => true]);

            $roles = $coordinateur ? [Role::Enseignant, Role::Coordinateur] : [Role::Enseignant];
            $user = $this->compte($prenom.' '.$nom, $email, $roles, UserRole::Enseignant, 'Comptes enseignants');
            app(CompteEnseignantService::class)->lier($enseignant, $user);

            if ($coordinateur) {
                app(RoleService::class)->coordonner($user, $programmes['LSI-L2']['programme']);
                app(RoleService::class)->coordonner($user, $programmes['LSI-L3']['programme']);
            }

            $this->enseignants[$cle] = $enseignant;
            $this->comptesEnseignants[$cle] = $user;
        }

        $service = app(AffectationEnseignantService::class);

        foreach (self::PROGRAMMES as $cleProgramme => [, , $unites]) {
            foreach ($unites as [, , , , , $ecues]) {
                foreach ($ecues as [$codeEcue, , , , , $cleEnseignant]) {
                    $pm = $programmes[$cleProgramme]['ecues'][$codeEcue];
                    $existe = $service->enVigueur($pm) !== null;
                    $this->compter('Affectations enseignants', ! $existe);

                    if (! $existe) {
                        $service->affecter($pm, $this->enseignants[$cleEnseignant], $annee->date_debut->toDateString());
                        // Enseignant « référent » de la matière (champ historique affiché dans la gestion des matières).
                        $pm->matiere->enseignant_id ??= $this->enseignants[$cleEnseignant]->id;
                        $pm->matiere->save();
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, array{programme: Programme, ecues: array<string, ProgrammeMatiere>}>  $programmes
     * @return array<string, list<Etudiant>>
     */
    private function classesEtEtudiants(array $programmes, AnneeUniversitaire $annee): array
    {
        mt_srand(20260915);
        $emails = [];
        $parProgramme = [];

        foreach (self::CLASSES as $code => [$cleProgramme, $nomClasse, $effectif]) {
            $classe = Classe::query()->whereRaw('lower(code) = ?', [mb_strtolower($code)])->first();
            $this->compter('Classes', $classe === null);
            $classe ??= Classe::query()->create(['code' => $code, 'nom' => $nomClasse, 'actif' => true, 'programme_id' => $programmes[$cleProgramme]['programme']->id]);

            for ($i = 0; $i < $effectif; $i++) {
                // Noms tirés d'une suite déterministe : chaque exécution retrouve exactement les mêmes étudiants.
                do {
                    $prenom = self::PRENOMS[mt_rand(0, count(self::PRENOMS) - 1)];
                    $nom = self::NOMS[mt_rand(0, count(self::NOMS) - 1)];
                    $email = Str::slug($prenom.' '.$nom, '.').'@'.self::DOMAINE_ETUDIANTS;
                } while (isset($emails[$email]));
                $emails[$email] = true;

                $etudiant = Etudiant::query()->whereRaw('lower(email) = ?', [$email])->first();
                $this->compter('Étudiants', $etudiant === null);

                if ($etudiant === null) {
                    $etudiant = Etudiant::query()->create(['classe_id' => $classe->id, 'prenom' => $prenom, 'nom' => $nom, 'email' => $email]);
                    app(InscriptionService::class)->inscrire($etudiant, [
                        'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
                        'date_debut' => $annee->date_debut->copy()->addDays(14)->toDateString(), 'motif' => 'Inscription administrative '.$annee->libelle,
                    ]);
                    $this->compter('Inscriptions', true);
                }

                $user = $this->compte($prenom.' '.$nom, $email, [Role::Etudiant], UserRole::Etudiant, 'Comptes étudiants');
                app(CompteEtudiantService::class)->lier($etudiant, $user);
                $parProgramme[$cleProgramme][] = $etudiant;
            }
        }

        return $parProgramme;
    }

    /**
     * Feuilles du premier semestre de chaque niveau, par le cycle réel : l'enseignant affecté saisit et soumet,
     * l'administration académique (autre compte) prend en revue, approuve et publie.
     *
     * @param  array<string, array{programme: Programme, ecues: array<string, ProgrammeMatiere>}>  $programmes
     */
    private function feuilles(array $programmes): void
    {
        $service = app(FeuilleNotesService::class);

        foreach (self::PROGRAMMES as $cleProgramme => [, $niveau, $unites]) {
            $semestre = $niveau->semestres()[0];

            foreach ($unites as [$sem, , , , , $ecues]) {
                if ($sem !== $semestre) {
                    continue;
                }

                foreach ($ecues as [$codeEcue, , , , $evaluation, $cleEnseignant]) {
                    $pm = $programmes[$cleProgramme]['ecues'][$codeEcue];
                    $epreuves = match ($evaluation) {
                        'tp' => [[TypeNote::DS, 'DS 1'], [TypeNote::TP, 'TP noté'], [TypeNote::EXAMEN, 'Examen final']],
                        'ecrit' => [[TypeNote::DS, 'DS 1'], [TypeNote::EXAMEN, 'Examen final']],
                        default => [[TypeNote::DS, 'Contrôle continu 1'], [TypeNote::DS, 'Contrôle continu 2']],
                    };

                    foreach ($epreuves as [$type, $libelle]) {
                        $existe = FeuilleNotes::query()->where('programme_matiere_id', $pm->id)->where('type', $type->value)
                            ->whereRaw('lower(libelle) = ?', [mb_strtolower($libelle)])->exists();
                        $this->compter('Feuilles de notes', ! $existe);

                        if (! $existe) {
                            $this->feuille($service, $pm, $type, $libelle, $codeEcue.':'.$type->value, $this->comptesEnseignants[$cleEnseignant]);
                        }
                    }
                }
            }
        }
    }

    private function feuille(FeuilleNotesService $service, ProgrammeMatiere $pm, TypeNote $type, string $libelle, string $cle, User $enseignant): void
    {
        $etat = self::ETATS_PARTICULIERS[$cle] ?? 'publiee';
        mt_srand(crc32($pm->code_ecue.$type->value.$libelle));
        $difficulte = (crc32($pm->code_ecue) % 250) / 100 - 1.5;
        $biais = match ($type) {
            TypeNote::TP => 1.2,
            TypeNote::EXAMEN => -0.4,
            TypeNote::DS => 0.0,
        };

        Auth::setUser($enseignant);
        $feuille = $service->creer($pm, $type, $libelle);
        $lignes = [];

        foreach ($service->etudiants($feuille) as $index => $etudiant) {
            if ($etat === 'brouillon' && $index % 5 >= 2) {
                continue; // saisie en cours : 2 étudiants sur 5 seulement
            }

            if ($type !== TypeNote::TP && mt_rand(1, 100) <= 3) {
                $lignes[$etudiant->id] = ['statut' => 'absent', 'valeur' => ''];

                continue;
            }

            $valeur = $this->niveau($etudiant->email) + $difficulte + $biais + $this->gauss(1.8);
            $lignes[$etudiant->id] = ['statut' => 'note', 'valeur' => number_format(max(0, min(20, round($valeur * 4) / 4)), 2, '.', '')];
        }

        $feuille = $service->enregistrerSaisies($feuille, $lignes);
        foreach ($lignes as $_) {
            $this->compter('Saisies de notes (lignes)', true);
        }

        if ($etat === 'brouillon') {
            return;
        }

        $feuille = $service->soumettre($feuille);

        if ($etat === 'soumise') {
            return;
        }

        Auth::setUser($this->relecteur);
        $feuille = $service->prendreEnRevue($feuille);

        if ($etat === 'renvoyee') {
            $service->renvoyer($feuille, 'Écart de barème sur l\'exercice 3 pour plusieurs copies : merci de vérifier puis de soumettre à nouveau.');

            return;
        }

        if ($etat === 'en_revue') {
            return;
        }

        $service->publier($service->approuver($feuille));

        if (in_array($cle, self::CORRECTIONS, true)) {
            Auth::setUser($enseignant);
            $saisie = SaisieNote::query()->where('feuille_notes_id', $feuille->id)->where('statut', 'note')->where('valeur', '<', 18)->orderBy('id')->firstOrFail();
            app(CorrectionNoteService::class)->demander($saisie, 'note', number_format((float) $saisie->valeur + 1.5, 2, '.', ''), 'Erreur de report : un exercice de la copie n\'avait pas été comptabilisé.');
            $this->compter('Demandes de correction', true);
        }
    }

    /**
     * Niveau propre à chaque étudiant, stable (dérivé de son e-mail) : excellents, bons, moyens et en difficulté.
     */
    private function niveau(string $email): float
    {
        static $cache = [];

        if (! isset($cache[$email])) {
            $etat = mt_rand();
            mt_srand(crc32($email));
            $profil = mt_rand(1, 100);
            $base = match (true) {
                $profil <= 15 => 16.0,
                $profil <= 45 => 13.5,
                $profil <= 80 => 11.0,
                default => 8.0,
            };
            $cache[$email] = $base + $this->gauss(1.0);
            mt_srand($etat);
        }

        return $cache[$email];
    }

    private function gauss(float $ecartType): float
    {
        $u = max(mt_rand() / mt_getrandmax(), 1e-9);
        $v = mt_rand() / mt_getrandmax();

        return $ecartType * sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
    }

    /**
     * Groupe d'options du S6 (L3) ouvert : environ la moitié des étudiants ont déjà soumis leur choix (en attente de validation).
     *
     * @param  array{programme: Programme, ecues: array<string, ProgrammeMatiere>}  $l3
     * @param  list<Etudiant>  $etudiants
     */
    private function groupesOptions(array $l3, array $etudiants): void
    {
        $programme = $l3['programme'];
        $unites = UniteEnseignement::query()->where('programme_id', $programme->id)->where('optionnelle', true)->orderBy('code')->get();
        $existe = GroupeOption::query()->where('programme_id', $programme->id)->exists();
        $this->compter('Groupes d\'options', ! $existe);

        if ($existe) {
            return;
        }

        $service = app(OptionService::class);
        $groupe = $service->creerGroupe($programme, 6, 'Parcours d\'approfondissement (S6)', 1, array_values($unites->map(fn (UniteEnseignement $u): int => $u->id)->all()));
        $groupe = $service->changerStatut($groupe, 'ouvert', now()->subDays(3)->toDateTimeString(), now()->addDays(21)->toDateTimeString());

        foreach ($etudiants as $i => $etudiant) {
            if ($i % 2 === 0) {
                $service->choisir($groupe, $etudiant, $unites[$i % 4 === 0 ? 0 : 1]);
                $this->compter('Choix d\'options', true);
            }
        }
    }

    private function ecrireIdentifiants(string $motDePasse): void
    {
        $lignes = User::query()->with('attributionsRoles')
            ->where(fn ($q) => $q->where('email', 'like', '%@'.self::DOMAINE)->orWhere('email', 'like', '%@'.self::DOMAINE_ETUDIANTS))
            ->orderBy('id')->get()
            ->map(fn (User $u) => '| '.$u->email.' | '.$u->name.' | '.implode(', ', array_map(fn (Role $r) => $r->libelle(), $u->roles())).' |');

        $contenu = "# Identifiants de démonstration (LOCAL, NE PAS VERSIONNER)\n\n"
            .'Généré par `php artisan demo:populate` le '.now()->format('d/m/Y H:i').". Données fictives (domaine réservé `.test`).\n\n"
            ."**Mot de passe commun : `{$motDePasse}`**\n\n"
            ."Comptes conseillés pour la démonstration :\n\n"
            .'- Administrateur (super-admin + admin académique) : `directeur.etudes@'.self::DOMAINE."`\n"
            .'- Administratrice académique (revue et publication des feuilles) : `admin.academique@'.self::DOMAINE."`\n"
            .'- Scolarité : `scolarite@'.self::DOMAINE."`\n"
            .'- Enseignante + coordinatrice L2/L3 : `rim.ben.youssef@'.self::DOMAINE."`\n"
            .'- Enseignant : `mohamed.ali.ben.amor@'.self::DOMAINE."`\n"
            .'- Étudiant : tout compte en `@'.self::DOMAINE_ETUDIANTS."` ci-dessous\n\n"
            ."| E-mail | Nom | Rôles |\n|---|---|---|\n".$lignes->implode("\n")."\n";

        file_put_contents(base_path(self::FICHIER_IDENTIFIANTS), $contenu);
    }
}
