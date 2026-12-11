<?php

namespace App\Services;

use App\Enums\StatutFeuille;
use App\Enums\StatutSessionControle;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\InscriptionControle;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\ResultatAcademique;
use App\Models\SessionControle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sessions de contrôle (rattrapage) : création avec la version de règles en vigueur, cycle préparation →
 * inscriptions → examens → clôturée, inscriptions individuelles par ECUE (jamais sans éligibilité établie),
 * annulations motivées. Les notes de contrôle passent par les feuilles de notes (même cycle de vie) ; les
 * résultats de contrôle sont figés à part (ResultatsAcademiquesService, session « controle »). Tout est journalisé.
 */
class SessionControleService
{
    public function __construct(
        private readonly RegleAcademiqueService $regles,
        private readonly EligibiliteControleService $eligibilite,
        private readonly JournalAuditService $journal,
    ) {}

    /**
     * @throws ValidationException
     */
    public function creer(Programme $programme, int $semestre, string $libelle, string $inscriptionsDebut, string $inscriptionsFin, ?string $examensDebut = null, ?string $examensFin = null): SessionControle
    {
        $version = $this->regles->enVigueur($programme)
            ?? throw ValidationException::withMessages(['semestre' => ['Aucune version de règles approuvée pour l\'année de ce programme.']]);

        if (! in_array($semestre, $programme->niveau->semestres(), true)) {
            throw ValidationException::withMessages(['semestre' => ['Semestre hors du niveau du programme.']]);
        }

        $donnees = $this->validerDonnees($libelle, $inscriptionsDebut, $inscriptionsFin, $examensDebut, $examensFin);

        try {
            return DB::transaction(function () use ($programme, $semestre, $version, $donnees): SessionControle {
                $session = new SessionControle;
                $session->forceFill([...$donnees, 'programme_id' => $programme->id, 'semestre' => $semestre, 'regle_academique_id' => $version->id, 'creee_par' => Auth::user()?->id])->save();
                $this->journal->enregistrer('controle.session_creee', $session, [...$donnees, 'semestre' => $semestre, 'regle_academique_id' => $version->id]);

                return $session;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['semestre' => ['Une session de contrôle existe déjà pour ce semestre de ce programme.']]);
            }

            throw $e;
        }
    }

    /**
     * @throws ValidationException
     */
    public function modifier(SessionControle $session, string $libelle, string $inscriptionsDebut, string $inscriptionsFin, ?string $examensDebut = null, ?string $examensFin = null): SessionControle
    {
        $donnees = $this->validerDonnees($libelle, $inscriptionsDebut, $inscriptionsFin, $examensDebut, $examensFin);

        return DB::transaction(function () use ($session, $donnees): SessionControle {
            $courante = $this->verrouiller($session);

            if ($courante->statut === StatutSessionControle::Cloturee) {
                throw ValidationException::withMessages(['statut' => ['Une session clôturée ne se modifie plus.']]);
            }

            $avant = $courante->only(array_keys($donnees));
            $courante->forceFill($donnees)->save();
            $this->journal->enregistrer('controle.session_modifiee', $courante, ['avant' => $avant, 'apres' => $donnees]);

            return $courante;
        });
    }

    /**
     * Étape suivante. Ouvrir les inscriptions exige des résultats principaux figés ; clôturer exige que toutes les
     * feuilles de contrôle soient publiées (ou verrouillées).
     *
     * @throws ValidationException
     */
    public function avancer(SessionControle $session): SessionControle
    {
        return DB::transaction(function () use ($session): SessionControle {
            $courante = $this->verrouiller($session);
            $cible = $courante->statut->suivant()
                ?? throw ValidationException::withMessages(['statut' => ['La session est déjà clôturée.']]);

            if ($cible === StatutSessionControle::Inscriptions && ! ResultatAcademique::query()->where('programme_id', $courante->programme_id)
                ->where('periode', "S{$courante->semestre}")->where('session', 'principale')->where('actif', true)->exists()) {
                throw ValidationException::withMessages(['statut' => ["Aucun résultat de la session principale n'est figé pour le semestre {$courante->semestre} : l'éligibilité ne peut pas être établie."]]);
            }

            if ($cible === StatutSessionControle::Cloturee && FeuilleNotes::query()->where('session_controle_id', $courante->id)
                ->whereNotIn('statut', [StatutFeuille::Publiee->value, StatutFeuille::Verrouillee->value])->exists()) {
                throw ValidationException::withMessages(['statut' => ['Des feuilles de contrôle ne sont pas encore publiées.']]);
            }

            $avant = $courante->statut;
            $courante->statut = $cible;
            $courante->save();
            $this->journal->enregistrer('controle.session_statut', $courante, ['de' => $avant->value, 'vers' => $cible->value]);

            return $courante;
        });
    }

