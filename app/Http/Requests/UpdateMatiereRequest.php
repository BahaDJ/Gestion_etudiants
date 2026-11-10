<?php

namespace App\Http\Requests;

use App\Models\Matiere;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * PUT : tous les champs sont requis. PATCH : mise à jour partielle (« sometimes »),
 * avec au moins un champ modifiable ; un champ fourni à null n'écrase jamais la valeur existante.
 */
class UpdateMatiereRequest extends StoreMatiereRequest
{
    /** Champs modifiables par le client. */
    public const CHAMPS_MODIFIABLES = ['intitule', 'coefficient', 'enseignant_id'];

    public function authorize(): bool
    {
        $matiere = $this->route('matiere');

        return $matiere instanceof Matiere
            && ($this->user()?->can('update', $matiere) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Matiere $matiere */
        $matiere = $this->route('matiere');
        $presence = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'intitule' => ['bail', ...$presence, 'string', 'max:'.self::INTITULE_MAX_LENGTH, $this->intituleUnique($matiere->getKey())],
            'coefficient' => $this->reglesCoefficient($presence),
            // Un enseignant devenu inactif reste accepté s'il est déjà celui de la matière.
            'enseignant_id' => ['bail', ...$presence, 'integer', Rule::exists('enseignants', 'id')->where(
                fn ($query) => $query->where('actif', true)->orWhere('id', $matiere->enseignant_id)
            )],
        ] + $this->reglesChampsProteges();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->isMethod('PATCH') && ! $this->hasAny(self::CHAMPS_MODIFIABLES)) {
                $validator->errors()->add('payload', 'Au moins un champ modifiable (intitule, coefficient, enseignant_id) doit être fourni.');
            }
        });
    }
}
