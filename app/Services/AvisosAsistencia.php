<?php

namespace App\Services;

use App\Models\Asistencia_personals;
use App\Models\AvisoTelegram;
use App\Models\HorarioPersonals;
use App\Models\Personal_ies;
use App\Models\SiteSetting;
use App\Support\Tiempo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Revisa la asistencia de hoy contra el horario de cada persona y avisa por Telegram.
 *
 *  - Tardanza: la entrada (mañana o tarde) quedó registrada como "tarde".
 *  - Falta: marcada como "ausente", o sin marcación pasada la hora de entrada + la espera configurada.
 *  - Justificado: no se avisa.
 *
 * Lee la tabla de asistencia, así que cubre por igual al biométrico, el registro manual y las
 * importaciones. Cada aviso se anota después de enviarse: si Telegram falla, se reintenta en la
 * siguiente revisión.
 */
class AvisosAsistencia
{
    public const ULTIMA_REVISION = 'telegram.ultima-revision';

    /** Personas por mensaje, para no pasar el límite de 4096 caracteres de Telegram. */
    private const POR_MENSAJE = 20;

    public function __construct(private TelegramService $telegram) {}

    /**
     * @return int avisos enviados
     *
     * @throws \RuntimeException si Telegram no acepta el mensaje
     */
    public function revisar(): int
    {
        $ahora = CarbonImmutable::now();
        Cache::forever(self::ULTIMA_REVISION, $ahora->toIso8601String());

        $ajustes = SiteSetting::current();

        if (! $ajustes->telegram_activo || ! $ajustes->telegram_token || ! $ajustes->telegram_chat_id) {
            return 0;
        }

        $enviados = 0;

        foreach ($this->pendientes($ajustes, $ahora) as $tipo => $avisos) {
            foreach (array_chunk($avisos, self::POR_MENSAJE) as $grupo) {
                $this->telegram->enviar($ajustes->telegram_token, $ajustes->telegram_chat_id, $this->mensaje($tipo, $grupo, $ahora));

                foreach ($grupo as $aviso) {
                    AvisoTelegram::create([
                        'personal_id' => $aviso['personal']->id,
                        'fecha' => $ahora->toDateString(),
                        'turno' => $aviso['turno'],
                        'tipo' => $tipo,
                    ]);
                }

                $enviados += count($grupo);
            }
        }

        return $enviados;
    }

    /**
     * @return array{tardanza: list<array<string,mixed>>, falta: list<array<string,mixed>>}
     */
    private function pendientes(SiteSetting $ajustes, CarbonImmutable $ahora): array
    {
        $hoy = $ahora->toDateString();

        $yaAvisados = AvisoTelegram::whereDate('fecha', $hoy)->get()
            ->mapWithKeys(fn (AvisoTelegram $a) => ["{$a->personal_id}|{$a->turno}|{$a->tipo}" => true]);

        $personal = Personal_ies::query()
            ->activos()
            ->when($ajustes->telegram_solo_docentes, fn ($q) => $q->porTipo('docente'))
            ->where(fn ($q) => $q->whereNull('fecha_ingreso')->orWhereDate('fecha_ingreso', '<=', $hoy))
            ->whereHas('horarios', fn ($q) => $q->paraDia($ahora->dayOfWeekIso))
            ->with([
                'horarios' => fn ($q) => $q->paraDia($ahora->dayOfWeekIso),
                'asistencias' => fn ($q) => $q->whereDate('fecha', $hoy),
            ])
            ->orderBy('apellido_paterno')
            ->get();

        $pendientes = ['tardanza' => [], 'falta' => []];

        foreach ($personal as $p) {
            foreach ($this->situaciones($p->horarios->first(), $p->asistencias->first(), $ahora, $ajustes->telegram_espera_falta) as $s) {
                $activo = $s['tipo'] === 'tardanza' ? $ajustes->telegram_avisar_tardanzas : $ajustes->telegram_avisar_faltas;

                if ($activo && ! $yaAvisados->has("{$p->id}|{$s['turno']}|{$s['tipo']}")) {
                    $pendientes[$s['tipo']][] = $s + ['personal' => $p];
                }
            }
        }

        return $pendientes;
    }

