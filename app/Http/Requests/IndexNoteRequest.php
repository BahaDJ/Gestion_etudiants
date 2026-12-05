<?php

namespace App\Http\Requests;

use App\Enums\TypeNote;
use App\Models\Note;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexNoteRequest extends FormRequest
{
    /** Champs de tri explicitement autorisés. */
    public const TRIS_AUTORISES = ['id', 'valeur', 'type', 'etudiant_id', 'matiere_id', 'created_at'];

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Note::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('type'))) {
            $this->merge(['type' => mb_strtoupper(trim($this->input('type')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'etudiant_id' => ['bail', 'sometimes', 'nullable', 'integer', 'exists:etudiants,id'],
            'matiere_id' => ['bail', 'sometimes', 'nullable', 'integer', 'exists:matieres,id'],
            'programme_matiere_id' => ['bail', 'sometimes', 'nullable', 'integer', 'exists:programme_matieres,id'],
            'type' => ['sometimes', 'nullable', Rule::in(TypeNote::values())],
            'sort_by' => ['sometimes', 'string', Rule::in(self::TRIS_AUTORISES)],
            'sort_dir' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.in' => 'Le type de note doit être DS, EXAMEN ou TP.',
        ];
    }
}
