<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUtilisateurRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cible = $this->route('utilisateur');

        return $cible instanceof User && ($this->user()?->can('update', $cible) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $cible = $this->route('utilisateur');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($cible instanceof User ? $cible->id : null)],
            'actif' => ['prohibited'],
            'password' => ['prohibited'],
            'role' => ['prohibited'],
        ];
    }
}
