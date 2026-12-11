<?php

namespace App\Enums;

/**
 * Catalogue des permissions (actions élémentaires). Défini dans le code et non en base :
 * aucune interface ne peut créer une permission ni l'ajouter à un rôle, ce qui empêche
 * un administrateur de s'accorder des droits arbitraires. Une permission n'ouvre jamais
 * l'accès à toutes les ressources : les Policies vérifient en plus le périmètre (programme
 * coordonné, fiche enseignant liée…).
 */
enum Permission: string
{
    // Système (comptes et sécurité)
    case UtilisateursVoir = 'utilisateurs.voir';
    case UtilisateursGerer = 'utilisateurs.gerer';
    case RolesAttribuer = 'roles.attribuer';
    case RolesAttribuerSysteme = 'roles.attribuer_systeme';

    // Scolarité
    case EtudiantsVoir = 'etudiants.voir';
    case EtudiantsGerer = 'etudiants.gerer';
    case InscriptionsGerer = 'inscriptions.gerer';
    case NotesVoir = 'notes.voir';
    case NotesGerer = 'notes.gerer';
    case NotesValider = 'notes.valider';

    // Structure académique
    case StructureVoir = 'structure.voir';
    case StructureGerer = 'structure.gerer';
    case ProgrammesVoir = 'programmes.voir';
    case ProgrammesGerer = 'programmes.gerer';
    case ProgrammesCoordonner = 'programmes.coordonner';
    case StatistiquesVoir = 'statistiques.voir';
    case ReglesAcademiquesGerer = 'regles_academiques.gerer';

    // Espace personnel
    case AffectationsVoirSiennes = 'affectations.voir_siennes';
    case DossierVoirSien = 'dossier.voir_sien';
    case NotesSaisirSiennes = 'notes.saisir_siennes';

    /**
     * Permissions des espaces personnels : jamais d'accès à l'espace d'administration.
     *
     * @return list<self>
     */
    public static function personnelles(): array
    {
        return [self::AffectationsVoirSiennes, self::DossierVoirSien, self::NotesSaisirSiennes];
    }

    public function libelle(): string
    {
        return match ($this) {
            self::UtilisateursVoir => 'Consulter les comptes utilisateurs',
            self::UtilisateursGerer => 'Créer, modifier, activer ou désactiver des comptes',
            self::RolesAttribuer => 'Attribuer les rôles académiques (hors rôles système)',
            self::RolesAttribuerSysteme => 'Attribuer les rôles système (super-administrateur, administrateur académique)',
            self::EtudiantsVoir => 'Consulter les étudiants',
            self::EtudiantsGerer => 'Créer, modifier ou supprimer des étudiants',
            self::InscriptionsGerer => 'Inscrire, transférer ou clôturer une inscription',
            self::NotesVoir => 'Consulter les notes et résultats',
            self::NotesGerer => 'Saisir, modifier ou supprimer des notes',
            self::NotesValider => 'Approuver, publier et verrouiller les feuilles de notes ; décider des corrections',
            self::NotesSaisirSiennes => 'Saisir et soumettre les notes de ses propres matières (affectation en cours)',
            self::StructureVoir => 'Consulter matières, classes et enseignants',
            self::StructureGerer => 'Gérer matières, classes, enseignants et affectations',
            self::ProgrammesVoir => 'Consulter tous les programmes',
            self::ProgrammesGerer => 'Créer et modifier les brouillons, approuver, valider, archiver et dupliquer les programmes',
            self::ProgrammesCoordonner => 'Consulter et soumettre à la revue les programmes coordonnés (périmètre limité)',
            self::StatistiquesVoir => 'Consulter les indicateurs du tableau de bord',
            self::ReglesAcademiquesGerer => 'Préparer et approuver les versions de règles de calcul académique (jamais sa propre version)',
            self::AffectationsVoirSiennes => 'Consulter ses propres affectations d\'enseignement',
            self::DossierVoirSien => 'Consulter son propre dossier étudiant (fiche liée)',
        };
    }

    public function groupe(): string
    {
        return match (true) {
            in_array($this, self::personnelles(), true) => 'Espace personnel',
            str_starts_with($this->value, 'utilisateurs.'), str_starts_with($this->value, 'roles.') => 'Comptes et sécurité',
            str_starts_with($this->value, 'etudiants.'), str_starts_with($this->value, 'inscriptions.'), str_starts_with($this->value, 'notes.') => 'Scolarité',
            default => 'Structure académique',
        };
    }

    /**
     * Permissions qui ouvrent l'espace d'administration (pages et /api de gestion).
     * Les espaces personnels (enseignant, étudiant) en sont exclus.
     *
     * @return list<self>
     */
    public static function administration(): array
    {
        $permissions = [];

        foreach (self::cases() as $permission) {
            if (! in_array($permission, self::personnelles(), true)) {
                $permissions[] = $permission;
            }
        }

        return $permissions;
    }
}
