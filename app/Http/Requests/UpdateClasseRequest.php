<?php

namespace App\Http\Requests;

use App\Models\Classe;

/**
 * PUT : code et nom requis. PATCH : seuls les champs fournis sont modifiés.
 */
class UpdateClasseRequest extends StoreClasseRequest
{
    public function authorize(): bool
    {
        $classe = $this->route('classe');

        return $classe instanceof Classe && ($this->user()?->can('update', $classe) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Classe $classe */
        $classe = $this->route('classe');
        $presence = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return $this->reglesClasse($presence, $classe) + array_fill_keys(self::CHAMPS_PROTEGES, ['prohibited']);
    }
}