    /**
     * Inscription à l'épreuve de contrôle d'un ECUE. Étudiant : pendant la période d'inscription. Administration :
     * inscriptions ou examens, motif obligatoire. Dans tous les cas, l'élément doit être ÉLIGIBLE.
     *
     * @throws ValidationException
     */
    public function inscrire(SessionControle $session, Etudiant $etudiant, ProgrammeMatiere $pm, bool $administratif, ?string $motif = null): InscriptionControle
    {
        $motif = trim((string) $motif);

        if ($administratif && $motif === '') {
            throw ValidationException::withMessages(['motif' => ['Une inscription administrative exige un motif.']]);
        }

        try {
            return DB::transaction(function () use ($session, $etudiant, $pm, $administratif, $motif): InscriptionControle {
                $courante = $this->verrouiller($session);
                $ouverte = $administratif
                    ? in_array($courante->statut, [StatutSessionControle::Inscriptions, StatutSessionControle::Examens], true)
                    : $courante->periodeInscriptionOuverte();

                if (! $ouverte) {
                    throw ValidationException::withMessages(['session' => ['Les inscriptions à cette session ne sont pas ouvertes.']]);
                }

                $this->exigerFeuilleEnBrouillon($courante, $pm);
                $eligibilite = $this->eligibilite->pourMatiere($courante, $etudiant, $pm);

                if ($eligibilite === null || $eligibilite['statut'] !== EligibiliteControleService::ELIGIBLE) {
                    throw ValidationException::withMessages(['programme_matiere_id' => ['Inscription refusée : '.($eligibilite['raison'] ?? 'élément non éligible pour cet étudiant.')]]);
                }

                if (InscriptionControle::query()->where('session_controle_id', $courante->id)->where('etudiant_id', $etudiant->id)
                    ->where('programme_matiere_id', $pm->id)->where('statut', InscriptionControle::INSCRITE)->exists()) {
                    throw ValidationException::withMessages(['programme_matiere_id' => ['Déjà inscrit(e) à cette épreuve.']]);
                }

                $inscription = new InscriptionControle;
                $inscription->forceFill([
                    'session_controle_id' => $courante->id, 'etudiant_id' => $etudiant->id, 'programme_matiere_id' => $pm->id,
                    'statut' => InscriptionControle::INSCRITE, 'eligibilite' => $eligibilite, 'motif' => $motif === '' ? null : $motif,
                    'inscrite_par' => Auth::user()?->id,
                ])->save();
                $this->journal->enregistrer('controle.inscription', $inscription, ['etudiant_id' => $etudiant->id, 'programme_matiere_id' => $pm->id, 'administratif' => $administratif, 'motif' => $motif, 'eligibilite' => $eligibilite['raison']]);

                return $inscription;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['programme_matiere_id' => ['Déjà inscrit(e) à cette épreuve.']]);
            }

            throw $e;
        }
    }

