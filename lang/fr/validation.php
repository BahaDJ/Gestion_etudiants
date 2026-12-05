<?php

// Messages des règles utilisées par les Form Requests. Une clé absente retombe sur l'anglais (fallback_locale).
return [
    'after_or_equal' => 'Le champ :attribute doit être une date postérieure ou égale au :date.',
    'boolean' => 'Le champ :attribute doit être vrai ou faux.',
    'between' => [
        'numeric' => 'Le champ :attribute doit être compris entre :min et :max.',
    ],
    'date' => 'Le champ :attribute n\'est pas une date valide.',
    'decimal' => 'Le champ :attribute doit comporter :decimal décimales.',
    'enum' => 'La valeur sélectionnée pour :attribute est invalide.',
    'gt' => [
        'numeric' => 'Le champ :attribute doit être strictement supérieur à :value.',
    ],
    'email' => 'Le champ :attribute doit être une adresse e-mail valide.',
    'exists' => 'La valeur sélectionnée pour :attribute est invalide.',
    'in' => 'La valeur sélectionnée pour :attribute est invalide.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'max' => [
        'numeric' => 'Le champ :attribute ne doit pas dépasser :max.',
        'string' => 'Le champ :attribute ne doit pas dépasser :max caractères.',
    ],
    'min' => [
        'numeric' => 'Le champ :attribute doit être au moins égal à :min.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'numeric' => 'Le champ :attribute doit être un nombre.',
    'prohibited' => 'Le champ :attribute ne peut pas être fourni.',
    'required' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être une chaîne de caractères.',
    'unique' => 'La valeur du champ :attribute est déjà utilisée.',

    // Noms des champs de la structure des programmes (validation de ProgrammeService).
    'attributes' => [
        'intitule' => 'intitulé',
        'semestre' => 'semestre',
        'credits' => 'crédits',
        'regime' => 'régime',
        'ordre' => 'ordre',
        'code_ecue' => 'code ECUE',
        'heures_cours' => 'heures de cours',
        'heures_td' => 'heures de TD',
        'heures_tp' => 'heures de TP',
        'heures_autres' => 'autres heures',
        'niveau' => 'niveau',
        'specialite_id' => 'spécialité',
        'annee_universitaire_id' => 'année universitaire',
    ],
];
