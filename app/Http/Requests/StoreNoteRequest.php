<?php

namespace App\Http\Requests;

use App\Enums\TypeNote;
use App\Models\Note;
use App\Support\Centiemes;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Une note se rattache soit à une matière d'un programme (programme_matiere_id, chemin de référence),
 * soit à une matière seule (matiere_id, chemin historique réservé aux classes sans programme).
 * Les deux champs sont mutuellement exclusifs ; le contexte académique est vérifié par NoteService.
 */
class StoreNoteRequest extends FormRequest
{
    /** 20,00 exprimé en centièmes. */
    private const NOTE_MAX = 2000;

    /** Champs que le client n'a jamais le droit de fournir. */
    public const CHAMPS_PROTEGES = ['id', 'created_at', 'updated_at'];

    public function authorize(): bool
    {
        return $this->user()?->can('create', Note::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('type'))) {
            $this->merge(['type' => mb_strtoupper(trim($this->input('type')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'etudiant_id' => ['bail', 'required', 'integer', 'exists:etudiants,id'],
            'programme_matiere_id' => ['bail', 'nullable', 'integer', 'required_without:matiere_id', 'prohibits:matiere_id', 'exists:programme_matieres,id'],
            'matiere_id' => ['bail', 'nullable', 'integer', 'required_without:programme_matiere_id', Rule::exists('matieres', 'id')->where('actif', true)],
            'type' => ['bail', 'required', Rule::enum(TypeNote::class)],
            'valeur' => ['bail', 'required', $this->valeurValide()],
        ] + array_fill_keys(self::CHAMPS_PROTEGES, ['prohibited']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::messagesCommuns() + [
            'etudiant_id.required' => 'L\'étudiant est obligatoire.',
            'etudiant_id.exists' => 'L\'étudiant sélectionné n\'existe pas.',
            'programme_matiere_id.required_without' => 'Indiquez la matière du programme (programme_matiere_id) ou, à défaut, la matière (matiere_id).',
            'programme_matiere_id.prohibits' => 'programme_matiere_id et matiere_id ne peuvent pas être fournis ensemble.',
            'programme_matiere_id.exists' => 'La matière du programme sélectionnée n\'existe pas.',
            'matiere_id.required_without' => 'Indiquez la matière du programme (programme_matiere_id) ou, à défaut, la matière (matiere_id).',
            'matiere_id.exists' => 'La matière sélectionnée n\'existe pas ou est inactive.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messagesCommuns(): array
    {
        $messages = [
            'type.required' => 'Le type de note est obligatoire.',
            'type.enum' => 'Le type de note doit être DS, EXAMEN ou TP.',
            'valeur.required' => 'La valeur de la note est obligatoire.',
        ];

        foreach (self::CHAMPS_PROTEGES as $champ) {
            $messages["{$champ}.prohibited"] = 'Ce champ ne peut pas être fourni.';
        }

        return $messages;
    }

    /**
     * Même règle que NoteService (0 à 20, deux décimales au plus) : le service reste l'autorité,
     * cette règle donne seulement une erreur de validation propre dès la requête.
     */
    protected function valeurValide(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $centiemes = is_string($value) || is_int($value) || is_float($value) ? Centiemes::depuis($value) : null;

            if ($centiemes === null || $centiemes > self::NOTE_MAX) {
                $fail('La note doit être comprise entre 0 et 20 (deux décimales au plus).');
            }
        };
    }
}
