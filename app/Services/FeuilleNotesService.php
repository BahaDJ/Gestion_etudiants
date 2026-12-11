<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\StatutFeuille;
use App\Enums\StatutInscription;
use App\Enums\StatutSaisie;
use App\Enums\StatutSessionControle;
use App\Enums\TypeNote;
use App\Models\AffectationEnseignant;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\InscriptionControle;
use App\Models\ProgrammeMatiere;
use App\Models\SaisieNote;
use App\Models\SessionControle;
use App\Models\User;
use App\Support\Centiemes;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie des feuilles de notes (voir StatutFeuille). Chaque transition est transactionnelle, verrouille
 * la feuille (soumissions concurrentes sérialisées), vérifie l'état de départ et est journalisée.
 *
 * Seule la publication écrit les notes officielles, par NoteService (mêmes contrôles de contexte que la saisie
 * administrative) : un brouillon, une feuille soumise ou approuvée n'atteint jamais les moyennes ni l'étudiant.
 * L'autorisation (qui peut faire quoi) relève de FeuilleNotesPolicy ; ce service porte les règles métier.
 */
class FeuilleNotesService
{
    private const NOTE_MAX = 2000;

    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly NoteService $notes,
        private readonly RegleEvaluationService $regles,
    ) {}

    /**
     * @throws ValidationException
     */
    public function creer(ProgrammeMatiere $programmeMatiere, TypeNote $type, string $libelle, ?SessionControle $session = null): FeuilleNotes
    {
        if ($session !== null) {
            // Feuille de contrôle : session en phase d'examens, même programme et même semestre, épreuve de type EXAMEN.
            if ($session->statut !== StatutSessionControle::Examens || $session->programme_id !== $programmeMatiere->unite->programme_id
                || $session->semestre !== $programmeMatiere->unite->semestre || $type !== TypeNote::EXAMEN) {
                throw ValidationException::withMessages(['session_controle_id' => ['Feuille de contrôle impossible : session hors phase d\'examens, autre programme ou semestre, ou type autre qu\'EXAMEN.']]);
            }
        }
        $libelle = trim(preg_replace('/\s+/u', ' ', $libelle) ?? '');

        if ($libelle === '' || mb_strlen($libelle) > 100) {
            throw ValidationException::withMessages(['libelle' => ['Le libellé est obligatoire (100 caractères au plus).']]);
        }

        if (! $programmeMatiere->unite->programme->estValide()) {
            throw ValidationException::withMessages(['programme_matiere_id' => ['Le programme de cette matière n\'est pas validé : aucune note ne peut y être saisie.']]);
        }

        try {
            return DB::transaction(function () use ($programmeMatiere, $type, $libelle, $session): FeuilleNotes {
                if ($session !== null) {
                    // Sous verrou : la session peut avoir changé d'étape, et une seule feuille de contrôle par élément
                    // et par session (sinon le moteur n'aurait aucun moyen de choisir entre deux notes de contrôle).
                    $courante = SessionControle::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

                    if ($courante->statut !== StatutSessionControle::Examens) {
                        throw ValidationException::withMessages(['session_controle_id' => ['La session de contrôle n\'est plus en phase d\'examens.']]);
                    }

                    if (FeuilleNotes::query()->where('session_controle_id', $courante->id)->where('programme_matiere_id', $programmeMatiere->id)->exists()) {
                        throw ValidationException::withMessages(['session_controle_id' => ['Une feuille de contrôle existe déjà pour cet élément dans cette session.']]);
                    }
                }

                $feuille = new FeuilleNotes(['programme_matiere_id' => $programmeMatiere->id, 'type' => $type, 'libelle' => $libelle]);
                $feuille->creee_par = Auth::user()?->id;
                $feuille->session_controle_id = $session?->id;
                $feuille->save();
                $this->journal->enregistrer('feuille.creee', $feuille, ['type' => $type->value, 'libelle' => $libelle, 'session_controle_id' => $session?->id]);

                return $feuille;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505' && str_contains($e->getMessage(), 'feuilles_notes_controle_unique')) {
                throw ValidationException::withMessages(['session_controle_id' => ['Une feuille de contrôle existe déjà pour cet élément dans cette session.']]);
            }

            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['libelle' => ['Une feuille de ce type porte déjà ce libellé pour cette matière.']]);
            }

            throw $e;
        }
    }

    /**
     * Étudiants concernés : ceux dont la classe actuelle suit le programme de la matière (même règle que NoteService) ;
     * pour une feuille de contrôle, seulement ceux inscrits à l'épreuve de contrôle de cet élément.
     *
     * @return Collection<int, Etudiant>
     */
    public function etudiants(FeuilleNotes $feuille): Collection
    {
        $programmeId = $feuille->programmeMatiere->unite->programme_id;

        return Etudiant::query()
            ->whereHas('classe', fn (Builder $q) => $q->where('programme_id', $programmeId))
            ->when($feuille->session_controle_id !== null, fn (Builder $q) => $q->whereIn('id', InscriptionControle::query()
                ->where('session_controle_id', $feuille->session_controle_id)->where('programme_matiere_id', $feuille->programme_matiere_id)
                ->where('statut', InscriptionControle::INSCRITE)->select('etudiant_id')))
            ->orderBy('nom')->orderBy('prenom')->orderBy('id')
            ->get(['id', 'nom', 'prenom', 'email', 'classe_id']);
    }

    /**
     * Enregistre le brouillon en une seule fois (tout ou rien). Une ligne vide efface la saisie (« non saisie »).
     *
     * @param  array<int|string, array{statut?: string|null, valeur?: string|int|float|null}>  $lignes  etudiant_id => saisie
     *
     * @throws ValidationException
     */
    public function enregistrerSaisies(FeuilleNotes $feuille, array $lignes): FeuilleNotes
    {
        return DB::transaction(function () use ($feuille, $lignes): FeuilleNotes {
            $verrouillee = $this->chargerVerrouillee($feuille);
            $this->exigerStatut($verrouillee, StatutFeuille::Brouillon, 'Seule une feuille en brouillon peut être modifiée.');

            $autorises = $this->etudiants($verrouillee)->pluck('id')->all();
            $horsEffectif = $this->horsEffectif($verrouillee)->pluck('etudiant_id')->all();
            $erreurs = [];
            $ecritures = [];

            foreach ($lignes as $etudiantId => $ligne) {
                $etudiantId = (int) $etudiantId;
                $cle = "saisies.{$etudiantId}";
                $statutBrut = trim((string) ($ligne['statut'] ?? ''));
                $valeurBrute = trim(str_replace(',', '.', (string) ($ligne['valeur'] ?? '')));
                $vide = $statutBrut === '' && $valeurBrute === '';

                // Hors effectif, une saisie existante peut seulement être retirée (étudiant sorti du programme).
                if (! in_array($etudiantId, $autorises, true) && ! ($vide && in_array($etudiantId, $horsEffectif, true))) {
                    $erreurs["{$cle}.statut"] = ['Cet étudiant ne suit pas le programme de cette matière.'];

                    continue;
                }

                if ($vide) {
                    $ecritures[$etudiantId] = null;

                    continue;
                }

                $statut = $statutBrut === '' ? StatutSaisie::Note : StatutSaisie::tryFrom($statutBrut);

                if ($statut === null) {
                    $erreurs["{$cle}.statut"] = ['Statut de saisie invalide.'];

                    continue;
                }

                if ($statut !== StatutSaisie::Note) {
                    $ecritures[$etudiantId] = ['statut' => $statut, 'valeur' => null];

                    continue;
                }

                $centiemes = $valeurBrute === '' ? null : Centiemes::depuis($valeurBrute);

                if ($centiemes === null || $centiemes > self::NOTE_MAX) {
                    $erreurs["{$cle}.valeur"] = ['La note doit être comprise entre 0 et 20 (deux décimales au plus).'];

                    continue;
                }

                $ecritures[$etudiantId] = ['statut' => $statut, 'valeur' => Centiemes::formater($centiemes, 2)];
            }

            if ($erreurs !== []) {
                throw ValidationException::withMessages($erreurs);
            }

            foreach ($ecritures as $etudiantId => $ecriture) {
                if ($ecriture === null) {
                    SaisieNote::query()->where('feuille_notes_id', $verrouillee->id)->where('etudiant_id', $etudiantId)->delete();
                } else {
                    SaisieNote::query()->updateOrCreate(['feuille_notes_id' => $verrouillee->id, 'etudiant_id' => $etudiantId], $ecriture);
                }
            }

            $this->journal->enregistrer('feuille.saisies_enregistrees', $verrouillee, $this->decompte($verrouillee));

            return $verrouillee;
        });
    }

    /**
     * Saisies d'étudiants qui ne suivent plus le programme de la matière (changement de classe après la
     * saisie). Elles bloquent soumission et approbation : publiées, elles échoueraient au contrôle de contexte.
     *
     * @return Collection<int, SaisieNote>
     */
    public function horsEffectif(FeuilleNotes $feuille): Collection
    {
        return SaisieNote::query()->where('feuille_notes_id', $feuille->id)
            ->whereNotIn('etudiant_id', $this->etudiants($feuille)->pluck('id'))
            ->with('etudiant:id,nom,prenom')->orderBy('id')->get();
    }

    /**
     * D-GOV-03 : saisies d'une feuille soumise dont l'étudiant a changé de classe ou d'inscription active depuis la
     * soumission (comparaison avec l'instantané). Vide pour un brouillon (l'effectif courant y fait foi).
     *
     * @return \Illuminate\Support\Collection<int, array{saisie: SaisieNote, avant: array{classe_id: int|null, inscription_id: int|null}, apres: array{classe_id: int, inscription_id: int|null}}>
     */
    public function ecarts(FeuilleNotes $feuille): \Illuminate\Support\Collection
    {
        if ($feuille->statut === StatutFeuille::Brouillon) {
            return collect();
        }

        return SaisieNote::query()->where('feuille_notes_id', $feuille->id)
            ->with(['etudiant:id,nom,prenom,classe_id', 'etudiant.inscriptionActive:id,etudiant_id'])->orderBy('id')->get()
            ->map(fn (SaisieNote $s): array => [
                'saisie' => $s,
                'avant' => ['classe_id' => $s->classe_id_soumission, 'inscription_id' => $s->inscription_id_soumission],
                'apres' => ['classe_id' => $s->etudiant->classe_id, 'inscription_id' => $s->etudiant->inscriptionActive?->id],
            ])
            ->filter(fn (array $e): bool => $e['avant'] !== $e['apres'])
            ->values();
    }

    /**
     * @throws ValidationException
     */
    private function exigerSansEcart(FeuilleNotes $feuille): void
    {
        $ecarts = $this->ecarts($feuille);

        if ($ecarts->isNotEmpty()) {
            $noms = $ecarts->map(fn (array $e) => $e['saisie']->etudiant->prenom.' '.$e['saisie']->etudiant->nom)->implode(', ');

            throw ValidationException::withMessages(['statut' => ["Classe ou inscription modifiée depuis la soumission : {$noms}. L'écart doit être résolu par l'administration académique avant approbation ou publication."]]);
        }
    }

    /**
     * Résolution explicite d'un écart d'effectif (D-GOV-03) : « retirer » ôte la saisie de la feuille ; « confirmer »
     * accepte le nouveau contexte, seulement si l'étudiant suit toujours le programme de la matière (changement de
     * classe interne au programme). Une feuille approuvée repasse en revue : elle doit être approuvée de nouveau.
     *
     * @throws ValidationException
     */
    public function resoudreEcart(FeuilleNotes $feuille, int $etudiantId, string $decision, string $motif): FeuilleNotes
    {
        $motif = trim($motif);

        if ($motif === '') {
            throw ValidationException::withMessages(['motif_ecart' => ['Le motif de la résolution est obligatoire.']]);
        }

        if (! in_array($decision, ['retirer', 'confirmer'], true)) {
            throw ValidationException::withMessages(['decision_ecart' => ['Décision invalide.']]);
        }

        return DB::transaction(function () use ($feuille, $etudiantId, $decision, $motif): FeuilleNotes {
            $verrouillee = $this->chargerVerrouillee($feuille);

            if (! in_array($verrouillee->statut, [StatutFeuille::Soumise, StatutFeuille::EnRevue, StatutFeuille::Approuvee], true)) {
                throw ValidationException::withMessages(['statut' => ['Un écart ne se résout que sur une feuille soumise, en revue ou approuvée.']]);
            }

            $ecart = $this->ecarts($verrouillee)->first(fn (array $e) => $e['saisie']->etudiant_id === $etudiantId);

            if ($ecart === null) {
                throw ValidationException::withMessages(['decision_ecart' => ['Aucun écart pour cet étudiant.']]);
            }

            $saisie = $ecart['saisie'];

            if ($decision === 'confirmer') {
                $programmeActuel = Classe::query()->whereKey($ecart['apres']['classe_id'])->value('programme_id');

                if ($programmeActuel === null || $programmeActuel !== $verrouillee->programmeMatiere->unite->programme_id) {
                    throw ValidationException::withMessages(['decision_ecart' => ['L\'étudiant ne suit plus le programme de cette matière : sa note ne peut pas être publiée sur cette feuille. Retirez la saisie.']]);
                }

                $saisie->classe_id_soumission = $ecart['apres']['classe_id'];
                $saisie->inscription_id_soumission = $ecart['apres']['inscription_id'];
                $saisie->save();
            } else {
                $saisie->delete();
            }

            $this->journal->enregistrer('feuille.ecart_resolu', $verrouillee, [
                'etudiant_id' => $etudiantId, 'decision' => $decision, 'motif' => $motif,
                'avant' => $ecart['avant'], 'apres' => $ecart['apres'],
                'saisie' => ['statut' => $saisie->statut->value, 'valeur' => $saisie->valeur],
            ]);

            if ($verrouillee->statut === StatutFeuille::Approuvee) {
                $verrouillee->statut = StatutFeuille::EnRevue;
                $verrouillee->approuvee_par = null;
                $verrouillee->approuvee_le = null;
                $verrouillee->save();
                $this->journal->enregistrer('feuille.statut', $verrouillee, ['de' => 'approuvee', 'vers' => 'en_revue', 'motif' => 'Écart d\'effectif résolu : nouvelle approbation requise.']);
            }

            return $verrouillee;
        });
    }

    /**
     * @throws ValidationException
     */
    private function exigerEffectifCoherent(FeuilleNotes $feuille): void
    {
        $hors = $this->horsEffectif($feuille);

        if ($hors->isNotEmpty()) {
            $noms = $hors->map(fn (SaisieNote $s) => $s->etudiant->prenom.' '.$s->etudiant->nom)->implode(', ');

            throw ValidationException::withMessages(['statut' => ["Saisie(s) d'étudiant(s) qui ne suivent plus ce programme : {$noms}. Retirez-les de la feuille (renvoi à l'enseignant si nécessaire)."]]);
        }
    }

    /**
     * @return array{etudiants: int, notes: int, absents: int, dispenses: int, manquantes: int}
     */
    public function decompte(FeuilleNotes $feuille): array
    {
        $ids = $this->etudiants($feuille)->pluck('id');
        $parStatut = SaisieNote::query()->where('feuille_notes_id', $feuille->id)->whereIn('etudiant_id', $ids)
            ->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut');

        $notes = (int) ($parStatut['note'] ?? 0);
        $absents = (int) ($parStatut['absent'] ?? 0);
        $dispenses = (int) ($parStatut['dispense'] ?? 0);

        return [
            'etudiants' => $ids->count(),
            'notes' => $notes,
            'absents' => $absents,
            'dispenses' => $dispenses,
            'manquantes' => $ids->count() - $notes - $absents - $dispenses,
        ];
    }

    /**
     * @throws ValidationException
     */
    public function soumettre(FeuilleNotes $feuille): FeuilleNotes
    {
        return $this->transition($feuille, StatutFeuille::Soumise, function (FeuilleNotes $f): array {
            $decompte = $this->decompte($f);

            if ($decompte['etudiants'] === 0) {
                throw ValidationException::withMessages(['statut' => ['Aucun étudiant ne suit cette matière : rien à soumettre.']]);
            }

            $this->exigerEffectifCoherent($f);

            if ($decompte['manquantes'] > 0) {
                throw ValidationException::withMessages(['statut' => ["{$decompte['manquantes']} étudiant(s) sans saisie : saisissez une note, « absent » ou « dispensé » pour chacun."]]);
            }

            // Aucune pondération n'est supposée : la configuration d'évaluation doit être vérifiée (total 100).
            if (! $this->regles->estCalculable($f->programmeMatiere)) {
                throw ValidationException::withMessages(['statut' => ['La configuration d\'évaluation de cette matière n\'est pas vérifiée (pondérations totalisant 100) : demandez à l\'administration de la compléter avant de soumettre.']]);
            }

            $f->soumise_par = Auth::user()?->id;
            $f->soumise_le = now();
            $f->motif_renvoi = null;

            // D-GOV-03 : instantané de l'effectif (classe et inscription active de chaque étudiant noté).
            DB::statement(
                'UPDATE saisies_notes s SET classe_id_soumission = e.classe_id,
                    inscription_id_soumission = (SELECT i.id FROM inscriptions i WHERE i.etudiant_id = e.id AND i.statut = ? ORDER BY i.id DESC LIMIT 1)
                 FROM etudiants e WHERE e.id = s.etudiant_id AND s.feuille_notes_id = ?',
                [StatutInscription::Active->value, $f->id],
            );

            return $decompte;
        });
    }

    public function prendreEnRevue(FeuilleNotes $feuille): FeuilleNotes
    {
        return $this->transition($feuille, StatutFeuille::EnRevue, function (FeuilleNotes $f): array {
            // Approuvée → en revue est réservé à la résolution d'un écart (resoudreEcart).
            $this->exigerStatut($f, StatutFeuille::Soumise, 'Seule une feuille soumise peut être prise en revue.');
            $f->revue_par = Auth::user()?->id;

            return [];
        });
    }

    /**
     * @throws ValidationException
     */
    public function renvoyer(FeuilleNotes $feuille, string $motif): FeuilleNotes
    {
        $motif = trim($motif);

        if ($motif === '') {
            throw ValidationException::withMessages(['motif' => ['Le motif du renvoi est obligatoire.']]);
        }

        return $this->transition($feuille, StatutFeuille::Brouillon, function (FeuilleNotes $f) use ($motif): array {
            $f->motif_renvoi = $motif;

            return ['motif' => $motif];
        });
    }

    /**
     * @throws ValidationException
     */
    public function approuver(FeuilleNotes $feuille): FeuilleNotes
    {
        return $this->transition($feuille, StatutFeuille::Approuvee, function (FeuilleNotes $f): array {
            if ($f->soumise_par !== null && $f->soumise_par === Auth::user()?->id) {
                throw ValidationException::withMessages(['statut' => ['L\'auteur de la soumission ne peut pas l\'approuver lui-même.']]);
            }

            $this->exigerSansEcart($f);

            $f->approuvee_par = Auth::user()?->id;
            $f->approuvee_le = now();

            return [];
        });
    }

    /**
     * Écrit les notes officielles (une par saisie « note ») ; tout ou rien. Absents et dispensés ne produisent
     * aucune note : leur effet sur une moyenne n'est défini par aucune règle institutionnelle connue.
     *
     * @throws ValidationException
     */
    public function publier(FeuilleNotes $feuille): FeuilleNotes
    {
        return $this->transition($feuille, StatutFeuille::Publiee, function (FeuilleNotes $f): array {
            $this->exigerSansEcart($f);

            $saisies = $f->saisies()->with('etudiant')->where('statut', StatutSaisie::Note->value)->get();

            foreach ($saisies as $saisie) {
                try {
                    $this->notes->enregistrer($saisie->etudiant, $f->programmeMatiere, (string) $saisie->valeur, $f->type, $f);
                } catch (ValidationException $e) {
                    $nom = $saisie->etudiant->prenom.' '.$saisie->etudiant->nom;
                    throw ValidationException::withMessages(['statut' => ["Publication impossible pour {$nom} : ".collect($e->errors())->flatten()->first()]]);
                }
            }

            $f->publiee_par = Auth::user()?->id;
            $f->publiee_le = now();

            return ['notes_officielles' => $saisies->count()];
        });
    }

    public function verrouiller(FeuilleNotes $feuille): FeuilleNotes
    {
        return $this->transition($feuille, StatutFeuille::Verrouillee, function (FeuilleNotes $f): array {
            $f->verrouillee_par = Auth::user()?->id;
            $f->verrouillee_le = now();

            return [];
        });
    }

    /**
     * @throws ValidationException
     */
    public function supprimer(FeuilleNotes $feuille): void
    {
        DB::transaction(function () use ($feuille): void {
            $verrouillee = $this->chargerVerrouillee($feuille);
            $this->exigerStatut($verrouillee, StatutFeuille::Brouillon, 'Seule une feuille en brouillon peut être supprimée.');

            if ($verrouillee->soumise_le !== null) {
                throw ValidationException::withMessages(['statut' => ['Une feuille déjà soumise une fois est conservée pour son historique.']]);
            }

            $this->journal->enregistrer('feuille.supprimee', $verrouillee, ['libelle' => $verrouillee->libelle]);
            $verrouillee->delete();
        });
    }

    /**
     * Saisies officielles d'un étudiant : uniquement celles des feuilles publiées ou verrouillées.
     *
     * @return Collection<int, SaisieNote>
     */
    public function publieesPour(Etudiant $etudiant): Collection
    {
        return SaisieNote::query()
            ->where('etudiant_id', $etudiant->id)
            ->whereHas('feuille', fn (Builder $q) => $q->whereIn('statut', [StatutFeuille::Publiee->value, StatutFeuille::Verrouillee->value]))
            ->with([
                'feuille.programmeMatiere.matiere:id,intitule',
                'feuille.programmeMatiere.regles.composante',
                'feuille.programmeMatiere.unite.programme.anneeUniversitaire',
            ])
            ->get();
    }

    /**
     * Feuilles visibles par un compte : toutes (notes.voir), celles des programmes coordonnés, celles des
     * matières où l'enseignant a (ou a eu) une affectation.
     *
     * @return Builder<FeuilleNotes>
     */
    public function visiblesPour(User $user): Builder
    {
        $requete = FeuilleNotes::query();

        // Mêmes règles que FeuilleNotesPolicy::view (D-GOV-02).
        if ($user->aPermission(Permission::NotesValider)) {
            return $requete;
        }

        $coordonnes = $user->aPermission(Permission::ProgrammesCoordonner) ? $user->programmesCoordonnes()->pluck('programmes.id')->all() : [];
        $enseignees = $this->matieresEnseignees($user, actuellement: false);
        $officielles = $user->aPermission(Permission::NotesVoir);

        return $requete->where(fn (Builder $q) => $q
            ->whereIn('programme_matiere_id', $enseignees)
            ->orWhereHas('programmeMatiere.unite', fn (Builder $u) => $u->whereIn('programme_id', $coordonnes))
            ->when($officielles, fn (Builder $q) => $q->orWhereIn('statut', [StatutFeuille::Publiee->value, StatutFeuille::Verrouillee->value])));
    }

    /**
     * @return list<int>
     */
    public function matieresEnseignees(User $user, bool $actuellement = true): array
    {
        $enseignant = $user->aPermission(Permission::NotesSaisirSiennes) ? $user->enseignant : null;

        if ($enseignant === null || ! $enseignant->actif) {
            return [];
        }

        $aujourdhui = today()->toDateString();

        return array_values(AffectationEnseignant::query()->where('enseignant_id', $enseignant->id)
            ->whereDate('date_debut', '<=', $aujourdhui)
            ->when($actuellement, fn ($q) => $q->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $aujourdhui)))
            ->distinct()->pluck('programme_matiere_id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * @param  Closure(FeuilleNotes): array<string, mixed>  $appliquer  modifie la feuille verrouillée et renvoie les détails du journal
     *
     * @throws ValidationException
     */
    private function transition(FeuilleNotes $feuille, StatutFeuille $cible, Closure $appliquer): FeuilleNotes
    {
        return DB::transaction(function () use ($feuille, $cible, $appliquer): FeuilleNotes {
            $verrouillee = $this->chargerVerrouillee($feuille);
            $depuis = $verrouillee->statut;

            if (! $depuis->peutAller($cible)) {
                throw ValidationException::withMessages(['statut' => ["Transition impossible : « {$depuis->libelle()} » → « {$cible->libelle()} »."]]);
            }

            $details = $appliquer($verrouillee);
            $verrouillee->statut = $cible;
            $verrouillee->save();
            $this->journal->enregistrer('feuille.statut', $verrouillee, ['de' => $depuis->value, 'vers' => $cible->value] + $details);

            return $verrouillee;
        });
    }

    private function chargerVerrouillee(FeuilleNotes $feuille): FeuilleNotes
    {
        return FeuilleNotes::query()->with('programmeMatiere.unite.programme')->whereKey($feuille->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws ValidationException
     */
    private function exigerStatut(FeuilleNotes $feuille, StatutFeuille $attendu, string $message): void
    {
        if ($feuille->statut !== $attendu) {
            throw ValidationException::withMessages(['statut' => [$message]]);
        }
    }
}
