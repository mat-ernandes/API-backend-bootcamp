<?php

namespace App\Http\Requests;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAppointmentRequest extends StoreAppointmentRequest
{
    /**
     * Campos opcionais na atualização. Se um novo início for informado,
     * ele também precisa estar no futuro (não se remarca para o passado).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['sometimes', 'required', 'integer', 'exists:patients,id'],
            'starts_at' => ['sometimes', 'required', 'date', 'after:now'],
            'ends_at' => ['sometimes', 'required', 'date'],
            'status' => ['sometimes', 'required', Rule::enum(AppointmentStatus::class)],
        ];
    }

    /**
     * Confere fim > início usando os valores atuais da sessão
     * quando só um dos dois for enviado.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['starts_at', 'ends_at'])) {
                    return;
                }

                /** @var Appointment $appointment */
                $appointment = $this->route('appointment');

                $startsAt = $this->has('starts_at') ? Carbon::parse($this->input('starts_at')) : $appointment->starts_at;
                $endsAt = $this->has('ends_at') ? Carbon::parse($this->input('ends_at')) : $appointment->ends_at;

                if ($endsAt->lte($startsAt)) {
                    $validator->errors()->add('ends_at', 'O fim da sessão deve ser depois do início.');
                }
            },
        ];
    }
}
