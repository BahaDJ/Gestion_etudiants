<?php

namespace App\Http\Requests;

use App\Models\Etudiant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexEtudiantRequest extends FormRequest
{
    /** Champs de tri explicitement autorisés. */
    public const TRIS_AUTORISES = ['id', 'nom', 'prenom', 'email', 'classe_id', 'created_at'];

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Etudiant::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'classe_id' => ['bail', 'sometimes', 'nullable', 'integer', 'exists:classes,id'],
            'sans_note' => ['sometimes', 'boolean'],
            'sort_by' => ['sometimes', 'string', Rule::in(self::TRIS_AUTORISES)],
            'sort_dir' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
