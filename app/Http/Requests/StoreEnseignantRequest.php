<?php

namespace App\Http\Requests;

use App\Models\Enseignant;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Fiche enseignant (profil académique). L'e-mail est celui de la fiche, distinct de l'e-mail de connexion
 * d'un éventuel compte lié : la modifier ne touche jamais au compte.
 */
class StoreEnseignantRequest extends FormRequest
{
    /** Le statut passe par ChangerStatutEnseignantRequest, le compte par LierCompteEnseignantRequest. */
    public const CHAMPS_PROTEGES = ['id', 'actif', 'user_id', 'created_at', 'updated_at'];

    public function authorize(): bool
    {
        return $this->user()?->can('create', Enseignant::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['nom', 'prenom'] as $champ) {
            if (is_string($this->input($champ))) {
                $this->merge([$champ => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->input($champ)) ?? '')]);
            }
        }

        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->reglesFiche(['required'], null) + array_fill_keys(self::CHAMPS_PROTEGES, ['prohibited']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nom.required' => 'Le nom est obligatoire.',
            'nom.max' => 'Le nom ne peut pas dépasser 100 caractères.',
            'prenom.required' => 'Le prénom est obligatoire.',
            'prenom.max' => 'Le prénom ne peut pas dépasser 100 caractères.',
            'email.required' => 'L\'adresse e-mail est obligatoire.',
            'email.email' => 'L\'adresse e-mail n\'est pas valide.',
            'email.max' => 'L\'adresse e-mail ne peut pas dépasser 255 caractères.',
        ] + array_fill_keys(array_map(fn (string $c): string => "{$c}.prohibited", self::CHAMPS_PROTEGES), 'Ce champ ne peut pas être fourni.');
    }

    /**
     * Colonnes nom, prenom varchar(100) et email varchar(255) ; e-mail unique sans tenir compte de la casse,
     * comme l'index enseignants_email_lower_unique (garde-fou final, voir EnseignantService).
     *
     * @param  list<string>  $presence
     * @return array<string, array<int, mixed>>
     */
    protected function reglesFiche(array $presence, ?Enseignant $enseignant): array
    {
        return [
            'nom' => ['bail', ...$presence, 'string', 'max:100'],
            'prenom' => ['bail', ...$presence, 'string', 'max:100'],
            'email' => ['bail', ...$presence, 'string', 'email', 'max:255', $this->emailUnique($enseignant?->getKey())],
        ];
    }

    private function emailUnique(?int $ignoreId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreId): void {
            $existe = Enseignant::query()
                ->whereRaw('lower(email) = ?', [mb_strtolower((string) $value)])
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists();

            if ($existe) {
                $fail('Une fiche enseignant utilise déjà cette adresse e-mail.');
            }
        };
    }
}
