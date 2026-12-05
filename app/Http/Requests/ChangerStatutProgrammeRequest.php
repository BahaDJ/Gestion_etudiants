<?php

namespace App\Http\Requests;

use App\Enums\StatutProgramme;
use App\Models\Programme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangerStatutProgrammeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $programme = $this->route('programme');

        // La cible fait partie de la décision : un coordinateur ne peut que soumettre à la revue.
        return $programme instanceof Programme
            && ($this->user()?->can('changerStatut', [$programme, StatutProgramme::tryFrom((string) $this->input('statut'))]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'statut' => ['required', Rule::enum(StatutProgramme::class)],
            'motif' => ['nullable', 'string', 'max:500'],
        ];
    }
}
