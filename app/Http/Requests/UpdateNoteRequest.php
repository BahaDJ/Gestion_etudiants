<?php

namespace App\Http\Requests;

use App\Enums\TypeNote;
use App\Models\Note;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * PUT : valeur et type requis. PATCH : mise à jour partielle avec au moins un champ.
 * L'étudiant et la matière d'une note ne sont pas modifiables.
 */
class UpdateNoteRequest extends StoreNoteRequest
{
    /** Champs modifiables par le client. */
    public const CHAMPS_MODIFIABLES = ['valeur', 'type'];

    /** Champs de contexte, figés après la création. */
    public const CHAMPS_FIGES = ['etudiant_id', 'matiere_id', 'programme_matiere_id'];

    public function authorize(): bool
    {
        $note = $this->route('note');

        return $note instanceof Note
            && ($this->user()?->can('update', $note) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'valeur' => ['bail', ...$presence, $this->valeurValide()],
            'type' => ['bail', ...$presence, Rule::enum(TypeNote::class)],
        ] + array_fill_keys([...self::CHAMPS_PROTEGES, ...self::CHAMPS_FIGES], ['prohibited']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = self::messagesCommuns();

        foreach (self::CHAMPS_FIGES as $champ) {
            $messages["{$champ}.prohibited"] = 'Ce champ ne peut pas être modifié : supprimez la note puis ressaisissez-la.';
        }

        return $messages;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->isMethod('PATCH') && ! $this->hasAny(self::CHAMPS_MODIFIABLES)) {
                $validator->errors()->add('payload', 'Au moins un champ modifiable (valeur, type) doit être fourni.');
            }
        });
    }
}
