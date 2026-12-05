<?php

namespace App\Http\Requests;

use App\Enums\Niveau;
use App\Enums\StatutProgramme;
use App\Models\Programme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProgrammeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Programme::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'niveau' => ['nullable', Rule::enum(Niveau::class)],
            'statut' => ['nullable', Rule::enum(StatutProgramme::class)],
            'annee_universitaire_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
