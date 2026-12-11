<?php

namespace App\Services;

use App\Enums\StatutSessionControle;
use App\Models\Etudiant;
use App\Models\InscriptionControle;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\RegleAcademique;
use App\Models\ResultatAcademique;
use App\Models\SessionControle;
use App\Support\NoeudResultat;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Résultats officiels : aperçu (jamais enregistré), figeage avec la version de règles EN VIGUEUR, recalcul explicite
 * et journalisé. Un résultat figé n'est jamais modifié ni recalculé silencieusement : une correction de note
 * approuvée le signale « à recalculer », et seul un recalcul explicite (même version de règles) le remplace,
 * l'ancien restant conservé.
 */
class ResultatsAcademiquesService
{
    public function __construct(
        private readonly MoteurResultatsService $moteur,
        private readonly RegleAcademiqueService $regles,
        private readonly JournalAuditService $journal,
    ) {}

    /**
     * Cohorte d'un programme : étudiants dont la classe actuelle suit ce programme (règle de contexte D08, en attente).
     *
     * @return Collection<int, Etudiant>
     */
    public function cohorte(Programme $programme): Collection
    {
        return $this->requeteCohorte($programme, 'principale', '')->get();
    }

    /**
     * Étudiants concernés par la session de contrôle d'une période : inscrits (inscription active) à une épreuve
     * de la session du semestre (ou de n'importe quel semestre pour l'année).
     *
     * @return Collection<int, Etudiant>
     */
    public function cohorteControle(Programme $programme, string $periode): Collection
    {
        return $this->requeteCohorte($programme, 'controle', $periode)->get();
    }

    /**
     * @return Builder<Etudiant>
     */
    private function requeteCohorte(Programme $programme, string $session, string $periode): Builder
    {
        $requete = $session === 'controle'
            ? Etudiant::query()->whereIn('id', InscriptionControle::query()->where('statut', InscriptionControle::INSCRITE)
                ->whereHas('session', fn ($q) => $q->where('programme_id', $programme->id)->when($periode !== 'ANNEE', fn ($q) => $q->where('semestre', (int) substr($periode, 1))))
                ->select('etudiant_id'))
            : Etudiant::query()->whereHas('classe', fn ($q) => $q->where('programme_id', $programme->id));

        return $requete->orderBy('nom')->orderBy('prenom')->orderBy('id');
    }

    /**
     * Calcul à la volée, sans écriture (simulation possible avec un brouillon de règles).
     *
     * @return list<array{etudiant: Etudiant, resultat: NoeudResultat}>
     */
    public function apercu(Programme $programme, string $periode, RegleAcademique $version, string $session = 'principale'): array
    {
        $lignes = [];

        foreach ($session === 'controle' ? $this->cohorteControle($programme, $periode) : $this->cohorte($programme) as $etudiant) {
            $lignes[] = ['etudiant' => $etudiant, 'resultat' => $this->moteur->calculer($etudiant, $programme, $periode, $version, $session)];
        }

        return $lignes;
    }

    /**
     * Aperçu paginé : le moteur ne calcule que les étudiants de la page demandée (page courante de la requête).
     *
     * @return LengthAwarePaginator<int, array{etudiant: Etudiant, resultat: NoeudResultat}>
     */
    public function apercuPagine(Programme $programme, string $periode, RegleAcademique $version, string $session = 'principale', int $parPage = 25): LengthAwarePaginator
    {
        $page = $this->requeteCohorte($programme, $session, $periode)->paginate($parPage);
        $lignes = [];

        foreach ($page->items() as $etudiant) {
            $lignes[] = ['etudiant' => $etudiant, 'resultat' => $this->moteur->calculer($etudiant, $programme, $periode, $version, $session)];
        }

        return new Paginator($lignes, $page->total(), $page->perPage(), $page->currentPage(), ['path' => $page->path(), 'pageName' => $page->getPageName()]);
    }

