<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InscriptionAssociationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['rna', 'email', 'nom', 'prenom', 'nom_association', 'ville', 'codepostal', 'rue', 'codedomaine'] as $field) {
            if (is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }
        if (isset($normalized['rna'])) {
            $normalized['rna'] = Str::upper($normalized['rna']);
        }
        if (isset($normalized['email'])) {
            $normalized['email'] = Str::lower($normalized['email']);
        }
        $this->merge($normalized);
    }

    public function rules(): array
    {
        return [
            'rna' => ['bail', 'required', 'string', 'regex:/\AW[0-9]{9}\z/'],
            'nom_association' => ['required', 'string', 'max:150'],
            'codedomaine' => ['bail', 'required', 'string', 'max:40', Rule::exists('domaine', 'codedomaine')],
            'ville' => ['required', 'string', 'max:255'],
            'codepostal' => ['bail', 'required', 'string', 'regex:/\A[0-9]{5}\z/'],
            'rue' => ['nullable', 'string', 'max:255'],
            'nom' => ['required', 'string', 'max:150'],
            'prenom' => ['required', 'string', 'max:150'],
            'email' => ['bail', 'required', 'string', 'email', 'max:254'],
            'password' => [
                'bail', 'required', 'string', 'min:12', 'max:72', 'confirmed',
                'regex:/\p{Ll}/u', 'regex:/\p{Lu}/u', 'regex:/[0-9]/', 'regex:/[\p{P}\p{S}]/u',
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72) {
                        $fail('Le mot de passe ne doit pas dépasser 72 octets.');
                    }
                },
            ],
            'representant' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Le champ :attribute est obligatoire.',
            'string' => 'Le champ :attribute doit être un texte.',
            'max' => 'Le champ :attribute ne doit pas dépasser :max caractères.',
            'rna.regex' => 'Le numéro RNA doit contenir la lettre W suivie de 9 chiffres.',
            'codedomaine.exists' => 'Choisissez un domaine proposé dans la liste.',
            'codepostal.regex' => 'Le code postal doit contenir 5 chiffres.',
            'email.email' => 'Renseignez une adresse e-mail valide.',
            'password.min' => 'Le mot de passe doit contenir au moins 12 caractères.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
            'password.regex' => 'Le mot de passe doit contenir une majuscule, une minuscule, un chiffre et un caractère spécial.',
            'representant.accepted' => 'Confirmez que vous êtes habilité à représenter cette association.',
        ];
    }

    public function attributes(): array
    {
        return [
            'rna' => 'numéro RNA', 'nom_association' => 'nom de l’association', 'codedomaine' => 'domaine',
            'ville' => 'ville', 'codepostal' => 'code postal', 'rue' => 'adresse',
            'nom' => 'nom', 'prenom' => 'prénom', 'email' => 'adresse e-mail', 'password' => 'mot de passe',
        ];
    }
}
