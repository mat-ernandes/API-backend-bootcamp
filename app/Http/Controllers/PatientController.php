<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePatientRequest;
use App\Http\Requests\UpdatePatientRequest;
use App\Http\Resources\PatientResource;
use App\Models\Patient;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PatientController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        // Ordena por nome (o nome não é criptografado, então o banco consegue ordenar).
        return PatientResource::collection(Patient::orderBy('name')->paginate(15));
    }

    public function store(StorePatientRequest $request): PatientResource
    {
        // validated() só contém os campos validados; o $fillable é a segunda barreira.
        return new PatientResource(Patient::create($request->validated()));
    }

    public function show(Patient $patient): PatientResource
    {
        return new PatientResource($patient);
    }

    public function update(UpdatePatientRequest $request, Patient $patient): PatientResource
    {
        $patient->update($request->validated());

        return new PatientResource($patient);
    }

    public function destroy(Patient $patient): Response
    {
        // As sessões do paciente são apagadas pelo ON DELETE CASCADE da FK.
        $patient->delete();

        return response()->noContent();
    }
}