    /**
     * Annulation (jamais une suppression). Étudiant : pendant la période d'inscription ; administration : motif.
     * Impossible dès que la feuille de contrôle de l'élément a quitté le brouillon.
     *
     * @throws ValidationException
     */
    public function annuler(InscriptionControle $inscription, bool $administratif, ?string $motif = null): InscriptionControle
    {
        $motif = trim((string) $motif);

        if ($administratif && $motif === '') {
            throw ValidationException::withMessages(['motif' => ['Une annulation administrative exige un motif.']]);
        }

        return DB::transaction(function () use ($inscription, $administratif, $motif): InscriptionControle {
            $session = $this->verrouiller($inscription->session);
            $courante = InscriptionControle::query()->whereKey($inscription->id)->lockForUpdate()->firstOrFail();

            if ($courante->statut !== InscriptionControle::INSCRITE) {
                throw ValidationException::withMessages(['inscription' => ['Inscription déjà annulée.']]);
            }

            if (! $administratif && ! $session->periodeInscriptionOuverte()) {
                throw ValidationException::withMessages(['inscription' => ['La période d\'inscription est close : seule l\'administration peut annuler.']]);
            }

            // Même fenêtre que l'inscription administrative : rien ne change dans une session en préparation ou clôturée.
            if ($administratif && ! in_array($session->statut, [StatutSessionControle::Inscriptions, StatutSessionControle::Examens], true)) {
                throw ValidationException::withMessages(['inscription' => ['Session clôturée ou en préparation : aucune annulation possible.']]);
            }

            $this->exigerFeuilleEnBrouillon($session, $courante->programmeMatiere);
            $courante->forceFill(['statut' => InscriptionControle::ANNULEE, 'annulee_par' => Auth::user()?->id, 'annulee_le' => now(), 'motif_annulation' => $motif === '' ? null : $motif])->save();
            $this->journal->enregistrer('controle.inscription_annulee', $courante, ['etudiant_id' => $courante->etudiant_id, 'programme_matiere_id' => $courante->programme_matiere_id, 'administratif' => $administratif, 'motif' => $motif]);

            return $courante;
        });
    }

    private function verrouiller(SessionControle $session): SessionControle
    {
        return SessionControle::query()->with('regleAcademique')->whereKey($session->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * L'effectif d'une feuille de contrôle soumise ne change plus (cohérence avec D-GOV-03).
     *
     * @throws ValidationException
     */
    private function exigerFeuilleEnBrouillon(SessionControle $session, ProgrammeMatiere $pm): void
    {
        if (FeuilleNotes::query()->where('session_controle_id', $session->id)->where('programme_matiere_id', $pm->id)
            ->where('statut', '!=', StatutFeuille::Brouillon->value)->exists()) {
            throw ValidationException::withMessages(['programme_matiere_id' => ['La feuille de contrôle de cet élément est déjà soumise : effectif figé.']]);
        }
    }

    /**
     * @return array{libelle: string, inscriptions_debut: string, inscriptions_fin: string, examens_debut: string|null, examens_fin: string|null}
     *
     * @throws ValidationException
     */
    private function validerDonnees(string $libelle, string $inscriptionsDebut, string $inscriptionsFin, ?string $examensDebut, ?string $examensFin): array
    {
        $libelle = trim($libelle);
        $erreurs = [];
        $date = fn (?string $v): ?string => $v === null || trim($v) === '' ? null : (strtotime($v) === false ? 'invalide' : date('Y-m-d', (int) strtotime($v)));
        $donnees = ['libelle' => $libelle, 'inscriptions_debut' => $date($inscriptionsDebut), 'inscriptions_fin' => $date($inscriptionsFin), 'examens_debut' => $date($examensDebut), 'examens_fin' => $date($examensFin)];

        if ($libelle === '' || mb_strlen($libelle) > 150) {
            $erreurs['libelle'] = ['Libellé obligatoire (150 caractères au plus).'];
        }

        foreach ($donnees as $champ => $valeur) {
            if ($valeur === 'invalide' || (in_array($champ, ['inscriptions_debut', 'inscriptions_fin'], true) && $valeur === null)) {
                $erreurs[$champ] = ['Date obligatoire et valide.'];
            }
        }

        if ($erreurs === [] && ($donnees['inscriptions_debut'] > $donnees['inscriptions_fin'] || ($donnees['examens_debut'] && $donnees['examens_fin'] && $donnees['examens_debut'] > $donnees['examens_fin']))) {
            $erreurs['inscriptions_fin'] = ['Chaque période doit finir après son début.'];
        }

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        /** @var array{libelle: string, inscriptions_debut: string, inscriptions_fin: string, examens_debut: string|null, examens_fin: string|null} $donnees */
        return $donnees;
    }
}
