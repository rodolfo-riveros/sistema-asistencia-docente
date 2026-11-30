<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de asistencia del personal</title>
    <style>
        @page { margin: 12mm 9mm 14mm 9mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #1f2937; margin: 0; }
        table { border-collapse: collapse; }
        .w100 { width: 100%; }
        .verde { color: #047857; }
        .muted { color: #6b7280; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }

        .encabezado td { vertical-align: middle; }
        .titulo { font-size: 15pt; font-weight: bold; color: #047857; }
        .subtitulo { font-size: 10pt; font-weight: bold; margin-top: 2pt; }
        .barra { height: 3pt; background: #10b981; margin: 6pt 0 8pt; }

        .kpis td { border: 1pt solid #d1fae5; background: #f0fdf4; padding: 5pt 4pt; text-align: center; width: 14.28%; }
        .kpis .num { font-size: 13pt; font-weight: bold; display: block; }
        .kpis .lab { font-size: 7pt; color: #6b7280; text-transform: uppercase; }

        h2.mes { font-size: 11pt; color: #ffffff; background: #047857; margin: 10pt 0 0; padding: 4pt 8pt; }

        table.cal { width: 100%; }
        table.cal th, table.cal td { border: 1pt solid #d1d5db; text-align: center; padding: 1.3pt 0; font-size: 7pt; }
        table.cal th { background: #047857; color: #ffffff; font-weight: bold; }
        table.cal th.finde { background: #6b7280; }
        table.cal td.nombre { text-align: left; padding-left: 3pt; white-space: nowrap; overflow: hidden; font-size: 7pt; }
        table.cal td.id { color: #6b7280; }
        table.cal tr.alt td.nombre, table.cal tr.alt td.id, table.cal tr.alt td.tipo { background: #f9fafb; }
        table.cal td.tipo { text-align: left; padding-left: 3pt; color: #6b7280; overflow: hidden; white-space: nowrap; font-size: 6pt; }
        table.cal td.tot { font-weight: bold; background: #f3f4f6; }

        .p { background: #d1fae5; color: #047857; font-weight: bold; }
        .t { background: #fef3c7; color: #b45309; font-weight: bold; }
        .f { background: #fee2e2; color: #b91c1c; font-weight: bold; }
        .j { background: #dbeafe; color: #1d4ed8; font-weight: bold; }
        .sr { background: #fce7f3; color: #9d174d; font-weight: bold; font-size: 6pt; }
        .libre, .futuro, .pendiente { background: #e5e7eb; }
        .pct-ok { background: #d1fae5; color: #047857; }
        .pct-mid { background: #fef3c7; color: #b45309; }
        .pct-bad { background: #fee2e2; color: #b91c1c; }

        .leyenda { margin-top: 4pt; font-size: 7pt; }
        .leyenda span.chip { display: inline-block; width: 14pt; text-align: center; padding: 1pt 0; margin: 0 2pt 0 8pt; border: 1pt solid #d1d5db; }
        .nota { font-size: 6.5pt; color: #6b7280; margin-top: 2pt; }

        table.tabla { width: 100%; margin-top: 6pt; }
        table.tabla th { background: #047857; color: #fff; padding: 4pt 3pt; font-size: 7pt; border: 1pt solid #047857; }
        table.tabla td { border: 1pt solid #d1d5db; padding: 3pt; font-size: 7pt; }
        table.tabla tr.total td { background: #ecfdf5; font-weight: bold; }

        .salto { page-break-before: always; }

        .ficha-nombre { font-size: 13pt; font-weight: bold; color: #047857; }
        .ficha td { padding: 2pt 6pt 2pt 0; font-size: 8pt; vertical-align: top; }
        table.semana { width: 100%; table-layout: fixed; margin-top: 4pt; }
        table.semana th { background: #047857; color: #fff; padding: 3pt; font-size: 8pt; border: 1pt solid #047857; }
        table.semana th.finde { background: #6b7280; }
        table.semana td { border: 1pt solid #d1d5db; height: 38pt; vertical-align: top; padding: 2pt 3pt; font-size: 7pt; }
        table.semana td .dia { font-size: 9pt; font-weight: bold; }
        table.semana td .estado { font-weight: bold; font-size: 7pt; display: block; margin-top: 1pt; }
        table.semana td .horas { font-size: 6.5pt; display: block; }
        table.semana td.vacio { background: #ffffff; border: 1pt solid #f3f4f6; }
    </style>
</head>
<body>
@php
    $servicio = app(\App\Services\ReporteAsistenciaCalendario::class);
    $t = $reporte['totales'];
    $claseCelda = ['presente' => 'p', 'tarde' => 't', 'ausente' => 'f', 'justificado' => 'j', 'sin_registro' => 'sr', 'libre' => 'libre', 'futuro' => 'futuro', 'pendiente' => 'pendiente'];
    $clasePct = fn ($v) => $v === null ? '' : ($v >= \App\Services\EstadisticasAsistencia::META_ASISTENCIA ? 'pct-ok' : ($v >= 85 ? 'pct-mid' : 'pct-bad'));
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
@endphp

<table class="w100 encabezado">
    <tr>
        @if ($logo)
            <td style="width: 46pt"><img src="{{ $logo }}" style="height: 38pt; max-width: 44pt"></td>
        @endif
        <td>
            <div class="titulo">{{ $institucion }}</div>
            <div class="subtitulo">REPORTE DE ASISTENCIA DEL PERSONAL{{ $formato === 'personas' ? ' — FICHAS INDIVIDUALES' : '' }}</div>
        </td>
        <td class="right muted" style="width: 220pt">
            <div><strong>Período:</strong> {{ $reporte['rango'] }}</div>
            <div><strong>Generado:</strong> {{ $reporte['generado'] }}</div>
            @if ($filtro)<div><strong>Filtro:</strong> {{ $filtro }}</div>@endif
        </td>
    </tr>
</table>
<div class="barra"></div>

<table class="w100 kpis">
    <tr>
        <td><span class="num">{{ $t['personal'] }}</span><span class="lab">Personal</span></td>
        <td><span class="num" style="color:#047857">{{ $t['presentes'] }}</span><span class="lab">Presentes</span></td>
        <td><span class="num" style="color:#b45309">{{ $t['tardanzas'] }}</span><span class="lab">Tardanzas</span></td>
        <td><span class="num" style="color:#b91c1c">{{ $t['faltas'] }}</span><span class="lab">Faltas</span></td>
        <td><span class="num" style="color:#1d4ed8">{{ $t['justificados'] }}</span><span class="lab">Justificados</span></td>
        <td><span class="num" style="color:#9d174d">{{ $t['sin_registro'] }}</span><span class="lab">Sin registro</span></td>
        <td><span class="num">{{ $pct($t['porcentaje']) }}</span><span class="lab">% Asistencia</span></td>
    </tr>
</table>

@if (empty($reporte['personas']))
    <p class="center muted" style="margin-top: 40pt; font-size: 11pt">No hay personal con horario ni asistencias en el período y filtros seleccionados.</p>
@endif

{{-- ───────── Calendario general: personas × días, un bloque por mes ───────── --}}
@if ($formato === 'calendario' && ! empty($reporte['personas']))
    @foreach ($reporte['meses'] as $mes)
        @php $ndias = count($mes['dias']); @endphp
        <h2 class="mes">{{ $mes['titulo'] }}</h2>
        <table class="cal">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 6mm">ID</th>
                    <th rowspan="2" style="width: 36mm; text-align: left; padding-left: 3pt">Apellidos y nombres</th>
                    <th rowspan="2" style="width: 13mm">Tipo</th>
                    @foreach ($mes['dias'] as $d)
                        <th class="{{ $d['finde'] ? 'finde' : '' }}" style="width: 5.1mm">{{ $d['letra'] }}</th>
                    @endforeach
                    @foreach (['Asi', 'Tar', 'Fal', 'Jus', 'S/R', 'T. tarde', '% As'] as $c)
                        <th rowspan="2" style="width: {{ $c === 'T. tarde' ? '11mm' : '6.5mm' }}; font-size: 6pt">{{ $c }}</th>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($mes['dias'] as $d)
                        <th class="{{ $d['finde'] ? 'finde' : '' }}">{{ $d['dia'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($reporte['personas'] as $persona)
                    @php
                        $c = ['presente' => 0, 'tarde' => 0, 'ausente' => 0, 'justificado' => 0, 'sin_registro' => 0];
                        $minMes = 0;
                        foreach ($mes['dias'] as $d) {
                            $e = $persona['celdas'][$d['fecha']]['estado'] ?? 'libre';
                            if (isset($c[$e])) { $c[$e]++; }
                            $minMes += $persona['celdas'][$d['fecha']]['min'] ?? 0;
                        }
                        $asistio = $c['presente'] + $c['tarde'];
                        $base = $asistio + $c['ausente'] + $c['sin_registro'];
                        $porc = $base > 0 ? round($asistio / $base * 100, 1) : null;
                    @endphp
                    <tr class="{{ $loop->even ? 'alt' : '' }}">
                        <td class="id">{{ $persona['personal_id'] }}</td>
                        <td class="nombre">{{ \Illuminate\Support\Str::limit($persona['nombre_lista'], 30, '…') }}</td>
                        <td class="tipo">{{ \Illuminate\Support\Str::limit($persona['tipo'], 16, '…') }}</td>
                        @foreach ($mes['dias'] as $d)
                            @php $celda = $persona['celdas'][$d['fecha']] ?? ['estado' => 'libre', 'letra' => '']; @endphp
                            <td class="{{ $claseCelda[$celda['estado']] ?? 'libre' }}">{{ $celda['letra'] }}</td>
                        @endforeach
                        <td class="tot">{{ $asistio }}</td>
                        <td class="tot">{{ $c['tarde'] }}</td>
                        <td class="tot">{{ $c['ausente'] }}</td>
                        <td class="tot">{{ $c['justificado'] }}</td>
                        <td class="tot">{{ $c['sin_registro'] }}</td>
                        <td class="tot" style="font-size: 6pt; white-space: nowrap">{{ \App\Support\Tiempo::formato($minMes, '—') }}</td>
                        <td class="tot {{ $clasePct($porc) }}">{{ $porc === null ? '—' : round($porc).'%' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <div class="leyenda">
        <strong>Leyenda:</strong>
        <span class="chip p">P</span> Presente
        <span class="chip t">T</span> Tardanza
        <span class="chip f">F</span> Falta
        <span class="chip j">J</span> Justificado
        <span class="chip sr">SR</span> Sin registro de marcación
        <span class="chip libre">&nbsp;</span> Sin horario / día libre
    </div>
    <div class="nota">% de asistencia = (presentes + tardanzas) ÷ (presentes + tardanzas + faltas + sin registro). Los justificados no cuentan en contra.</div>
@endif

{{-- ───────── Resumen por persona ───────── --}}
@if (! empty($reporte['personas']))
    <div class="{{ $formato === 'calendario' ? 'salto' : '' }}">
        <h2 class="mes" style="margin-top: 14pt">Resumen por persona — {{ $reporte['rango'] }}</h2>
        <table class="tabla">
            <thead>
                <tr>
                    <th style="width: 18pt">ID</th><th style="text-align:left">Apellidos y nombres</th><th>DNI</th><th>Tipo</th><th>Horario</th>
                    <th>Días</th><th>Pres.</th><th>Tard.</th><th>Faltas</th><th>Just.</th><th>S/R</th><th>Tiempo tarde</th><th>Horas (dec.)</th><th>% Asist.</th><th>% Punt.</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($reporte['personas'] as $persona)
                    @php $r = $persona['resumen']; @endphp
                    <tr>
                        <td class="center muted">{{ $persona['personal_id'] }}</td>
                        <td>{{ $persona['nombre_lista'] }}</td>
                        <td class="center">{{ $persona['dni'] }}</td>
                        <td>{{ $persona['tipo'] }}</td>
                        <td style="font-size: 6.5pt">{{ $persona['horario_resumen'] }}</td>
                        <td class="center">{{ $r['total_dias'] }}</td>
                        <td class="center">{{ $r['presentes'] }}</td>
                        <td class="center">{{ $r['tardanzas'] }}</td>
                        <td class="center">{{ $r['faltas'] }}</td>
                        <td class="center">{{ $r['justificados'] }}</td>
                        <td class="center">{{ $r['sin_registro'] }}</td>
                        <td class="center" style="white-space: nowrap">{{ \App\Support\Tiempo::formato($r['min_tardanza'], '—') }}</td>
                        <td class="center">{{ $r['min_tardanza'] ? number_format(\App\Support\Tiempo::horasDecimales($r['min_tardanza']), 2) : '—' }}</td>
                        <td class="center bold {{ $clasePct($r['porcentaje']) }}">{{ $pct($r['porcentaje']) }}</td>
                        <td class="center">{{ $pct($r['puntualidad']) }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td></td><td>TOTAL</td><td></td><td></td><td></td>
                    <td class="center">{{ $t['presentes'] + $t['tardanzas'] + $t['faltas'] + $t['justificados'] + $t['sin_registro'] }}</td>
                    <td class="center">{{ $t['presentes'] }}</td><td class="center">{{ $t['tardanzas'] }}</td><td class="center">{{ $t['faltas'] }}</td>
                    <td class="center">{{ $t['justificados'] }}</td><td class="center">{{ $t['sin_registro'] }}</td><td class="center" style="white-space: nowrap">{{ \App\Support\Tiempo::formato($t['min_tardanza'], '—') }}</td><td class="center">{{ $t['min_tardanza'] ? number_format(\App\Support\Tiempo::horasDecimales($t['min_tardanza']), 2) : '—' }}</td>
                    <td class="center">{{ $pct($t['porcentaje']) }}</td><td></td>
                </tr>
            </tbody>
        </table>
    </div>
@endif

{{-- ───────── Fichas individuales: un calendario real por persona ───────── --}}
@if ($formato === 'personas')
    @foreach ($reporte['personas'] as $persona)
        @php $r = $persona['resumen']; @endphp
        <div class="salto">
            <table class="w100 ficha">
                <tr>
                    <td style="width: 60%">
                        <div class="ficha-nombre">{{ $persona['personal'] }}</div>
                        <div class="muted">ID {{ $persona['personal_id'] }} · DNI {{ $persona['dni'] }} · {{ $persona['tipo'] }}@if ($persona['cargo']) · {{ $persona['cargo'] }}@endif</div>
                        <div style="margin-top: 3pt"><strong>Horario:</strong> {{ $persona['horario_resumen'] }}</div>
                        @if ($persona['fecha_ingreso'])<div><strong>Ingreso:</strong> {{ $persona['fecha_ingreso'] }}@if ($persona['telefono']) · <strong>Tel.:</strong> {{ $persona['telefono'] }}@endif</div>@endif
                    </td>
                    <td>
                        <table class="kpis w100">
                            <tr>
                                <td style="width:16.6%"><span class="num" style="color:#047857">{{ $r['presentes'] }}</span><span class="lab">Pres.</span></td>
                                <td style="width:16.6%"><span class="num" style="color:#b45309">{{ $r['tardanzas'] }}</span><span class="lab">Tard.</span></td>
                                <td style="width:16.6%"><span class="num" style="color:#b45309; font-size: 8pt">{{ \App\Support\Tiempo::formato($r['min_tardanza'], '—') }}</span><span class="lab">T. tarde</span></td>
                                <td style="width:16.6%"><span class="num" style="color:#b91c1c">{{ $r['faltas'] }}</span><span class="lab">Faltas</span></td>
                                <td style="width:16.6%"><span class="num" style="color:#1d4ed8">{{ $r['justificados'] }}</span><span class="lab">Just.</span></td>
                                <td style="width:16.6%"><span class="num">{{ $pct($r['porcentaje']) }}</span><span class="lab">Asist.</span></td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            @foreach ($reporte['meses'] as $mes)
                <h2 class="mes" style="margin-top: 8pt">{{ $mes['titulo'] }}</h2>
                <table class="semana">
                    <thead>
                        <tr>
                            @foreach (['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'] as $i => $nombreDia)
                                <th class="{{ $i >= 5 ? 'finde' : '' }}">{{ $nombreDia }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($servicio->calendarioDePersona($mes, $persona['celdas']) as $semana)
                            <tr>
                                @foreach ($semana as $celda)
                                    @if ($celda === null)
                                        <td class="vacio"></td>
                                    @else
                                        <td class="{{ $claseCelda[$celda['estado']] ?? 'libre' }}">
                                            <span class="dia">{{ $celda['dia'] }}</span>
                                            @if ($celda['letra'] !== '')
                                                <span class="estado">{{ \App\Services\ReporteAsistenciaCalendario::NOMBRES[$celda['estado']] }}</span>
                                            @endif
                                            @if ($celda['entrada'] || $celda['salida'])
                                                <span class="horas">{{ $celda['entrada'] ?? '--:--' }} – {{ $celda['salida'] ?? '--:--' }}</span>
                                            @endif
                                            @if ($celda['min'] > 0)<span class="horas">+{{ \App\Support\Tiempo::formato($celda['min']) }}</span>@endif
                                        </td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endforeach

            <div class="leyenda">
                <strong>Leyenda:</strong>
                <span class="chip p">P</span> Presente
                <span class="chip t">T</span> Tardanza
                <span class="chip f">F</span> Falta
                <span class="chip j">J</span> Justificado
                <span class="chip sr">SR</span> Sin registro
                <span class="chip libre">&nbsp;</span> Día libre
            </div>
        </div>
    @endforeach
@endif
</body>
</html>
