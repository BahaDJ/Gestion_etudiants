<?php

namespace App\Support;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use LogicException;

/**
 * Permet aux composants Livewire de réutiliser les règles et messages des Form Requests de l'API :
 * une seule définition des règles de validation pour l'API et pour l'interface.
 */
final class ReglesFormulaire
{
    /**
     * Instancie un Form Request hors d'un cycle HTTP, avec les paramètres de route dont ses règles
     * dépendent (ex. ['etudiant' => $etudiant] pour ignorer l'e-mail de l'étudiant modifié).
     *
     * @param  class-string<FormRequest>  $classe
     * @param  array<string, mixed>  $parametresDeRoute
     */
    public static function pour(string $classe, array $parametresDeRoute = [], string $methode = 'POST'): FormRequest
    {
        $requete = $classe::create('/', $methode);

        $requete->setRouteResolver(static fn (): object => new class($parametresDeRoute)
        {
            /** @param array<string, mixed> $parametres */
            public function __construct(private readonly array $parametres) {}

            public function parameter(string $nom, mixed $defaut = null): mixed
            {
                return $this->parametres[$nom] ?? $defaut;
            }
        });

        return $requete;
    }

    /**
     * Règles du Form Request limitées aux champs du formulaire : les règles « prohibited » des champs
     * protégés (id, role, created_at…) n'ont pas de sens pour un composant Livewire.
     *
     * @param  list<string>  $champs
     * @return array<string, mixed>
     */
    public static function regles(FormRequest $requete, array $champs): array
    {
        // rules() n'est pas déclarée par FormRequest elle-même : chaque requête réutilisée ici doit la définir.
        if (! method_exists($requete, 'rules')) {
            throw new LogicException($requete::class.' ne définit pas de règles de validation.');
        }

        return Arr::only($requete->rules(), $champs);
    }

    /**
     * Messages du Form Request complétés par des messages génériques en français
     * (l'application n'embarque pas de fichiers de traduction de validation).
     *
     * @return array<string, string>
     */
    public static function messages(FormRequest $requete): array
    {
        return $requete->messages() + [
            'required' => 'Le champ :attribute est obligatoire.',
            'required_without' => 'Le champ :attribute est obligatoire.',
            'string' => 'Le champ :attribute doit être un texte.',
            'max' => 'Le champ :attribute est trop long (:max caractères au plus).',
            'email' => 'L\'adresse e-mail n\'est pas valide.',
            'integer' => 'Le champ :attribute doit être un nombre entier.',
            'numeric' => 'Le champ :attribute doit être un nombre.',
            'min' => 'Le champ :attribute est trop petit.',
            'exists' => 'La valeur choisie pour :attribute n\'existe pas.',
            'enum' => 'La valeur choisie pour :attribute n\'est pas valide.',
            'in' => 'La valeur choisie pour :attribute n\'est pas valide.',
            'date' => 'Le champ :attribute doit être une date valide.',
            'prohibits' => 'Ce champ ne peut pas être renseigné avec un autre champ déjà rempli.',
        ];
    }

    /**
     * Libellés français des champs.
     *
     * @return array<string, string>
     */
    public static function attributs(): array
    {
        return [
            'nom' => 'nom',
            'prenom' => 'prénom',
            'email' => 'e-mail',
            'classe_id' => 'classe',
            'intitule' => 'intitulé',
            'coefficient' => 'coefficient',
            'enseignant_id' => 'enseignant',
            'etudiant_id' => 'étudiant',
            'matiere_id' => 'matière',
            'programme_matiere_id' => 'matière du programme',
            'type' => 'type',
            'valeur' => 'note',
            'date_debut' => 'date de début',
            'date_fin' => 'date de fin',
            'date_effet' => 'date d\'effet',
            'annee_universitaire_id' => 'année universitaire',
            'motif' => 'motif',
            'statut' => 'statut',
            'name' => 'nom',
            'roles' => 'rôles',
            'roles.*' => 'rôle',
            'user_id' => 'compte',
            'programme_id' => 'programme',
        ];
    }
}
