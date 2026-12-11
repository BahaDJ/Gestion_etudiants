<?php

namespace App\Enums;

/**
 * Rôles organisationnels (propositions techniques, pas l'organigramme officiel de l'université).
 * Un compte peut cumuler plusieurs rôles (table user_roles). Les permissions de chaque rôle sont
 * fixées ici, versionnées et relues avec le code : il n'existe volontairement pas d'éditeur.
 * Toute nouvelle valeur exige aussi une migration de la contrainte CHECK user_roles_role_valide.
 */
enum Role: string
{
    case SuperAdmin = 'super_admin';
    case AdminAcademique = 'admin_academique';
    case Scolarite = 'scolarite';
    case Coordinateur = 'coordinateur';
    case Enseignant = 'enseignant';
    case Etudiant = 'etudiant';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }

    public function libelle(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super-administrateur',
            self::AdminAcademique => 'Administrateur académique',
            self::Scolarite => 'Scolarité',
            self::Coordinateur => 'Coordinateur de programme',
            self::Enseignant => 'Enseignant',
            self::Etudiant => 'Étudiant',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Comptes, rôles et sécurité. N\'accorde aucun droit académique à lui seul.',
            self::AdminAcademique => 'Structure académique, programmes, étudiants, inscriptions et notes. Attribue les rôles académiques.',
            self::Scolarite => 'Dossiers étudiants, inscriptions et consultation des notes.',
            self::Coordinateur => 'Uniquement les programmes qui lui sont confiés : consultation et soumission à la revue.',
            self::Enseignant => 'Uniquement ses propres affectations et la saisie des notes de ses matières en cours, via sa fiche enseignant liée.',
            self::Etudiant => 'Uniquement son propre dossier, via sa fiche étudiant liée. Aucun accès à la gestion.',
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => [
                Permission::UtilisateursVoir, Permission::UtilisateursGerer,
                Permission::RolesAttribuer, Permission::RolesAttribuerSysteme,
            ],
            self::AdminAcademique => [
                Permission::UtilisateursVoir, Permission::RolesAttribuer,
                Permission::EtudiantsVoir, Permission::EtudiantsGerer, Permission::InscriptionsGerer,
                Permission::NotesVoir, Permission::NotesGerer, Permission::NotesValider,
                Permission::StructureVoir, Permission::StructureGerer,
                Permission::ProgrammesVoir, Permission::ProgrammesGerer,
                Permission::StatistiquesVoir, Permission::ReglesAcademiquesGerer,
            ],
            self::Scolarite => [
                Permission::EtudiantsVoir, Permission::EtudiantsGerer, Permission::InscriptionsGerer,
                Permission::NotesVoir, Permission::StructureVoir, Permission::StatistiquesVoir,
            ],
            self::Coordinateur => [Permission::ProgrammesCoordonner],
            self::Enseignant => [Permission::AffectationsVoirSiennes, Permission::NotesSaisirSiennes],
            self::Etudiant => [Permission::DossierVoirSien],
        };
    }

    /**
     * Rôle système : seul un détenteur de « roles.attribuer_systeme » peut l'attribuer ou le retirer,
     * et un compte qui le détient ne peut être modifié que par un tel détenteur.
     */
    public function estSysteme(): bool
    {
        return in_array($this, [self::SuperAdmin, self::AdminAcademique], true);
    }

    public function permissionPourAttribuer(): Permission
    {
        return $this->estSysteme() ? Permission::RolesAttribuerSysteme : Permission::RolesAttribuer;
    }
}
