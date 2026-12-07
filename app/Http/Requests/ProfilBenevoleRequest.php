<?php

namespace App\Http\Requests;

use App\Models\Disponibilite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfilBenevoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->peutAcceder('benevole') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('telephone'))) {
            $telephone = preg_replace('/[\s().-]+/u', '', trim($this->input('telephone')));
            if (preg_match('/\A(?:\+33|0033)([1-9][0-9]{8})\z/', $telephone, $matches)) {
                $telephone = '0'.$matches[1];
            }
            $this->merge(['telephone' => $telephone === '' ? null : $telephone]);
        }
    }

    public function rules(): array
    {
        return [
            'telephone' => ['nullable', 'string', 'regex:/\A0[1-9][0-9]{8}\z/'],
            'rue' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'required_with:rue,codepostal', 'string', 'max:255'],
            'codepostal' => ['nullable', 'required_with:rue,ville', 'string', 'regex:/\A[0-9]{5}\z/'],
            'presentation' => ['nullable', 'string', 'max:2000'],
            'motivation' => ['nullable', 'string', 'max:2000'],
            'disponible' => ['required', 'boolean'],
            'domaines' => ['sometimes', 'array', 'max:50'],
            'domaines.*' => ['required', 'string', 'distinct', Rule::exists('domaine', 'codedomaine')],
            'activites' => ['sometimes', 'array', 'max:100'],
            'activites.*' => ['required', 'string', 'distinct', Rule::exists('type_activite', 'codeactivite')],
            'disponibilites' => ['sometimes', 'array', 'max:28'],
            'disponibilites.*' => ['required', 'string', 'distinct', Rule::in(Disponibilite::creneaux())],
            'supprimer_photo' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'prohibited_if:supprimer_photo,1,true', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
        ];
    }

    public function messages(): array
    {
        return [
            'string' => 'Le champ :attribute doit être un texte.',
            'array' => 'La sélection :attribute n’est pas valide.',
            'boolean' => 'La valeur de :attribute n’est pas valide.',
            'required' => 'Le champ :attribute est obligatoire.',
            'required_with' => 'Renseignez la ville et le code postal lorsque vous indiquez une adresse.',
            'max' => 'Le champ :attribute est trop long ou contient trop de choix.',
            'telephone.regex' => 'Renseignez un numéro français de 10 chiffres commençant par 0.',
            'codepostal.regex' => 'Le code postal doit contenir 5 chiffres.',
            'domaines.*.exists' => 'Choisissez uniquement les domaines proposés.',
            'activites.*.exists' => 'Choisissez uniquement les activités proposées.',
            'distinct' => 'Un même choix ne peut pas être sélectionné plusieurs fois.',
            'disponibilites.*.in' => 'Choisissez un jour et une période proposés dans le planning.',
            'photo.image' => 'La photo doit être une image valide.',
            'photo.mimes' => 'La photo doit être au format JPG, PNG ou WebP.',
            'photo.max' => 'La photo ne doit pas dépasser 2 Mo.',
            'photo.dimensions' => 'La photo ne doit pas dépasser 4 000 pixels de largeur ou de hauteur.',
            'photo.prohibited_if' => 'Choisissez une nouvelle photo ou sa suppression, pas les deux.',
        ];
    }

    public function attributes(): array
    {
        return [
            'telephone' => 'téléphone', 'rue' => 'adresse', 'ville' => 'ville', 'codepostal' => 'code postal',
            'presentation' => 'présentation', 'motivation' => 'motivations', 'disponible' => 'disponibilité',
            'domaines' => 'domaines', 'activites' => 'activités', 'disponibilites' => 'créneaux', 'photo' => 'photo',
        ];
    }
}
