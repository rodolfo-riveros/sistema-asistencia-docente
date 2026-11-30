<?php

namespace App\Services;

use App\Models\Asistencia_personals;
use App\Models\HorarioPersonals;
use App\Models\Personal_ies;
use Carbon\CarbonImmutable;

/**
 * Arma el reporte de asistencia como un calendario: una fila por persona y una columna por día,
 * agrupado por mes. Es la única fuente de datos de la pantalla, el Excel y el PDF para que los
 * tres muestren exactamente los mismos números.
 *
 * Estado de cada día:
 *  presente · tarde · ausente · justificado · sin_registro (día con horario, ya pasó y no hay marca)
 *  pendiente (hoy, aún dentro de la tolerancia) · libre (no le toca trabajar) · futuro
 */
class ReporteAsistenciaCalendario
{
    public const LETRAS = [
        'presente' => 'P', 'tarde' => 'T', 'ausente' => 'F', 'justificado' => 'J', 'sin_registro' => 'SR',
        'pendiente' => '', 'libre' => '', 'futuro' => '',
    ];

    public const NOMBRES = [
        'presente' => 'Presente', 'tarde' => 'Tardanza', 'ausente' => 'Falta', 'justificado' => 'Justificado',
        'sin_registro' => 'Sin registro', 'pendiente' => 'Pendiente', 'libre' => 'Día libre', 'futuro' => '',
    ];

    private const DIAS_LETRA = [1 => 'L', 2 => 'M', 3 => 'M', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];

    private const DIAS_CORTO = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

    public function __construct(private ?CarbonImmutable $ahora = null) {}

    /**
     * @return array<string,mixed>
     */
    public function generar(string $inicio, string $fin, ?string $tipo = null, ?int $personalId = null): array
    {
        $desde = CarbonImmutable::parse($inicio)->startOfDay();
        $hasta = CarbonImmutable::parse($fin)->startOfDay();
        $ahora = $this->ahora ?? CarbonImmutable::now();
        $hoy = $ahora->startOfDay();

        $meses = $this->meses($desde, $hasta);

        $personal = Personal_ies::query()
            ->where('activo', true)
            ->when($tipo, fn ($q) => $q->where('tipo_personal', $tipo))
            ->when($personalId, fn ($q) => $q->where('id', $personalId))
            ->with([
                'horarios' => fn ($q) => $q->where('activo', true)->orderBy('dia_semana'),
                'asistencias' => fn ($q) => $q->whereDate('fecha', '>=', $desde->toDateString())->whereDate('fecha', '<=', $hasta->toDateString()),
            ])
            ->orderBy('id')
            ->get();

        $personas = [];
        $totales = ['personal' => 0, 'presentes' => 0, 'tardanzas' => 0, 'faltas' => 0, 'justificados' => 0, 'sin_registro' => 0, 'min_tardanza' => 0];

        foreach ($personal as $p) {
            $horarios = $p->horarios->keyBy('dia_semana');
            $registros = $p->asistencias->keyBy(fn ($a) => $a->fecha->toDateString());

            $celdas = [];
            $filas = [];
            $r = ['presentes' => 0, 'tardanzas' => 0, 'faltas' => 0, 'justificados' => 0, 'sin_registro' => 0, 'min_tardanza' => 0, 'total_dias' => 0];

            for ($dia = $desde; $dia->lte($hasta); $dia = $dia->addDay()) {
                $fecha = $dia->toDateString();
                $horario = $horarios->get($dia->dayOfWeekIso);
                $registro = $registros->get($fecha);
                $antesDeIngresar = $p->fecha_ingreso && $dia->lt($p->fecha_ingreso->startOfDay());

                $celda = $this->celda($dia, $hoy, $ahora, $horario, $registro, $antesDeIngresar);
                $celdas[$fecha] = $celda;

                if (in_array($celda['estado'], ['libre', 'futuro'], true)) {
                    continue;
                }

                $filas[] = [
                    'fecha' => $fecha,
                    'dia_label' => $dia->locale('es')->isoFormat('ddd D MMM'),
                    'dia_semana' => self::DIAS_CORTO[$dia->dayOfWeekIso],
                    'hora_oficial_entrada' => $horario ? $this->hhmm($horario->hora_entrada) : null,
                    'hora_oficial_salida' => $horario ? $this->hhmm($horario->hora_salida) : null,
                    'hora_entrada' => $celda['entrada'],
                    'hora_salida' => $celda['salida'],
                    'estado' => $celda['estado'],
                    'minutos_tardanza' => $celda['min'],
                    'observacion' => $celda['obs'],
                ];

                if ($celda['estado'] === 'pendiente') {
                    continue;
                }

                $r['total_dias']++;
                $r['min_tardanza'] += $celda['min'];
                match ($celda['estado']) {
                    'presente' => $r['presentes']++,
                    'tarde' => $r['tardanzas']++,
                    'ausente' => $r['faltas']++,
                    'justificado' => $r['justificados']++,
                    default => $r['sin_registro']++,
                };
            }

            if ($r['total_dias'] === 0 && $filas === []) {
                continue;
            }

            $asistio = $r['presentes'] + $r['tardanzas'];
            $base = $asistio + $r['faltas'] + $r['sin_registro'];
            $r['porcentaje'] = $base > 0 ? round($asistio / $base * 100, 1) : null;
            $r['puntualidad'] = $asistio > 0 ? round($r['presentes'] / $asistio * 100, 1) : null;

            foreach (['presentes', 'tardanzas', 'faltas', 'justificados', 'sin_registro', 'min_tardanza'] as $k) {
                $totales[$k] += $r[$k];
            }
            $totales['personal']++;

            $personas[] = [
                'personal_id' => $p->id,
                'personal' => $p->nombre_completo,
                'nombre_lista' => trim("{$p->apellido_paterno} {$p->apellido_materno}, {$p->nombres}"),
                'dni' => $p->dni,
                'tipo' => $p->tipo_personal_label,
                'cargo' => $p->cargo,
                'telefono' => $p->telefono,
                'fecha_ingreso' => $p->fecha_ingreso?->locale('es')->isoFormat('D MMM YYYY'),
                'horario_resumen' => $this->resumenHorario($p->horarios),
                'horarios' => $p->horarios->map(fn (HorarioPersonals $h) => [
                    'dia' => HorarioPersonals::DIAS[$h->dia_semana] ?? $h->dia_semana,
                    'entrada' => $this->hhmm($h->hora_entrada),
                    'salida_manana' => $h->hora_salida_maniana ? $this->hhmm($h->hora_salida_maniana) : null,
                    'entrada_tarde' => $h->hora_entrada_tarde ? $this->hhmm($h->hora_entrada_tarde) : null,
                    'salida' => $this->hhmm($h->hora_salida),
                    'tolerancia' => $h->tolerancia_minutos,
                ])->values()->all(),
                'celdas' => $celdas,
                'filas' => $filas,
                'resumen' => $r,
            ];
        }

        $asistio = $totales['presentes'] + $totales['tardanzas'];
        $base = $asistio + $totales['faltas'] + $totales['sin_registro'];
        $totales['porcentaje'] = $base > 0 ? round($asistio / $base * 100, 1) : null;

        $mesesConSemanas = array_map(fn ($m) => $m + ['semanas' => $this->semanas($m)], $meses);

        return [
            'inicio' => $desde->toDateString(),
            'fin' => $hasta->toDateString(),
            'rango' => $desde->locale('es')->isoFormat('D MMM YYYY').' al '.$hasta->locale('es')->isoFormat('D MMM YYYY'),
            'generado' => $ahora->locale('es')->isoFormat('D [de] MMMM [de] YYYY, HH:mm'),
            'meses' => $mesesConSemanas,
            'personas' => $personas,
            'totales' => $totales,
        ];
    }

