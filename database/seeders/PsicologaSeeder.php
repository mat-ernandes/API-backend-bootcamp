<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class PsicologaSeeder extends Seeder
{
    /**
     * Cria (ou atualiza) a única usuária do sistema: a psicóloga.
     * E-mail e senha vêm do .env; não existe senha padrão.
     */
    public function run(): void
    {
        $email = env('SEED_PSICOLOGA_EMAIL');
        $password = env('SEED_PSICOLOGA_PASSWORD');

        if (blank($email) || blank($password)) {
            throw new RuntimeException(
                'Defina SEED_PSICOLOGA_EMAIL e SEED_PSICOLOGA_PASSWORD no arquivo .env antes de rodar o seeder.'
            );
        }

        // A senha é convertida em hash pelo cast "hashed" do model,
        // que usa o Hash do Laravel (driver argon2id definido no .env).
        User::updateOrCreate(
            ['email' => $email],
            ['name' => 'Psicóloga Teste', 'password' => $password],
        );
    }
}
