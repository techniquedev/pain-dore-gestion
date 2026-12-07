<?php

declare(strict_types=1);

// Messages de validation en français, limités aux règles utilisées par l'application.
// Les autres règles retombent sur l'anglais (fallback_locale).
return [
    'array' => 'Le champ :attribute est invalide.',
    'boolean' => 'Le champ :attribute doit être oui ou non.',
    'confirmed' => 'La confirmation du champ :attribute ne correspond pas.',
    'current_password' => 'Le mot de passe est incorrect.',
    'date_format' => 'Le champ :attribute n’est pas une date valide.',
    'email' => 'Le champ :attribute doit être une adresse e-mail valide.',
    'enum' => 'La valeur du champ :attribute est invalide.',
    'file' => 'Le champ :attribute doit être un fichier.',
    'in' => 'La valeur du champ :attribute est invalide.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'lowercase' => 'Le champ :attribute doit être en minuscules.',
    'max' => [
        'array' => 'Le champ :attribute ne doit pas dépasser :max lignes.',
        'file' => 'Le champ :attribute ne doit pas dépasser :max Ko.',
        'required_with' => 'Le champ :attribute est obligatoire.',
        'string' => 'Le champ :attribute ne doit pas dépasser :max caractères.',
        'numeric' => 'Le champ :attribute ne doit pas dépasser :max.',
    ],
    'mimes' => 'Le champ :attribute doit être une image JPG, PNG ou WebP.',
    'min' => [
        'array' => 'Le champ :attribute doit contenir au moins :min ligne.',
        'required_with' => 'Le champ :attribute est obligatoire.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
        'numeric' => 'Le champ :attribute doit être au moins :min.',
    ],
    'password' => [
        'letters' => 'Le champ :attribute doit contenir au moins une lettre.',
        'mixed' => 'Le champ :attribute doit contenir au moins une majuscule et une minuscule.',
        'numbers' => 'Le champ :attribute doit contenir au moins un chiffre.',
        'symbols' => 'Le champ :attribute doit contenir au moins un symbole.',
        'uncompromised' => 'Ce :attribute est apparu dans une fuite de données : choisissez-en un autre.',
    ],
    'prohibited' => 'Le champ :attribute ne peut pas être modifié.',
    'prohibited_if' => 'Le champ :attribute ne s’applique pas à ce type de produit.',
    'regex' => 'Le format du champ :attribute est invalide.',
    'required' => 'Le champ :attribute est obligatoire.',
    'required_with' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être un texte.',
    'unique' => 'Cette valeur du champ :attribute est déjà utilisée.',
    'uploaded' => 'Le fichier du champ :attribute n’a pas pu être envoyé.',
    'uuid' => 'Le champ :attribute est invalide.',

    'attributes' => [
        'name' => 'nom',
        'date_format' => 'Le champ :attribute n’est pas une date valide.',
        'email' => 'adresse e-mail',
        'password' => 'mot de passe',
        'current_password' => 'mot de passe actuel',
    ],
];
