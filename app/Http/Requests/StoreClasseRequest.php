<?php

namespace App\Http\Requests;

use App\Enums\StatutProgramme;
use App\Models\Classe;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClasseRequest extends FormRequest
{
    /** Champs que le client n'a jamais le droit de fournir (l'archivage passe par sa propre route). */
    public const CHAMPS_PROTEGES = ['id', 'actif', 'created_at', 'updated_at'];

    public function authorize(): bool
    {
        return $this->user()?->can('create', Classe::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['code', 'nom'] as $champ) {
            if (is_string($this->input($champ))) {
                $this->merge([$champ => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->input($champ)) ?? '')]);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->reglesClasse(['required'], null) + array_fill_keys(self::CHAMPS_PROTEGES, ['prohibited']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Le code de la classe est obligatoire.',
            'code.max' => 'Le code ne peut pas dépasser 30 caractères.',
            'code.regex' => 'Le code ne peut contenir que des lettres, des chiffres, des tirets, des points et des espaces.',
            'nom.required' => 'Le nom de la classe est obligatoire.',
            'nom.max' => 'Le nom ne peut pas dépasser 100 caractères.',
            'programme_id.exists' => 'Seul un programme validé peut recevoir une classe.',
        ] + array_fill_keys(array_map(fn (string $c): string => "{$c}.prohibited", self::CHAMPS_PROTEGES), 'Ce champ ne peut pas être fourni.');
    }

    /**
     * Colonnes code varchar(30) et nom varchar(100) ; code unique sans tenir compte de la casse, comme
     * l'index classes_code_lower_unique (qui reste le garde-fou final, voir ClasseService).
     *
     * @param  list<string>  $presence
     * @return array<string, array<int, mixed>>
     */
    protected function reglesClasse(array $presence, ?Classe $classe): array
    {
        return [
            'code' => ['bail', ...$presence, 'string', 'max:30', 'regex:/^[\pL\pN][\pL\pN .\-]*$/u', $this->codeUnique($classe?->getKey())],
            'nom' => ['bail', ...$presence, 'string', 'max:100'],
            // Un programme déjà rattaché reste accepté même s'il n'est plus validé (aucun changement).
            'programme_id' => ['bail', 'sometimes', 'nullable', 'integer', Rule::exists('programmes', 'id')->where(
                fn ($query) => $query->where('statut', StatutProgramme::Valide->value)->orWhere('id', $classe?->programme_id)
            )],
        ];
    }

    private function codeUnique(?int $ignoreId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreId): void {
            $existe = Classe::query()
                ->whereRaw('lower(code) = ?', [mb_strtolower((string) $value)])
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists();

            if ($existe) {
                $fail('Une classe portant ce code existe déjà.');
            }
        };
    }
}
