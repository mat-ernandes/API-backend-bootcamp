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
            $appointment->fill($data);

            // Sessão cancelada não ocupa horário, então não precisa checar.
            if ($appointment->status !== AppointmentStatus::Cancelled) {
                $this->ensureNoOverlap($appointment->starts_at, $appointment->ends_at, $appointment->id);
            }

            $appointment->save();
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
