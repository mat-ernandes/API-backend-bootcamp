<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * O status não é aceito na criação: toda sessão nasce como "scheduled".
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'patient_id.required' => 'O paciente é obrigatório.',
            'patient_id.integer' => 'O paciente informado é inválido.',
            'patient_id.exists' => 'O paciente informado não existe.',
            'starts_at.required' => 'O início da sessão é obrigatório.',
            'starts_at.date' => 'O início da sessão deve ser uma data válida.',
            'starts_at.after' => 'O início da sessão deve ser no futuro.',
            'ends_at.required' => 'O fim da sessão é obrigatório.',
            'ends_at.date' => 'O fim da sessão deve ser uma data válida.',
            'ends_at.after' => 'O fim da sessão deve ser depois do início.',
            'status.required' => 'O status é obrigatório.',
            'status.enum' => 'Status inválido. Use: scheduled, confirmed, cancelled ou reschedule_requested.',
        ];
    }
}
