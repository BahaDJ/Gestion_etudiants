<?php

namespace App\Http\Requests;

use App\Models\Etudiant;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEtudiantRequest extends FormRequest
{
    /**
     * Longueur maximale d'une adresse e-mail : 254 caractères (RFC 5321, limite du chemin SMTP).
     * Plus strict que la colonne varchar(255) afin de ne jamais stocker une adresse inutilisable ;
     * partagé avec UpdateEtudiantRequest pour garder POST, PUT et PATCH cohérents.
     */
    public const EMAIL_MAX_LENGTH = 254;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Etudiant::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'email' => ['bail', 'required', 'string', 'email', 'max:'.self::EMAIL_MAX_LENGTH, $this->emailUnique(null)],
            'classe_id' => ['bail', 'required', 'integer', Rule::exists('classes', 'id')->where('actif', true)],
            // Champs protégés : jamais acceptés depuis le client.
            'id' => ['prohibited'],
            'role' => ['prohibited'],
            'user_id' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::messagesCommuns();
    }

    /**
     * @return array<string, string>
     */
    public static function messagesCommuns(): array
    {
        return [
            'classe_id.exists' => 'La classe sélectionnée n\'existe pas ou est inactive.',
            'email.email' => 'L\'adresse e-mail n\'est pas valide.',
            'role.prohibited' => 'Ce champ ne peut pas être fourni.',
            'user_id.prohibited' => 'Ce champ ne peut pas être fourni.',
            'id.prohibited' => 'Ce champ ne peut pas être fourni.',
        ];
    }

    /**
     * L'index d'unicité de la base ignore la casse (lower(email)) : la règle fait de même.
     */
    protected function emailUnique(?int $ignoreId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreId): void {
            $existe = Etudiant::query()
                ->whereRaw('lower(email) = ?', [mb_strtolower((string) $value)])
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists();

            if ($existe) {
                $fail('Cette adresse e-mail est déjà utilisée par un autre étudiant.');
            }
        };
    }
}
