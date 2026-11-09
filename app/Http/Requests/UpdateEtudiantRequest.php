<?php

namespace App\Http\Requests;

use App\Models\Etudiant;
use Illuminate\Validation\Rule;

/**
 * PUT : tous les champs sont requis. PATCH : mise à jour partielle (« sometimes »).
 */
class UpdateEtudiantRequest extends StoreEtudiantRequest
{
    public function authorize(): bool
    {
        $etudiant = $this->route('etudiant');

        return $etudiant instanceof Etudiant
            && ($this->user()?->can('update', $etudiant) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Etudiant $etudiant */
        $etudiant = $this->route('etudiant');
        $presence = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'nom' => [$presence, 'string', 'max:100'],
            'prenom' => [$presence, 'string', 'max:100'],
            'email' => ['bail', $presence, 'string', 'email', 'max:'.self::EMAIL_MAX_LENGTH, $this->emailUnique($etudiant->getKey())],
            // Une classe devenue inactive reste acceptée si c'est déjà celle de l'étudiant.
            'classe_id' => ['bail', $presence, 'integer', Rule::exists('classes', 'id')->where(
                fn ($query) => $query->where('actif', true)->orWhere('id', $etudiant->classe_id)
            )],
            'id' => ['prohibited'],
            'role' => ['prohibited'],
            'user_id' => ['prohibited'],
        ];
    }
}
