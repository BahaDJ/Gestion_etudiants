<?php

namespace App\Http\Requests;

use App\Models\Matiere;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMatiereRequest extends FormRequest
{
    /** Colonne varchar(150). */
    public const INTITULE_MAX_LENGTH = 150;

    /** Colonne numeric(4,2) : 99,99 au maximum, deux décimales au plus. */
    public const COEFFICIENT_MAX = 99.99;

    /** Champs que le client n'a jamais le droit de fournir. */
    public const CHAMPS_PROTEGES = ['id', 'created_at', 'updated_at', 'notes_count', 'enseignant'];

    public function authorize(): bool
    {
        return $this->user()?->can('create', Matiere::class) ?? false;
    }

    /**
     * Intitulé normalisé : espaces de début/fin supprimés, espaces internes réduits à un seul.
     * Une chaîne uniquement composée d'espaces devient vide et échoue donc à « required ».
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('intitule'))) {
            $this->merge(['intitule' => $this->normaliserIntitule($this->input('intitule'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'intitule' => ['bail', 'required', 'string', 'max:'.self::INTITULE_MAX_LENGTH, $this->intituleUnique(null)],
            'coefficient' => $this->reglesCoefficient(['required']),
            'enseignant_id' => ['bail', 'required', 'integer', Rule::exists('enseignants', 'id')->where('actif', true)],
        ] + $this->reglesChampsProteges();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::messagesCommuns();
    }

    /**
     * @return array<string, string>
     */
    public static function messagesCommuns(): array
    {
        $messages = [
            'intitule.required' => 'L\'intitulé de la matière est obligatoire.',
            'intitule.max' => 'L\'intitulé ne peut pas dépasser '.self::INTITULE_MAX_LENGTH.' caractères.',
            'coefficient.required' => 'Le coefficient est obligatoire.',
            'coefficient.numeric' => 'Le coefficient doit être un nombre.',
            'coefficient.decimal' => 'Le coefficient ne peut pas avoir plus de deux décimales.',
            'coefficient.gt' => 'Le coefficient doit être strictement supérieur à 0.',
            'coefficient.max' => 'Le coefficient ne peut pas dépasser '.self::COEFFICIENT_MAX.'.',
            'enseignant_id.required' => 'L\'enseignant est obligatoire.',
            'enseignant_id.exists' => 'L\'enseignant sélectionné n\'existe pas ou est inactif.',
        ];

        foreach (self::CHAMPS_PROTEGES as $champ) {
            $messages["{$champ}.prohibited"] = 'Ce champ ne peut pas être fourni.';
        }

        return $messages;
    }

    /**
     * @param  list<string>  $presence  Règles de présence (« required », ou « sometimes » + « required » pour PATCH).
     * @return array<int, mixed>
     */
    protected function reglesCoefficient(array $presence): array
    {
        return ['bail', ...$presence, 'numeric', 'decimal:0,2', 'gt:0', 'max:'.self::COEFFICIENT_MAX];
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function reglesChampsProteges(): array
    {
        return array_fill_keys(self::CHAMPS_PROTEGES, ['prohibited']);
    }

    /**
     * L'index d'unicité de la base ignore la casse (lower(intitule)) : la règle fait de même.
     * L'index reste le garde-fou final en cas de requêtes concurrentes (voir MatiereService).
     */
    protected function intituleUnique(?int $ignoreId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreId): void {
            $existe = Matiere::query()
                ->whereRaw('lower(intitule) = ?', [mb_strtolower((string) $value)])
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists();

            if ($existe) {
                $fail('Une matière portant cet intitulé existe déjà.');
            }
        };
    }

    private function normaliserIntitule(string $intitule): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $intitule) ?? '');
    }
}