    /**
     * Fige les résultats de la cohorte avec la version en vigueur. Idempotent : un étudiant qui a déjà un résultat
     * actif pour cette période n'est pas refigé (le recalcul est une opération distincte).
     *
     * @return int nombre de résultats figés
     *
     * @throws ValidationException
     */
    public function figer(Programme $programme, string $periode, string $session = 'principale'): int
    {
        if (! in_array($session, ['principale', 'controle'], true)) {
            throw ValidationException::withMessages(['session' => ['Session invalide.']]);
        }

        $version = $this->regles->enVigueur($programme)
            ?? throw ValidationException::withMessages(['periode' => ['Aucune version de règles approuvée pour l\'année de ce programme : rien ne peut être figé.']]);

        if (! in_array($periode, $this->moteur->periodes($programme), true)) {
            throw ValidationException::withMessages(['periode' => ['Période invalide pour ce programme.']]);
        }

        if ($session === 'controle') {
            $this->exigerControleClos($programme, $periode, $version);
        }

        return DB::transaction(function () use ($programme, $periode, $version, $session): int {
            // Sérialise figeages et recalculs d'un même programme.
            Programme::query()->whereKey($programme->id)->lockForUpdate()->first();
            $dejaFiges = ResultatAcademique::query()->where('programme_id', $programme->id)->where('periode', $periode)->where('session', $session)->where('actif', true)->pluck('etudiant_id')->all();
            $nombre = 0;

            foreach ($session === 'controle' ? $this->cohorteControle($programme, $periode) : $this->cohorte($programme) as $etudiant) {
                if (in_array($etudiant->id, $dejaFiges, true)) {
                    continue;
                }

                $this->enregistrer($etudiant, $programme, $periode, $version, $this->moteur->calculer($etudiant, $programme, $periode, $version, $session), null, $session);
                $nombre++;
            }

            $this->journal->enregistrer('resultats.figes', $programme, ['periode' => $periode, 'session' => $session, 'regle_academique_id' => $version->id, 'version' => $version->version, 'nombre' => $nombre]);

            return $nombre;
        });
    }

    /**
     * Recalcul explicite d'un résultat figé, avec la MÊME version de règles (reproductibilité) ; l'ancien résultat est
     * désactivé et conservé, la différence est journalisée.
     *
     * @throws ValidationException
     */
    public function recalculer(ResultatAcademique $resultat, string $motif): ResultatAcademique
    {
        $motif = trim($motif);

        if ($motif === '') {
            throw ValidationException::withMessages(['motif_recalcul' => ['Le motif du recalcul est obligatoire.']]);
        }

        return DB::transaction(function () use ($resultat, $motif): ResultatAcademique {
            Programme::query()->whereKey($resultat->programme_id)->lockForUpdate()->first();
            $ancien = ResultatAcademique::query()->with(['etudiant', 'programme', 'regleAcademique'])->whereKey($resultat->id)->lockForUpdate()->firstOrFail();

            if (! $ancien->actif) {
                throw ValidationException::withMessages(['motif_recalcul' => ['Ce résultat a déjà été remplacé.']]);
            }

            $noeud = $this->moteur->calculer($ancien->etudiant, $ancien->programme, $ancien->periode, $ancien->regleAcademique, $ancien->session);
            $ancien->actif = false;
            $ancien->save();
            $nouveau = $this->enregistrer($ancien->etudiant, $ancien->programme, $ancien->periode, $ancien->regleAcademique, $noeud, $ancien->id, $ancien->session);

            $this->journal->enregistrer('resultat.recalcule', $nouveau, [
                'motif' => $motif, 'remplace' => $ancien->id,
                'avant' => ['moyenne' => $ancien->moyenne, 'statut' => $ancien->statut_calcul, 'decision' => $ancien->decision],
                'apres' => ['moyenne' => $nouveau->moyenne, 'statut' => $nouveau->statut_calcul, 'decision' => $nouveau->decision],
            ]);

            return $nouveau;
        });
    }

    /**
     * Après une correction de note approuvée : les résultats figés concernés sont signalés, jamais modifiés.
     */
    public function signalerCorrection(int $etudiantId, ProgrammeMatiere $programmeMatiere, string $motif): int
    {
        return $this->signaler($etudiantId, (int) $programmeMatiere->unite()->value('programme_id'), $motif);
    }

