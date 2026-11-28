<?php

namespace App\Http\Requests;

class UpdatePatientRequest extends StorePatientRequest
{
    /**
     * Na atualização os campos são opcionais, mas se vierem seguem as mesmas regras.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:'.self::PHONE_REGEX],
        ];
    }
}
