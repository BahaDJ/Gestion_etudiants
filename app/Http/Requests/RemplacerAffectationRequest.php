<?php

namespace App\Http\Requests;

use App\Models\AffectationEnseignant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RemplacerAffectationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $affectation = $this->route('affectation');

        return $affectation instanceof AffectationEnseignant
            && ($this->user()?->can('replace', $affectation) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'enseignant_id' => ['bail', 'required', 'integer', Rule::exists('enseignants', 'id')->where('actif', true)],
            'date_effet' => ['bail', 'required', 'date_format:Y-m-d'],
        ] + array_fill_keys(StoreAffectationRequest::CHAMPS_PROTEGES, ['prohibited']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'enseignant_id.required' => 'Le nouvel enseignant est obligatoire.',
            'enseignant_id.exists' => 'L\'enseignant sélectionné n\'existe pas ou est inactif.',
            'date_effet.required' => 'La date d\'effet est obligatoire.',
            'date_effet.date_format' => 'La date d\'effet doit être au format AAAA-MM-JJ.',
        ];
    }
}
