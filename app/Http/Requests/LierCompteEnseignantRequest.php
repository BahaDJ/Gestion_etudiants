<?php

namespace App\Http\Requests;

use App\Models\Enseignant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LierCompteEnseignantRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enseignant = $this->route('enseignant');

        return $enseignant instanceof Enseignant && ($this->user()?->can('gererCompte', $enseignant) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['bail', 'required', 'integer', Rule::exists('users', 'id')],
        ];
    }
}