    /**
     * Calendario del mes de una persona: filas de semanas (lunes a domingo); null = fuera del mes/rango.
     *
     * @param  array<string,mixed>  $mes
     * @param  array<string,array<string,mixed>>  $celdas
     * @return array<int,array<int,?array<string,mixed>>>
     */
    public function calendarioDePersona(array $mes, array $celdas): array
    {
        return array_map(
            fn ($semana) => array_map(
                fn ($d) => $d === null ? null : ($celdas[$d['fecha']] ?? ['estado' => 'libre', 'letra' => '', 'entrada' => null, 'salida' => null, 'min' => 0, 'obs' => null]) + ['dia' => $d['dia']],
                $semana
            ),
            $mes['semanas']
        );
    }

    // ── Piezas ───────────────────────────────────────────────────────────────

    /**
     * @return array<string,mixed>
     */
    private function celda(CarbonImmutable $dia, CarbonImmutable $hoy, CarbonImmutable $ahora, ?HorarioPersonals $horario, ?Asistencia_personals $registro, bool $antesDeIngresar): array
    {
        $base = ['estado' => 'libre', 'letra' => '', 'entrada' => null, 'salida' => null, 'min' => 0, 'obs' => null];

        if ($registro) {
            $estado = $registro->estado_entrada ?: ($registro->estado_entrada_tarde === 'tarde' ? 'tarde' : 'presente');
            if (! in_array($estado, ['presente', 'tarde', 'ausente', 'justificado'], true)) {
                $estado = 'presente';
            }

            $entrada = $registro->hora_entrada_maniana ?? $registro->hora_entrada_tarde;
            $oficial = $registro->hora_entrada_maniana ? $horario?->hora_entrada : ($horario?->hora_entrada_tarde ?? $horario?->hora_entrada);
            $min = ($estado === 'tarde' && $entrada && $oficial) ? max(0, $this->minutos($entrada) - $this->minutos($oficial)) : 0;

            return [
                'estado' => $estado,
                'letra' => self::LETRAS[$estado],
                'entrada' => $entrada ? $this->hhmm($entrada) : null,
                'salida' => ($registro->hora_salida_tarde ?? $registro->hora_salida_maniana) ? $this->hhmm($registro->hora_salida_tarde ?? $registro->hora_salida_maniana) : null,
                'min' => $min,
                'obs' => $registro->observacion,
            ];
        }

        if (! $horario || $antesDeIngresar) {
            return $base;
        }

        if ($dia->gt($hoy)) {
            return ['estado' => 'futuro'] + $base;
        }

        if ($dia->equalTo($hoy)) {
            $limite = $hoy->setTimeFromTimeString($horario->hora_entrada)->addMinutes((int) $horario->tolerancia_minutos);

            return ['estado' => $ahora->gt($limite) ? 'sin_registro' : 'pendiente', 'letra' => $ahora->gt($limite) ? 'SR' : ''] + $base;
        }

        return ['estado' => 'sin_registro', 'letra' => 'SR'] + $base;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function meses(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $meses = [];

        for ($mes = $desde->startOfMonth(); $mes->lte($hasta); $mes = $mes->addMonthNoOverflow()) {
            $dias = [];
            $primero = $mes->lt($desde) ? $desde : $mes;
            $ultimo = $mes->endOfMonth()->startOfDay()->gt($hasta) ? $hasta : $mes->endOfMonth()->startOfDay();

            for ($d = $primero; $d->lte($ultimo); $d = $d->addDay()) {
                $dias[] = [
                    'fecha' => $d->toDateString(),
                    'dia' => $d->day,
                    'dow' => $d->dayOfWeekIso,
                    'letra' => self::DIAS_LETRA[$d->dayOfWeekIso],
                    'finde' => $d->dayOfWeekIso >= 6,
                ];
            }

            $meses[] = [
                'clave' => $mes->format('Y-m'),
                'titulo' => ucfirst($mes->locale('es')->isoFormat('MMMM YYYY')),
                'corto' => ucfirst(str_replace('.', '', $mes->locale('es')->isoFormat('MMM YYYY'))),
                'dias' => $dias,
            ];
        }

        return $meses;
    }

    /**
     * @param  array<string,mixed>  $mes
     * @return array<int,array<int,?array{fecha:string,dia:int}>>
     */
    private function semanas(array $mes): array
    {
        $semanas = [];
        $semana = array_fill(0, 7, null);

        foreach ($mes['dias'] as $d) {
            $semana[$d['dow'] - 1] = ['fecha' => $d['fecha'], 'dia' => $d['dia']];

            if ($d['dow'] === 7) {
                $semanas[] = $semana;
                $semana = array_fill(0, 7, null);
            }
        }

        if (array_filter($semana)) {
            $semanas[] = $semana;
        }

        return $semanas;
    }

    /**
     * "Lun–Vie 07:30–15:30" agrupando días consecutivos con el mismo horario.
     *
     * @param  \Illuminate\Support\Collection<int,HorarioPersonals>  $horarios
     */
    private function resumenHorario($horarios): string
    {
        $grupos = [];

        foreach ($horarios as $h) {
            $texto = $h->hora_salida_maniana && $h->hora_entrada_tarde
                ? $this->hhmm($h->hora_entrada).'–'.$this->hhmm($h->hora_salida_maniana).' / '.$this->hhmm($h->hora_entrada_tarde).'–'.$this->hhmm($h->hora_salida)
                : $this->hhmm($h->hora_entrada).'–'.$this->hhmm($h->hora_salida);

            $ultimo = array_key_last($grupos);
            if ($ultimo !== null && $grupos[$ultimo]['texto'] === $texto && $grupos[$ultimo]['fin'] === $h->dia_semana - 1) {
                $grupos[$ultimo]['fin'] = $h->dia_semana;
            } else {
                $grupos[] = ['inicio' => $h->dia_semana, 'fin' => $h->dia_semana, 'texto' => $texto];
            }
        }

        return implode(' · ', array_map(
            fn ($g) => ($g['inicio'] === $g['fin'] ? self::DIAS_CORTO[$g['inicio']] : self::DIAS_CORTO[$g['inicio']].'–'.self::DIAS_CORTO[$g['fin']]).' '.$g['texto'],
            $grupos
        )) ?: 'Sin horario';
    }

    private function hhmm(string $hora): string
    {
        return substr($hora, 0, 5);
    }

    private function minutos(string $hora): int
    {
        [$h, $m] = array_map('intval', explode(':', $hora));

        return $h * 60 + $m;
    }
}
