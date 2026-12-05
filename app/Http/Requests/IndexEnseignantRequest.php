<?php

namespace App\Http\Requests;

use App\Models\Enseignant;
use Illuminate\Foundation\Http\FormRequest;

class IndexEnseignantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Enseignant::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'actif' => ['sometimes', 'nullable', 'boolean'],
        ];
    }
}
