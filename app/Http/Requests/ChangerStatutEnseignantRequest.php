<?php

namespace App\Http\Requests;

use App\Models\Enseignant;
use Illuminate\Foundation\Http\FormRequest;

class ChangerStatutEnseignantRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enseignant = $this->route('enseignant');

        return $enseignant instanceof Enseignant && ($this->user()?->can('changerStatut', $enseignant) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['actif' => ['required', 'boolean']];
    }
}
