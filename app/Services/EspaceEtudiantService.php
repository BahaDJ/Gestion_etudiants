<?php

namespace App\Services;

use App\Enums\StatutChoixOption;
use App\Enums\StatutSessionControle;
use App\Models\ChoixOption;
use App\Models\DecisionProgression;
use App\Models\Etudiant;
use App\Models\GroupeOption;
use App\Models\InscriptionControle;
use App\Models\ResultatAcademique;
use App\Models\SaisieNote;
use App\Models\SessionControle;
use Illuminate\Support\Collection;

/**
 * Espace étudiant : synthèse en lecture seule de SA fiche (toujours déduite du compte par l'appelant), à partir des
 * seules sources officielles : résultats figés (jamais un aperçu), notes de feuilles publiées ou verrouillées,
 * décision de progression confirmée. Aucune moyenne n'est calculée ici.
 */
class EspaceEtudiantService
{
    public function __construct(
        private readonly ResultatsAcademiquesService $resultats,
        private readonly FeuilleNotesService $feuilles,
        private readonly EligibiliteControleService $eligibilite,
    ) {}

    /**
     * Résultats officiels de référence par programme et période : contrôle prioritaire sur la session principale
     * (la principale reste visible dans Mes notes).
     *
     * @return Collection<int, ResultatAcademique>
     */
    public function resultatsDeReference(Etudiant $etudiant): Collection
    {
        return $this->resultats->officielsPour($etudiant)
            ->sortBy(fn (ResultatAcademique $r) => $r->session === 'controle' ? 0 : 1)
            ->unique(fn (ResultatAcademique $r) => $r->programme_id.'-'.$r->periode)
            ->sortBy(fn (ResultatAcademique $r) => [$r->programme_id, $r->periode === 'ANNEE' ? 'Z' : $r->periode])
            ->values()->toBase();
    }

    /**
     * Actions attendues de l'étudiant, à partir de données réelles : inscription au contrôle possible (éligible, période
     * ouverte, pas encore inscrit) et choix d'options incomplets dans une période ouverte.
     *
     * @return list<array{libelle: string, aide: string, href: string}>
     */
    public function actionsAttendues(Etudiant $etudiant): array
    {
        $programmeId = $etudiant->classe->programme_id;
        $actions = [];

        if ($programmeId === null) {
            return [];
        }

        $sessions = SessionControle::query()->with('regleAcademique')->where('programme_id', $programmeId)
            ->where('statut', StatutSessionControle::Inscriptions->value)->get();

        foreach ($sessions->filter(fn (SessionControle $s) => $s->periodeInscriptionOuverte()) as $session) {
            $inscrits = InscriptionControle::query()->where('session_controle_id', $session->id)->where('etudiant_id', $etudiant->id)
                ->where('statut', InscriptionControle::INSCRITE)->pluck('programme_matiere_id')->all();
            $ouverts = collect($this->eligibilite->evaluer($session, $etudiant)['matieres'])
                ->filter(fn (array $m) => $m['statut'] === EligibiliteControleService::ELIGIBLE && ! in_array($m['programme_matiere_id'], $inscrits, true));

            if ($ouverts->isNotEmpty()) {
                $actions[] = ['libelle' => "Inscription au contrôle : {$session->libelle}", 'aide' => $ouverts->count()." élément(s) éligible(s), inscriptions jusqu'au {$session->inscriptions_fin->format('d/m/Y')}.", 'href' => route('mon-parcours').'#controle'];
            }
        }

        foreach (GroupeOption::query()->where('programme_id', $programmeId)->where('statut', 'ouvert')->get() as $groupe) {
            $actifs = ChoixOption::query()->where('groupe_option_id', $groupe->id)->where('etudiant_id', $etudiant->id)->whereIn('statut', StatutChoixOption::actifs())->count();

            if ($groupe->periodeOuverte() && $actifs < $groupe->nombre_choix) {
                $actions[] = ['libelle' => "Choix d'options : {$groupe->libelle}", 'aide' => "{$actifs} choix sur {$groupe->nombre_choix}".($groupe->choix_fin ? ", jusqu'au {$groupe->choix_fin->format('d/m/Y H:i')}" : '').'.', 'href' => route('mon-parcours').'#options'];
            }
        }

        return $actions;
    }

    public function decision(Etudiant $etudiant): ?DecisionProgression
    {
        return DecisionProgression::query()->where('etudiant_id', $etudiant->id)->where('actif', true)->latest('id')->first();
    }

    /**
     * Dernières notes publiées (feuilles publiées ou verrouillées uniquement).
     *
     * @return Collection<int, SaisieNote>
     */
    public function dernieresNotes(Etudiant $etudiant, int $nombre = 5): Collection
    {
        return $this->feuilles->publieesPour($etudiant)->sortByDesc(fn ($s) => $s->feuille->publiee_le)->take($nombre)->values();
    }
}
