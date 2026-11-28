<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_tokens', function (Blueprint $table) {
            $table->id();
            // Excluir a sessão exclui os tokens dela.
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            // Só o hash SHA-256 (64 caracteres hex). O token em texto puro existe apenas no e-mail.
            $table->char('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_tokens');
    }
};
