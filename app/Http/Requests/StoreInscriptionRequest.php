<?php

namespace App\Http\Requests;

use App\Models\Etudiant;
use App\Models\Inscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $etudiant = $this->route('etudiant');

        return $etudiant instanceof Etudiant && ($this->user()?->can('create', [Inscription::class, $etudiant]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'classe_id' => ['bail', 'required', 'integer', Rule::exists('classes', 'id')->where('actif', true)],
            'annee_universitaire_id' => ['bail', 'required', 'integer', Rule::exists('annees_universitaires', 'id')],
            'date_debut' => ['nullable', 'date_format:Y-m-d'],
            'motif' => ['nullable', 'string', 'max:255'],
            // Le programme est déduit de la classe, jamais fourni par le client.
            'programme_id' => ['prohibited'],
            'statut' => ['prohibited'],
        ];
    }
}
