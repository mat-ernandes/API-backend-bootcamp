<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('name');

            // email e phone são gravados criptografados (cast "encrypted" do model).
            // O texto cifrado é longo e muda a cada gravação, por isso:
            // - as colunas são TEXT, não VARCHAR;
            // - NÃO há índice único em email: dois textos cifrados do mesmo e-mail
            //   são diferentes, então o banco não consegue garantir unicidade nem
            //   buscar por e-mail. Limitação aceita em troca da confidencialidade.
            $table->text('email');
            $table->text('phone')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
