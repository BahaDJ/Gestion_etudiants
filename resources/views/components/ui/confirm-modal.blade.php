@props([
    'name',
    'title',
    'confirmLabel' => 'Supprimer',
])

{{-- Les attributs (ex. wire:click="supprimer") sont transmis au bouton de confirmation. --}}
<flux:modal :name="$name" class="md:w-md">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ $title }}</flux:heading>
            <flux:text class="mt-2">{{ $slot }}</flux:text>
        </div>

        <div class="flex gap-2">
            <flux:spacer />
            <flux:modal.close>
                <flux:button variant="ghost">Annuler</flux:button>
            </flux:modal.close>
            <flux:button variant="danger" wire:loading.attr="disabled" {{ $attributes }}>{{ $confirmLabel }}</flux:button>
        </div>
    </div>
</flux:modal>
