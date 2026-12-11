<?php

use App\Http\Requests\StoreNoteRequest;
use App\Http\Requests\UpdateNoteRequest;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\ProgrammeMatiere;
use App\Services\EtudiantService;
use App\Services\NoteService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Formulaire de saisie / modification d'une note et confirmation de suppression, partagés par la page
 * « Notes » et le profil d'un étudiant. Pilotés par les événements « note-formulaire » et
 * « note-suppression » ; émet « note-enregistree » après chaque modification.
 */
new class extends Component {
    private const ETUDIANTS_PROPOSES = 50;

    public ?int $noteId = null;
    public string $etudiant_id = '';

    /** Recherche serveur qui restreint la liste des étudiants proposés (aucune limite sur l'effectif total). */
    public string $rechercheEtudiant = '';
    public string $programme_matiere_id = '';
    public string $matiere_id = '';
    public string $type = 'DS';
    public string $valeur = '';

    public ?int $suppressionId = null;

    #[On('note-formulaire')]
    public function ouvrir(?int $noteId = null, ?int $etudiantId = null): void
    {
        $this->resetValidation();
        $this->reset('noteId', 'etudiant_id', 'rechercheEtudiant', 'programme_matiere_id', 'matiere_id', 'valeur');
        $this->type = 'DS';

        if ($noteId !== null) {
            $note = Note::query()->findOrFail($noteId);
            Gate::authorize('update', $note);

            $this->noteId = $note->id;
            $this->etudiant_id = (string) $note->etudiant_id;
            $this->programme_matiere_id = $note->programme_matiere_id === null ? '' : (string) $note->programme_matiere_id;
            $this->matiere_id = $note->programme_matiere_id === null ? (string) $note->matiere_id : '';
            $this->type = $note->type->value;
            $this->valeur = rtrim(rtrim((string) $note->valeur, '0'), '.');
        } else {
            Gate::authorize('create', Note::class);

            $this->etudiant_id = $etudiantId === null ? '' : (string) $etudiantId;
        }

        Flux::modal('note-form')->show();
    }

    public function updatedEtudiantId(): void
    {
        $this->reset('programme_matiere_id', 'matiere_id');
    }

    public function updatedValeur(): void
    {
        $this->resetErrorBag('valeur');

        $requete = ReglesFormulaire::pour(StoreNoteRequest::class);

        $this->validateOnly(
            'valeur',
            ReglesFormulaire::regles($requete, ['valeur']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );
    }

    /**
     * Étudiants proposés : les premiers résultats de la recherche (même recherche que la page Étudiants),
     * plus l'étudiant déjà choisi s'il n'en fait pas partie.
     *
     * @return Collection<int, Etudiant>
     */
    #[Computed]
    public function etudiants(): Collection
    {
        $requete = Etudiant::query()->orderBy('nom')->orderBy('prenom')->limit(self::ETUDIANTS_PROPOSES);

        if (trim($this->rechercheEtudiant) !== '') {
            app(EtudiantService::class)->appliquerRecherche($requete, $this->rechercheEtudiant);
        }

        $etudiants = $requete->get(['id', 'nom', 'prenom', 'classe_id']);
        $choisi = $this->etudiant_id === '' ? null : Etudiant::query()->find((int) $this->etudiant_id, ['id', 'nom', 'prenom', 'classe_id']);

        return $choisi === null || $etudiants->contains('id', $choisi->id) ? $etudiants : $etudiants->prepend($choisi);
    }

    #[Computed]
    public function noteEnEdition(): ?Note
    {
        return $this->noteId === null ? null : Note::query()->with(['etudiant', 'matiere'])->find($this->noteId);
    }

    /**
     * Matières proposées pour l'étudiant choisi : celles du programme de sa classe (chemin de référence),
     * ou, si sa classe n'a pas de programme, les matières actives (chemin historique).
     *
     * @return array{mode: string, options: Collection, programme_valide: bool}|null
     */
    #[Computed]
    public function contexte(): ?array
    {
        $etudiant = $this->etudiant_id === '' ? null : Etudiant::query()->with('classe.programme')->find((int) $this->etudiant_id);

        if ($etudiant === null) {
            return null;
        }

        $programme = $etudiant->classe?->programme;

        if ($programme === null) {
            return [
                'mode' => 'historique',
                'programme_valide' => true,
                'options' => Matiere::query()->where('actif', true)->orderBy('intitule')->get(['id', 'intitule'])
                    ->map(fn (Matiere $matiere): array => ['id' => $matiere->id, 'libelle' => $matiere->intitule]),
            ];
        }

        return [
            'mode' => 'programme',
            'programme_valide' => $programme->estValide(),
            'options' => ProgrammeMatiere::query()
                ->whereHas('unite', fn ($requete) => $requete->where('programme_id', $programme->id))
                ->with(['matiere:id,intitule', 'unite:id,code,semestre'])
                ->orderBy('unite_enseignement_id')
                ->orderBy('ordre')
                ->get()
                ->map(fn (ProgrammeMatiere $pm): array => [
                    'id' => $pm->id,
                    'libelle' => 'S'.$pm->unite->semestre.' · '.$pm->unite->code.' · '.$pm->matiere->intitule,
                ]),
        ];
    }

    public function enregistrer(): void
    {
        if ($this->noteId === null) {
            Gate::authorize('create', Note::class);
            $requete = ReglesFormulaire::pour(StoreNoteRequest::class);
            $regles = ReglesFormulaire::regles($requete, ['etudiant_id', 'programme_matiere_id', 'matiere_id', 'type', 'valeur']);
        } else {
            $note = Note::query()->findOrFail($this->noteId);
            Gate::authorize('update', $note);
            $requete = ReglesFormulaire::pour(UpdateNoteRequest::class, ['note' => $note], 'PUT');
            $regles = ReglesFormulaire::regles($requete, ['type', 'valeur']);
        }

        $this->type = mb_strtoupper(trim($this->type));

        $this->validate($regles, ReglesFormulaire::messages($requete), ReglesFormulaire::attributs());

        $service = app(NoteService::class);

        if ($this->noteId === null) {
            $service->creer([
                'etudiant_id' => $this->etudiant_id,
                'programme_matiere_id' => $this->programme_matiere_id === '' ? null : $this->programme_matiere_id,
                'matiere_id' => $this->matiere_id === '' ? null : $this->matiere_id,
                'type' => $this->type,
                'valeur' => $this->valeur,
            ]);
            $message = 'Note enregistrée.';
        } else {
            $service->modifier($note, ['type' => $this->type, 'valeur' => $this->valeur]);
            $message = 'Note modifiée.';
        }

        Flux::modal('note-form')->close();
        Flux::toast(variant: 'success', text: $message);
        $this->dispatch('note-enregistree');
    }

    #[On('note-suppression')]
    public function demanderSuppression(int $noteId): void
    {
        Gate::authorize('delete', Note::query()->findOrFail($noteId));

        $this->suppressionId = $noteId;
        Flux::modal('note-suppression')->show();
    }

    #[Computed]
    public function noteASupprimer(): ?Note
    {
        return $this->suppressionId === null ? null : Note::query()->with(['etudiant', 'matiere'])->find($this->suppressionId);
    }

    public function supprimer(): void
    {
        $note = Note::query()->find($this->suppressionId);
        $this->suppressionId = null;
        Flux::modal('note-suppression')->close();

        if ($note === null) {
            Flux::toast(variant: 'warning', text: 'Cette note a déjà été supprimée.');
        } else {
            Gate::authorize('delete', $note);
            app(NoteService::class)->supprimer($note);
            Flux::toast(variant: 'success', text: 'Note supprimée.');
        }

        $this->dispatch('note-enregistree');
    }
}; ?>

<div>
    <flux:modal name="note-form" class="w-full md:w-lg">
        <form wire:submit="enregistrer" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $noteId === null ? 'Saisir une note' : 'Modifier la note' }}</flux:heading>
                <flux:subheading>La note est comprise entre 0 et 20 (deux décimales au plus).</flux:subheading>
            </div>

            @if ($noteId === null)
                <flux:input
                    wire:model.live.debounce.300ms="rechercheEtudiant"
                    icon="magnifying-glass"
                    label="Rechercher un étudiant"
                    placeholder="Nom, prénom, e-mail ou classe"
                    :description="$this->etudiants->count() >= 50 ? 'Seuls les 50 premiers résultats sont proposés : affinez la recherche.' : null"
                    autocomplete="off"
                    clearable
                />

                <flux:select wire:model.live="etudiant_id" label="Étudiant" required>
                    <flux:select.option value="">Choisir un étudiant</flux:select.option>
                    @foreach ($this->etudiants as $etudiant)
                        <flux:select.option :value="$etudiant->id" wire:key="note-etudiant-{{ $etudiant->id }}">{{ $etudiant->nom }} {{ $etudiant->prenom }}</flux:select.option>
                    @endforeach
                </flux:select>

                @php($contexte = $this->contexte)

                @if ($contexte === null)
                    <flux:text class="text-sm">Choisissez un étudiant pour afficher les matières de sa classe.</flux:text>
                @elseif ($contexte['mode'] === 'programme' && ! $contexte['programme_valide'])
                    <flux:callout icon="exclamation-triangle" variant="warning">
                        <flux:callout.text>Le programme de la classe de cet étudiant n'est pas validé : la saisie de notes sera refusée.</flux:callout.text>
                    </flux:callout>
                @endif

                @if ($contexte !== null && $contexte['options']->isEmpty())
                    <flux:callout icon="information-circle" variant="secondary">
                        <flux:callout.text>Aucune matière n'est disponible pour cet étudiant.</flux:callout.text>
                    </flux:callout>
                @elseif ($contexte !== null)
                    @if ($contexte['mode'] === 'programme')
                        <flux:callout icon="information-circle" variant="secondary">
                            <flux:callout.text>
                                La classe de cet étudiant suit un programme : ses notes se saisissent dans une
                                <flux:link :href="route('feuilles.index')" wire:navigate>feuille de notes</flux:link>,
                                puis sont publiées après revue et approbation.
                            </flux:callout.text>
                        </flux:callout>
                    @else
                        <flux:select wire:model="matiere_id" label="Matière" required>
                            <flux:select.option value="">Choisir une matière</flux:select.option>
                            @foreach ($contexte['options'] as $option)
                                <flux:select.option :value="$option['id']" wire:key="note-matiere-{{ $option['id'] }}">{{ $option['libelle'] }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                @endif
            @elseif ($this->noteEnEdition)
                <dl class="grid gap-3 rounded-lg bg-surface-muted p-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">Étudiant</dt>
                        <dd class="font-medium">{{ $this->noteEnEdition->etudiant->prenom }} {{ $this->noteEnEdition->etudiant->nom }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">Matière</dt>
                        <dd class="font-medium">{{ $this->noteEnEdition->matiere->intitule }}</dd>
                    </div>
                </dl>
                <flux:text class="text-sm">L'étudiant et la matière ne sont pas modifiables : supprimez la note pour la ressaisir ailleurs.</flux:text>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="type" label="Type de note" required>
                    @foreach (\App\Enums\TypeNote::cases() as $cas)
                        <flux:select.option :value="$cas->value" wire:key="note-type-{{ $cas->value }}">{{ $cas->value === 'EXAMEN' ? 'Examen' : $cas->value }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model.blur="valeur" type="number" step="0.01" min="0" max="20" inputmode="decimal" label="Note (sur 20)" required />
            </div>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="enregistrer">
                    <span wire:loading.remove wire:target="enregistrer">Enregistrer</span>
                    <span wire:loading wire:target="enregistrer">Enregistrement…</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-modal name="note-suppression" title="Supprimer cette note ?" wire:click="supprimer">
        @if ($this->noteASupprimer)
            La note {{ number_format((float) $this->noteASupprimer->valeur, 2, ',', ' ') }}/20 ({{ $this->noteASupprimer->type->value }}) de
            {{ $this->noteASupprimer->etudiant->prenom }} {{ $this->noteASupprimer->etudiant->nom }} en
            {{ $this->noteASupprimer->matiere->intitule }} sera supprimée définitivement et la moyenne de l'étudiant sera recalculée.
        @endif
    </x-ui.confirm-modal>
</div>
