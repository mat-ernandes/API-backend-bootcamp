<?php

namespace Database\Factories;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Dados fictícios de pacientes (faker pt_BR, e-mails sempre @teste.com).
 *
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $faker = fake('pt_BR');
        $name = $faker->name();

        return [
            'name' => $name,
            'email' => Str::slug($name, '.').'.'.$faker->unique()->numberBetween(100, 999).'@teste.com',
            'phone' => $faker->numerify('(14) 9####-####'),
        ];
    }
}
