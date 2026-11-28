<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Http\Requests\IndexAppointmentRequest;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Requests\UpdateAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function index(IndexAppointmentRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $appointments = Appointment::with('patient')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['date'] ?? null, fn ($q, $date) => $q->whereDate('starts_at', $date))
            ->orderBy('starts_at')
            ->paginate(15)
            ->withQueryString();

        return AppointmentResource::collection($appointments);
    }

    public function store(StoreAppointmentRequest $request): AppointmentResource
    {
        $data = $request->validated();

        $appointment = DB::transaction(function () use ($data) {
            $this->ensureNoOverlap(Carbon::parse($data['starts_at']), Carbon::parse($data['ends_at']));

            return Appointment::create($data);
        });

        return new AppointmentResource($appointment->load('patient'));
    }

    public function show(Appointment $appointment): AppointmentResource
    {
        return new AppointmentResource($appointment->load('patient'));
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $appointment) {
            $previousStatus = $appointment->status;
            $appointment->fill($data);

            // isDirty compara o valor já convertido em data: "09:00" e "09:00:00"
            // são o mesmo horário e não contam como mudança.
            $rescheduled = $appointment->isDirty('starts_at');

            if ($rescheduled) {
                // Novo horário: o lembrete precisa ser enviado de novo.
                $appointment->reminder_sent_at = null;

                // O paciente precisa confirmar o novo horário, a menos que a
                // psicóloga tenha informado o status explicitamente.
                if (! array_key_exists('status', $data)
                    && in_array($previousStatus, [AppointmentStatus::RescheduleRequested, AppointmentStatus::Confirmed], true)) {
                    $appointment->status = AppointmentStatus::Scheduled;
                }
            }

            // Sessão cancelada não ocupa horário, então não precisa checar.
            if ($appointment->status !== AppointmentStatus::Cancelled) {
                $this->ensureNoOverlap($appointment->starts_at, $appointment->ends_at, $appointment->id);
            }

            $appointment->save();

            if ($rescheduled) {
                // Links antigos (do horário anterior) deixam de valer.
                $appointment->tokens()->whereNull('used_at')->delete();
            }
        });

        return new AppointmentResource($appointment->load('patient'));
    }

    public function destroy(Appointment $appointment): Response
    {
        $appointment->delete();

        return response()->noContent();
    }

    /**
     * Há uma única psicóloga: duas sessões não canceladas não podem se sobrepor.
     * Roda dentro de transação com lockForUpdate para reduzir o risco de duas
     * requisições simultâneas reservarem o mesmo horário.
     *
     * @throws ValidationException
     */
    private function ensureNoOverlap(Carbon $startsAt, Carbon $endsAt, ?int $ignoreId = null): void
    {
        $conflict = Appointment::overlapping($startsAt, $endsAt, $ignoreId)
            ->lockForUpdate()
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages([
                'starts_at' => 'Já existe uma sessão agendada que se sobrepõe a este horário.',
            ]);
        }
    }
}