    /**
     * @return list<array{tipo:string, turno:string, oficial:string, marcada:?string}>
     */
    private function situaciones(HorarioPersonals $h, ?Asistencia_personals $a, CarbonImmutable $ahora, int $espera): array
    {
        if ($a?->estado_entrada === 'justificado') {
            return [];
        }

        if ($a?->estado_entrada === 'ausente') {
            return [['tipo' => 'falta', 'turno' => 'dia', 'oficial' => $h->hora_entrada, 'marcada' => null]];
        }

        $vencida = fn (string $oficial) => $ahora->gt($ahora->setTimeFromTimeString($oficial)->addMinutes($espera));
        $turnoManiana = $h->esDobleJornada() ? 'maniana' : 'dia';
        // Un registro manual puede llevar solo el estado, sin horas.
        $sinHoras = $a && ! $a->hora_entrada_maniana && ! $a->hora_entrada_tarde;
        $situaciones = [];

        if ($a?->hora_entrada_maniana || ($sinHoras && $a->estado_entrada)) {
            if ($a->estado_entrada === 'tarde') {
                $situaciones[] = ['tipo' => 'tardanza', 'turno' => $turnoManiana, 'oficial' => $h->hora_entrada, 'marcada' => $a->hora_entrada_maniana];
            }
        } elseif ($vencida($h->hora_entrada)) {
            $situaciones[] = ['tipo' => 'falta', 'turno' => $turnoManiana, 'oficial' => $h->hora_entrada, 'marcada' => null];
        }

        if (! $h->esDobleJornada()) {
            return $situaciones;
        }

        if ($a?->hora_entrada_tarde) {
            // El registro manual no guarda el estado de la tarde: se deduce de la hora.
            $estado = $a->estado_entrada_tarde ?? ($a->hora_entrada_tarde > $h->hora_entrada_tarde ? 'tarde' : 'presente');

            if ($estado === 'tarde') {
                $situaciones[] = ['tipo' => 'tardanza', 'turno' => 'tarde', 'oficial' => $h->hora_entrada_tarde, 'marcada' => $a->hora_entrada_tarde];
            }
        } elseif (! ($sinHoras && $a->estado_entrada) && $vencida($h->hora_entrada_tarde)) {
            $situaciones[] = ['tipo' => 'falta', 'turno' => 'tarde', 'oficial' => $h->hora_entrada_tarde, 'marcada' => null];
        }

        return $situaciones;
    }

    /**
     * @param  list<array<string,mixed>>  $avisos
     */
    private function mensaje(string $tipo, array $avisos, CarbonImmutable $ahora): string
    {
        $titulo = $tipo === 'tardanza' ? '🟡 <b>Tardanza</b>' : '🔴 <b>Falta</b>';
        $lineas = [$titulo.' · '.$ahora->locale('es')->isoFormat('dddd D [de] MMMM'), ''];

        foreach ($avisos as $aviso) {
            $turno = ['maniana' => ' (turno mañana)', 'tarde' => ' (turno tarde)'][$aviso['turno']] ?? '';
            $oficial = substr($aviso['oficial'], 0, 5);

            $lineas[] = '<b>'.e($aviso['personal']->nombre_completo).'</b>'.$turno;

            if ($tipo === 'falta') {
                $lineas[] = "Debía entrar a las {$oficial} y no tiene marcación.";
            } elseif ($aviso['marcada']) {
                $minutos = (int) $ahora->setTimeFromTimeString($aviso['oficial'])->diffInMinutes($ahora->setTimeFromTimeString($aviso['marcada']));
                $lineas[] = "Entrada {$oficial}, marcó ".substr($aviso['marcada'], 0, 5)
                    .($minutos > 0 ? ' ('.Tiempo::formato($minutos).' tarde)' : '');
            } else {
                $lineas[] = "Entrada {$oficial}, registrado como tardanza.";
            }

            $lineas[] = '';
        }

        if ($tipo === 'falta' && ! Asistencia_personals::whereDate('fecha', $ahora->toDateString())->exists()) {
            $lineas[] = '⚠️ Hoy nadie tiene marcación: puede ser feriado o una falla del biométrico.';
        }

        return trim(implode("\n", $lineas));
    }
}
