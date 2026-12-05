<?php

namespace App\Http\Requests;

use App\Enums\StatutInscription;
use App\Models\Inscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CloturerInscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $inscription = $this->route('inscription');

        return $inscription instanceof Inscription && ($this->user()?->can('cloturer', $inscription) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'statut' => ['required', Rule::in([StatutInscription::Terminee->value, StatutInscription::Annulee->value])],
            'motif' => ['nullable', 'string', 'max:255'],
        ];
    }
}
