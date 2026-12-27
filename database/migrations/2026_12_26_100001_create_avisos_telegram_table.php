<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Avisos ya enviados: evita repetir el mismo aviso en cada revisión.
        Schema::create('avisos_telegram', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_id')->constrained('personal_ies')->cascadeOnDelete();
            $table->date('fecha');
            $table->string('turno', 10);
            $table->string('tipo', 10);
            $table->timestamps();

            $table->unique(['personal_id', 'fecha', 'turno', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avisos_telegram');
    }
};
