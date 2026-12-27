<?php

use App\Models\SiteSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->boolean('telegram_activo')->default(false);
            $table->text('telegram_token')->nullable();
            $table->string('telegram_chat_id', 40)->nullable();
            $table->boolean('telegram_avisar_tardanzas')->default(true);
            $table->boolean('telegram_avisar_faltas')->default(true);
            $table->boolean('telegram_solo_docentes')->default(true);
            $table->unsignedSmallInteger('telegram_espera_falta')->default(90);
        });

        // La fila se guarda en caché sin vencimiento: sin esto faltarían las columnas nuevas.
        SiteSetting::forgetCache();
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn([
                'telegram_activo', 'telegram_token', 'telegram_chat_id', 'telegram_avisar_tardanzas',
                'telegram_avisar_faltas', 'telegram_solo_docentes', 'telegram_espera_falta',
            ]);
        });
    }
};
