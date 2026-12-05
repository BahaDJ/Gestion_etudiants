<?php

namespace App\Http\Requests;

use App\Models\Classe;
use Illuminate\Foundation\Http\FormRequest;

class ChangerStatutClasseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $classe = $this->route('classe');

        return $classe instanceof Classe && ($this->user()?->can('changerStatut', $classe) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['actif' => ['required', 'boolean']];
    }
}
