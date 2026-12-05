<?php

namespace App\Http\Requests;

use App\Models\CorrectionDonnees;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Décision sur une correction (approbation, rejet, annulation). Le motif est facultatif ici : il est exigé pour
 * un rejet par CorrectionDonneesService (et par la contrainte corrections_donnees_rejet_motive).
 */
class DeciderCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $correction = $this->route('correction');

        return $correction instanceof CorrectionDonnees && ($this->user()?->can('decider', $correction) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'motif_decision' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
