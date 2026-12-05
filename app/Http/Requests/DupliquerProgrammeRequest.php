<?php

namespace App\Http\Requests;

use App\Models\Programme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DupliquerProgrammeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $programme = $this->route('programme');

        return $programme instanceof Programme && ($this->user()?->can('dupliquer', $programme) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'annee_universitaire_id' => ['bail', 'required', 'integer', Rule::exists('annees_universitaires', 'id')->where('actif', true)],
            'specialite_id' => ['bail', 'nullable', 'integer', Rule::exists('specialites', 'id')->where('actif', true)],
        ];
    }
}
