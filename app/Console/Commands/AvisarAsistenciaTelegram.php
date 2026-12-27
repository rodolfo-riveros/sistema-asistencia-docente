<?php

namespace App\Console\Commands;

use App\Services\AvisosAsistencia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class AvisarAsistenciaTelegram extends Command
{
    protected $signature = 'asistencia:avisar-telegram';

    protected $description = 'Avisa por Telegram las tardanzas y faltas de hoy según el horario de cada persona.';

    public function handle(AvisosAsistencia $avisos): int
    {
        try {
            $this->info('Avisos enviados: '.$avisos->revisar());
        } catch (RuntimeException $e) {
            Log::warning('Avisos de Telegram: '.$e->getMessage());
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
