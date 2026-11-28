<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePatientRequest extends FormRequest
{
    /**
     * Formato brasileiro simples: DDD com 2 dígitos + 8 ou 9 dígitos,
     * com parênteses, espaço e hífen opcionais.
     * Ex.: (14) 99999-9999, 14 3333-4444, 14999999999.
     */
    public const PHONE_REGEX = '/^\(?\d{2}\)?\s?9?\d{4}-?\d{4}$/';

    public function authorize(): bool
    {
        // A rota já exige auth:sanctum; só existe a psicóloga como usuária.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:'.self::PHONE_REGEX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome é obrigatório.',
            'name.string' => 'O nome deve ser um texto.',
            'name.max' => 'O nome deve ter no máximo 255 caracteres.',
            'email.required' => 'O e-mail é obrigatório.',
            'email.string' => 'O e-mail deve ser um texto.',
            'email.email' => 'Informe um e-mail válido.',
            'email.max' => 'O e-mail deve ter no máximo 255 caracteres.',
            'phone.string' => 'O telefone deve ser um texto.',
            'phone.regex' => 'Informe um telefone válido, por exemplo (14) 99999-9999.',
        ];
    }
}
