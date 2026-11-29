<?php

namespace App\Http\Requests;

use App\Models\AffectationEnseignant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAffectationRequest extends FormRequest
{
    /** Champs que le client n'a jamais le droit de fournir (la matière vient de l'URL). */
    public const CHAMPS_PROTEGES = ['id', 'programme_matiere_id', 'created_at', 'updated_at'];

    public function authorize(): bool
    {
        return $this->user()?->can('create', AffectationEnseignant::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'enseignant_id' => ['bail', 'required', 'integer', Rule::exists('enseignants', 'id')->where('actif', true)],
            'date_debut' => ['bail', 'required', 'date_format:Y-m-d'],
            'date_fin' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
        ] + array_fill_keys(self::CHAMPS_PROTEGES, ['prohibited']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [
            'enseignant_id.required' => 'L\'enseignant est obligatoire.',
            'enseignant_id.exists' => 'L\'enseignant sélectionné n\'existe pas ou est inactif.',
            'date_debut.required' => 'La date de début est obligatoire.',
            'date_debut.date_format' => 'La date de début doit être au format AAAA-MM-JJ.',
            'date_fin.date_format' => 'La date de fin doit être au format AAAA-MM-JJ.',
            'date_fin.after_or_equal' => 'La date de fin ne peut pas précéder la date de début.',
        ];

        foreach (self::CHAMPS_PROTEGES as $champ) {
            $messages["{$champ}.prohibited"] = 'Ce champ ne peut pas être fourni.';
        }

        return $messages;
    }
}
