<?php

namespace Database\Seeders;

use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use Illuminate\Database\Seeder;

/**
 * Données de démonstration réalistes et déterministes (même jeu à chaque exécution).
 * Idempotent : les données de référence sont créées avec firstOrCreate et les notes
 * ne sont générées que pour les étudiants nouvellement créés.
 */
class ScolariteSeeder extends Seeder
{
    public function run(): void
    {
        $classes = [];
        foreach ([
            ['code' => 'LSI3-GR1', 'nom' => "Licence Systèmes d'Information 3 – Groupe 1"],
            ['code' => 'LSI3-GR2', 'nom' => "Licence Systèmes d'Information 3 – Groupe 2"],
        ] as $data) {
            $classes[$data['code']] = Classe::query()->firstOrCreate(
                ['code' => $data['code']],
                ['nom' => $data['nom'], 'actif' => true],
            );
        }

        $enseignants = [];
        foreach ([
            ['nom' => 'Ben Salah', 'prenom' => 'Karim', 'email' => 'karim.bensalah@exemple.tn'],
            ['nom' => 'Trabelsi', 'prenom' => 'Amel', 'email' => 'amel.trabelsi@exemple.tn'],
            ['nom' => 'Gharbi', 'prenom' => 'Slim', 'email' => 'slim.gharbi@exemple.tn'],
        ] as $data) {
            $enseignants[$data['email']] = Enseignant::query()->firstOrCreate(
                ['email' => $data['email']],
                ['nom' => $data['nom'], 'prenom' => $data['prenom'], 'actif' => true],
            );
        }

        $matieres = [];
        foreach ([
            ['intitule' => 'Architectures orientées services', 'coefficient' => 3, 'enseignant' => 'karim.bensalah@exemple.tn'],
            ['intitule' => 'Bases de données avancées', 'coefficient' => 2.5, 'enseignant' => 'amel.trabelsi@exemple.tn'],
            ['intitule' => 'Développement web', 'coefficient' => 2, 'enseignant' => 'slim.gharbi@exemple.tn'],
            ['intitule' => 'Génie logiciel', 'coefficient' => 1.5, 'enseignant' => 'karim.bensalah@exemple.tn'],
            ['intitule' => 'Anglais technique', 'coefficient' => 1, 'enseignant' => 'amel.trabelsi@exemple.tn'],
        ] as $data) {
            $matieres[] = Matiere::query()->firstOrCreate(
                ['intitule' => $data['intitule']],
                [
                    'coefficient' => $data['coefficient'],
                    'enseignant_id' => $enseignants[$data['enseignant']]->id,
                ],
            );
        }

        mt_srand(20261102);

        $etudiants = [
            ['LSI3-GR1', 'Jebali', 'Baha Eddine'],
            ['LSI3-GR1', 'Jazi', 'Ghayeth'],
            ['LSI3-GR1', 'Mansouri', 'Yasmine'],
            ['LSI3-GR1', 'Hammami', 'Oussama'],
            ['LSI3-GR1', 'Bouzid', 'Ines'],
            ['LSI3-GR1', 'Chaabane', 'Mehdi'],
            ['LSI3-GR2', 'Ayari', 'Sarra'],
            ['LSI3-GR2', 'Dridi', 'Walid'],
            ['LSI3-GR2', 'Khelifi', 'Nour'],
            ['LSI3-GR2', 'Sassi', 'Rami'],
            ['LSI3-GR2', 'Zouari', 'Haifa'],
            ['LSI3-GR2', 'Mejri', 'Aymen'],
        ];

        foreach ($etudiants as [$codeClasse, $nom, $prenom]) {
            $email = $this->email($prenom, $nom);

            $etudiant = Etudiant::query()->firstOrCreate(
                ['email' => $email],
                ['classe_id' => $classes[$codeClasse]->id, 'nom' => $nom, 'prenom' => $prenom],
            );

            if (! $etudiant->wasRecentlyCreated) {
                continue;
            }

            foreach ($matieres as $index => $matiere) {
                $types = $index < 3
                    ? [TypeNote::DS, TypeNote::TP, TypeNote::EXAMEN]
                    : [TypeNote::DS, TypeNote::EXAMEN];

                foreach ($types as $type) {
                    Note::query()->create([
                        'etudiant_id' => $etudiant->id,
                        'matiere_id' => $matiere->id,
                        'valeur' => mt_rand(600, 1850) / 100,
                        'type' => $type,
                    ]);
                }
            }
        }
    }

    private function email(string $prenom, string $nom): string
    {
        $slug = static fn (string $texte): string => strtolower(str_replace(' ', '', $texte));

        return $slug($prenom).'.'.$slug($nom).'@etudiant.exemple.tn';
    }
}