    /**
     * Signale « à recalculer » les résultats figés actifs d'un étudiant dans un programme (correction, capitalisation,
     * choix d'option annulé…) : jamais de modification silencieuse, le recalcul reste explicite.
     */
    public function signaler(int $etudiantId, int $programmeId, string $motif): int
    {
        $resultats = ResultatAcademique::query()->where('etudiant_id', $etudiantId)->where('programme_id', $programmeId)
            ->where('actif', true)->lockForUpdate()->get();

        foreach ($resultats as $resultat) {
            $resultat->a_recalculer = true;
            $resultat->motif_recalcul = $motif;
            $resultat->save();
            $this->journal->enregistrer('resultat.a_recalculer', $resultat, ['motif' => $motif]);
        }

        return $resultats->count();
    }

    /**
     * Résultats officiels visibles par l'étudiant : uniquement les résultats figés actifs.
     *
     * @return Collection<int, ResultatAcademique>
     */
    public function officielsPour(Etudiant $etudiant): Collection
    {
        return ResultatAcademique::query()->where('etudiant_id', $etudiant->id)->where('actif', true)
            ->with(['programme.anneeUniversitaire', 'programme.specialite', 'regleAcademique:id,version,libelle'])
            ->orderBy('programme_id')->orderBy('periode')->orderBy('session')->get();
    }

    /**
     * Résultat officiel de référence d'une période : celui de la session de contrôle s'il existe, sinon la principale.
     */
    public function officiel(Etudiant $etudiant, Programme $programme, string $periode): ?ResultatAcademique
    {
        return ResultatAcademique::query()->where('etudiant_id', $etudiant->id)->where('programme_id', $programme->id)
            ->where('periode', $periode)->where('actif', true)->orderByRaw("session = 'controle' DESC")->first();
    }

    /**
     * Le contrôle d'une période ne se fige qu'après clôture de ses sessions, calculées avec la version en vigueur.
     *
     * @throws ValidationException
     */
    private function exigerControleClos(Programme $programme, string $periode, RegleAcademique $version): void
    {
        $sessions = SessionControle::query()->where('programme_id', $programme->id)
            ->when($periode !== 'ANNEE', fn ($q) => $q->where('semestre', (int) substr($periode, 1)))->get();

        if ($sessions->isEmpty() || $sessions->contains(fn (SessionControle $s) => $s->statut !== StatutSessionControle::Cloturee)) {
            throw ValidationException::withMessages(['periode' => ['Les résultats de contrôle ne se figent qu\'après la clôture de la (des) session(s) de contrôle concernée(s).']]);
        }

        if ($sessions->contains(fn (SessionControle $s) => $s->regle_academique_id !== $version->id)) {
            throw ValidationException::withMessages(['periode' => ['La version de règles en vigueur n\'est plus celle de la session de contrôle : décision administrative requise.']]);
        }
    }

    private function enregistrer(Etudiant $etudiant, Programme $programme, string $periode, RegleAcademique $version, NoeudResultat $noeud, ?int $remplace, string $session = 'principale'): ResultatAcademique
    {
        $resultat = new ResultatAcademique;
        $resultat->forceFill([
            'etudiant_id' => $etudiant->id,
            'programme_id' => $programme->id,
            'periode' => $periode,
            'session' => $session,
            'regle_academique_id' => $version->id,
            'statut_calcul' => $noeud->statut,
            'decision' => $noeud->decision,
            'moyenne_exacte' => $noeud->moyenne === null ? null : (string) $noeud->moyenne,
            'moyenne' => $noeud->publiee,
            'detail' => [
                'regles' => ['id' => $version->id, 'version' => $version->version, 'libelle' => $version->libelle, 'parametres' => $version->parametres],
                'calcule_le' => now()->toIso8601String(),
                'arbre' => $noeud->toArray(),
            ],
            'actif' => true,
            'a_recalculer' => false,
            'remplace_id' => $remplace,
            'figee_par' => Auth::user()?->id,
            'figee_le' => now(),
        ])->save();

        return $resultat;
    }
}
