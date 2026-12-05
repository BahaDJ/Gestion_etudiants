<?php

namespace App\Http\Requests;

use App\Models\Enseignant;

/**
 * PUT : nom, prénom et e-mail requis. PATCH : seuls les champs fournis sont modifiés.
 */
class UpdateEnseignantRequest extends StoreEnseignantRequest
{
    public function authorize(): bool
    {
        $enseignant = $this->route('enseignant');

        return $enseignant instanceof Enseignant && ($this->user()?->can('update', $enseignant) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Enseignant $enseignant */
        $enseignant = $this->route('enseignant');
        $presence = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return $this->reglesFiche($presence, $enseignant) + array_fill_keys(self::CHAMPS_PROTEGES, ['prohibited']);
    }
}
