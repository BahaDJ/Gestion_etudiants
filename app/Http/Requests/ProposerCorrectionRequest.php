<?php

namespace App\Http\Requests;

use App\Enums\AnomalieAcademique;
use App\Models\CorrectionDonnees;
use App\Models\Programme;
use App\Support\ChampsCorrigeables;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Proposition de correction d'une donnée source (D12). Forme du formulaire seulement : la cible, le champ et la
 * valeur sont revérifiés par CorrectionDonneesService (appartenance au programme, règles du champ, statut).
 */
class ProposerCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $programme = $this->route('programme');

        return $programme instanceof Programme && ($this->user()?->can('create', [CorrectionDonnees::class, $programme]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'cible_type' => ['required', Rule::in(['unite', 'ecue'])],
            'cible_id' => ['required', 'integer'],
            'champ' => ['required', 'string', Rule::in(array_values(array_unique([...ChampsCorrigeables::UE, ...ChampsCorrigeables::ECUE])))],
            'valeur_proposee' => ['nullable', 'string', 'max:255'],
            'motif' => ['required', 'string', 'max:2000'],
            'reference_source' => ['nullable', 'string', 'max:255'],
            'anomalie' => ['nullable', Rule::enum(AnomalieAcademique::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motif.required' => 'Le motif de la correction est obligatoire.',
        ];
    }
}
