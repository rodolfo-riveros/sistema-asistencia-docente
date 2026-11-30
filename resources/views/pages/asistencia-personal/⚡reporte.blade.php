<?php

use App\Services\ReporteAsistenciaCalendario;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Reporte de asistencia')] class extends Component {
    public string $fecha_inicio = '';

    public string $fecha_fin = '';

    public string $tipo_personal = '';

    public string $personal_id = '';

    public bool $mostrandoVista = false;

    public array $tipos = [
        'docente' => 'Docente',
        'auxiliar' => 'Auxiliar',
        'administrativo' => 'Administrativo',
        'limpieza' => 'Personal de Limpieza',
        'vigilancia' => 'Vigilancia / Portería',
        'directivo' => 'Directivo',
        'otro' => 'Otro',
    ];

    public function mount(): void
    {
        $this->fecha_inicio = now()->startOfMonth()->format('Y-m-d');
        $this->fecha_fin = now()->endOfMonth()->format('Y-m-d');
    }

    public function generarReporte(): void
    {
        $this->validate([
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
        ]);

        if (\Carbon\Carbon::parse($this->fecha_inicio)->diffInDays($this->fecha_fin) >= 366) {
            $this->addError('fecha_fin', __('El período no puede superar un año.'));

            return;
        }

        unset($this->reporte);
        $this->mostrandoVista = true;
    }

    /** Mismos datos que usan el Excel y el PDF: lo que ves en pantalla es lo que se descarga. */
    #[Computed]
    public function reporte(): array
    {
        abort_unless(auth()->user()->can('reportes.ver'), 403);

        return app(ReporteAsistenciaCalendario::class)->generar(
            $this->fecha_inicio,
            $this->fecha_fin,
            $this->tipo_personal ?: null,
            $this->personal_id !== '' ? (int) $this->personal_id : null,
        );
    }

    public function limpiar(): void
    {
        $this->mostrandoVista = false;
        unset($this->reporte);
    }

    /** @return array<string,string> */
    private function parametros(): array
    {
        return array_filter([
            'fecha_inicio' => $this->fecha_inicio,
            'fecha_fin' => $this->fecha_fin,
            'tipo_personal' => $this->tipo_personal,
            'personal_id' => $this->personal_id,
        ], fn ($v) => $v !== '');
    }

    public function getExportUrlProperty(): string
    {
        return route('reporte-asistencia-personal.exportar', $this->parametros());
    }

    public function getPdfUrlProperty(): string
    {
        return route('reporte-asistencia-personal.pdf', $this->parametros());
    }

    public function getPdfPersonasUrlProperty(): string
    {
        return route('reporte-asistencia-personal.pdf', $this->parametros() + ['formato' => 'personas']);
    }
}; ?>

    <div>
        {{-- Encabezado --}}
        <div class="relative overflow-hidden rounded-2xl
                bg-gradient-to-r from-zinc-100 via-zinc-50 to-emerald-100
                dark:from-zinc-900 dark:via-zinc-800 dark:to-emerald-950
                p-6 mb-6 shadow-xl border border-zinc-200 dark:border-transparent">

            <div class="absolute inset-0 overflow-hidden">
                <div class="absolute -right-10 -top-10 h-32 w-32 rounded-full bg-emerald-400/20 dark:bg-emerald-500/10 blur-2xl"></div>
                <div class="absolute -bottom-10 -left-10 h-32 w-32 rounded-full bg-emerald-400/20 dark:bg-emerald-500/10 blur-2xl"></div>
            </div>

            <div class="relative z-10 flex items-center justify-between flex-wrap gap-4">
                <div class="flex items-center gap-4">
                    <div class="flex items-center justify-center w-12 h-12 rounded-xl
                            bg-emerald-100 dark:bg-emerald-500/20
                            backdrop-blur-md
                            border border-emerald-300 dark:border-emerald-400/30
                            shadow-lg">
                        <flux:icon.document-chart-bar class="w-6 h-6 text-emerald-600 dark:text-emerald-300" />
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-zinc-900 dark:text-white tracking-tight">{{ __('Reporte de asistencia') }}</h1>
                        <p class="text-sm text-zinc-500 dark:text-zinc-300 mt-0.5">{{ __('Calcula tardanzas y faltas por rango de fechas') }}</p>
                    </div>
                </div>

                <a href="{{ route('asistencia-personal.index') }}" wire:navigate
                    class="flex items-center gap-2 px-4 py-2 rounded-lg bg-white/80 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-sm font-medium text-zinc-700 dark:text-zinc-300 hover:bg-white dark:hover:bg-zinc-700 transition">
                    <flux:icon.arrow-left class="w-4 h-4" />
                    {{ __('Volver') }}
                </a>
            </div>
        </div>

        {{-- Filtros --}}
        <div class="w-full bg-white dark:bg-zinc-900 rounded-xl shadow-sm p-5 border border-zinc-200 dark:border-zinc-800 mb-6">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <div>
                    <label class="block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1">{{ __('Desde') }}</label>
                    <input wire:model="fecha_inicio" type="date"
                           class="w-full px-3 py-2.5 bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 transition">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1">{{ __('Hasta') }}</label>
                    <input wire:model="fecha_fin" type="date"
                           class="w-full px-3 py-2.5 bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 transition">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-500 dark:text-zinc-400 mb-1">{{ __('Tipo de personal') }}</label>
                    <select wire:model="tipo_personal"
                            class="w-full px-3 py-2.5 bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 transition">
                        <option value="">{{ __('Todos') }}</option>
                        @foreach ($tipos as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <button wire:click="generarReporte" type="button" wire:loading.attr="disabled" wire:target="generarReporte"
                            class="flex-1 flex items-center justify-center gap-2 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold rounded-lg shadow transition disabled:opacity-70">
                        <flux:icon.loading wire:loading wire:target="generarReporte" variant="mini" class="w-4 h-4" />
                        <span wire:loading.remove wire:target="generarReporte">{{ __('Generar') }}</span>
                        <span wire:loading wire:target="generarReporte">{{ __('Generando...') }}</span>
                    </button>
                    @if ($mostrandoVista)

                        <button wire:click="limpiar" type="button" title="{{ __('Limpiar') }}"
                                class="px-3 py-2.5 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-zinc-700 dark:text-zinc-300 rounded-lg transition flex items-center justify-center">
                            <flux:icon.x-mark class="w-5 h-5" />
                        </button>
                    @endif
                </div>
            </div>
        </div>

        @if ($mostrandoVista)
            @php
                $reporte = $this->reporte;
                $tot = $reporte['totales'];
                $claseEstado = [
                    'presente' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
                    'tarde' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
                    'ausente' => 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
                    'justificado' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
                    'sin_registro' => 'bg-pink-100 text-pink-700 dark:bg-pink-900/40 dark:text-pink-300',
                    'libre' => 'bg-zinc-100 dark:bg-zinc-800',
                    'futuro' => 'bg-zinc-100 dark:bg-zinc-800',
                    'pendiente' => 'bg-zinc-100 dark:bg-zinc-800',
                ];
            @endphp

            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $reporte['rango'] }}</p>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Descargar:') }}</span>
                    <a href="{{ $this->exportUrl }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold transition"
                       title="{{ __('Excel en formato calendario: una hoja por mes, resumen y detalle') }}">
                        <flux:icon.table-cells class="size-4" /> {{ __('Excel (calendario)') }}
                    </a>
                    <a href="{{ $this->pdfUrl }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 text-sm font-semibold hover:bg-zinc-50 dark:hover:bg-zinc-700 transition"
                       title="{{ __('PDF con todo el personal en un calendario por mes') }}">
                        <flux:icon.document-text class="size-4 text-red-500" /> {{ __('PDF calendario') }}
                    </a>
                    <a href="{{ $this->pdfPersonasUrl }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 text-sm font-semibold hover:bg-zinc-50 dark:hover:bg-zinc-700 transition"
                       title="{{ __('PDF con una hoja por persona y su calendario del mes') }}">
                        <flux:icon.users class="size-4 text-red-500" /> {{ __('PDF por persona') }}
                    </a>
                </div>
            </div>

            {{-- Resumen general --}}
            <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-4 mb-6">
                @php
                    $reportStats = [
                        ['label' => __('Personal'), 'value' => $tot['personal'], 'class' => 'text-zinc-900 dark:text-white'],
                        ['label' => __('Presentes'), 'value' => $tot['presentes'], 'class' => 'text-green-600 dark:text-green-400'],
                        ['label' => __('Tardanzas'), 'value' => $tot['tardanzas'], 'class' => 'text-yellow-600 dark:text-yellow-400'],
                        ['label' => __('Tiempo de tardanza'), 'value' => \App\Support\Tiempo::formato($tot['min_tardanza'], '—'), 'class' => 'text-amber-700 dark:text-amber-400 !text-xl'],
                        ['label' => __('Faltas'), 'value' => $tot['faltas'], 'class' => 'text-red-600 dark:text-red-400'],
                        ['label' => __('Justificados'), 'value' => $tot['justificados'], 'class' => 'text-blue-600 dark:text-blue-400'],
                        ['label' => __('% Asistencia'), 'value' => $tot['porcentaje'] === null ? 'â' : rtrim(rtrim(number_format($tot['porcentaje'], 1), '0'), '.').'%', 'class' => 'text-emerald-600 dark:text-emerald-400'],
                    ];
                @endphp
                @foreach ($reportStats as $stat)
                    <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-sm p-4 text-center">
                        <div class="text-2xl font-extrabold {{ $stat['class'] }}">{{ $stat['value'] }}</div>
                        <div class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">{{ $stat['label'] }}</div>
                    </div>
                @endforeach
            </div>

            {{-- Calendario general (igual al Excel y al PDF) --}}
            @foreach ($reporte['meses'] as $mes)
                <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-sm mb-6 overflow-hidden" wire:key="mes-{{ $mes['clave'] }}">
                    <div class="px-4 py-3 bg-gradient-to-r from-emerald-700 to-green-500 text-white text-sm font-semibold">{{ $mes['titulo'] }}</div>
                    <div class="overflow-x-auto">
                        <table class="text-[11px] border-collapse min-w-full">
                            <thead>
                                <tr class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400">
                                    <th class="sticky left-0 z-10 bg-zinc-50 dark:bg-zinc-800 px-3 py-2 text-left font-semibold min-w-52" rowspan="2">{{ __('Personal') }}</th>
                                    @foreach ($mes['dias'] as $d)
                                        <th class="px-0.5 pt-1.5 font-medium w-7 min-w-7 {{ $d['finde'] ? 'text-zinc-400' : '' }}">{{ $d['letra'] }}</th>
                                    @endforeach
                                    <th class="px-2 font-semibold" rowspan="2">{{ __('Asist.') }}</th>
                                    <th class="px-2 font-semibold" rowspan="2">{{ __('Tard.') }}</th>
                                    <th class="px-2 font-semibold whitespace-nowrap" rowspan="2" title="{{ __('Tiempo total de tardanza (a partir de 60 min se expresa en horas)') }}">{{ __('Tiempo tarde') }}</th>
                                    <th class="px-2 font-semibold" rowspan="2">{{ __('Faltas') }}</th>
                                    <th class="px-2 font-semibold" rowspan="2">%</th>
                                </tr>
                                <tr class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400">
                                    @foreach ($mes['dias'] as $d)
                                        <th class="px-0.5 pb-1.5 font-semibold {{ $d['finde'] ? 'text-zinc-400' : '' }}">{{ $d['dia'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($reporte['personas'] as $persona)
                                    @php
                                        $cnt = ['presente' => 0, 'tarde' => 0, 'ausente' => 0, 'sin_registro' => 0];
                                        $minMes = 0;
                                        foreach ($mes['dias'] as $d) {
                                            $e = $persona['celdas'][$d['fecha']]['estado'] ?? 'libre';
                                            if (isset($cnt[$e])) { $cnt[$e]++; }
                                            $minMes += $persona['celdas'][$d['fecha']]['min'] ?? 0;
                                        }
                                        $asis = $cnt['presente'] + $cnt['tarde'];
                                        $baseP = $asis + $cnt['ausente'] + $cnt['sin_registro'];
                                    @endphp
                                    <tr class="border-t border-zinc-100 dark:border-zinc-800" wire:key="cal-{{ $mes['clave'] }}-{{ $persona['personal_id'] }}">
                                        <td class="sticky left-0 z-10 bg-white dark:bg-zinc-900 px-3 py-1.5 whitespace-nowrap">
                                            <span class="font-mono text-zinc-400 me-1">{{ $persona['personal_id'] }}</span>
                                            <span class="font-medium text-zinc-800 dark:text-zinc-100">{{ $persona['nombre_lista'] }}</span>
                                        </td>
                                        @foreach ($mes['dias'] as $d)
                                            @php $celda = $persona['celdas'][$d['fecha']] ?? ['estado' => 'libre', 'letra' => '', 'entrada' => null, 'salida' => null, 'min' => 0]; @endphp
                                            <td class="p-0.5 text-center">
                                                <div class="h-6 flex items-center justify-center rounded font-bold {{ $claseEstado[$celda['estado']] ?? '' }}"
                                                     @if ($celda['entrada'] || $celda['salida']) title="{{ \Carbon\Carbon::parse($d['fecha'])->locale('es')->isoFormat('ddd D MMM') }}: {{ $celda['entrada'] ?? '--:--' }} â {{ $celda['salida'] ?? '--:--' }}{{ $celda['min'] ? ' (+'.\App\Support\Tiempo::formato($celda['min']).')' : '' }}" @endif>
                                                    {{ $celda['letra'] }}
                                                </div>
                                            </td>
                                        @endforeach
                                        <td class="px-2 text-center font-semibold text-zinc-700 dark:text-zinc-200">{{ $asis }}</td>
                                        <td class="px-2 text-center font-semibold text-amber-600">{{ $cnt['tarde'] }}</td>
                                        <td class="px-2 text-center font-semibold text-amber-700 dark:text-amber-400 whitespace-nowrap">{{ \App\Support\Tiempo::formato($minMes, '—') }}</td>
                                        <td class="px-2 text-center font-semibold text-red-600">{{ $cnt['ausente'] + $cnt['sin_registro'] }}</td>
                                        <td class="px-2 text-center font-bold text-zinc-800 dark:text-zinc-100">{{ $baseP > 0 ? round($asis / $baseP * 100).'%' : 'â' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach

            <div class="flex flex-wrap gap-x-4 gap-y-1 mb-6 text-xs text-zinc-600 dark:text-zinc-300">
                <span class="inline-flex items-center gap-1.5"><span class="w-5 h-5 rounded flex items-center justify-center font-bold {{ $claseEstado['presente'] }}">P</span>{{ __('Presente') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-5 h-5 rounded flex items-center justify-center font-bold {{ $claseEstado['tarde'] }}">T</span>{{ __('Tardanza') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-5 h-5 rounded flex items-center justify-center font-bold {{ $claseEstado['ausente'] }}">F</span>{{ __('Falta') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-5 h-5 rounded flex items-center justify-center font-bold {{ $claseEstado['justificado'] }}">J</span>{{ __('Justificado') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="px-1 h-5 rounded flex items-center justify-center font-bold text-[10px] {{ $claseEstado['sin_registro'] }}">SR</span>{{ __('Sin registro de marcaciÃ³n') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-5 h-5 rounded {{ $claseEstado['libre'] }}"></span>{{ __('Sin horario / dÃ­a libre') }}</span>
            </div>

            <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400 mb-3">{{ __('Detalle por persona') }}</h2>

            {{-- Bloques por persona --}}
            <div class="space-y-4">
                @forelse ($reporte['personas'] as $persona)
                    @php
                        $r = $persona['resumen'];
                        $totalDias = max($r['total_dias'], 1);
                    @endphp
                    <details class="group bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden" wire:key="persona-{{ $persona['personal_id'] }}">
                        <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-4 p-4 bg-zinc-50 dark:bg-zinc-800/60 border-b border-zinc-200 dark:border-zinc-700 group-open:border-b">
                            <div>
                                <div class="text-sm font-bold text-zinc-900 dark:text-white">{{ $persona['personal'] }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">{{ $persona['tipo'] }} · DNI {{ $persona['dni'] }}</div>
                            </div>

                            <div class="flex items-center gap-4">
                                <div class="hidden sm:flex h-2 w-40 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                                    <div class="bg-green-500" style="width: {{ $r['presentes'] / $totalDias * 100 }}%"></div>
                                    <div class="bg-yellow-500" style="width: {{ $r['tardanzas'] / $totalDias * 100 }}%"></div>
                                    <div class="bg-red-500" style="width: {{ $r['faltas'] / $totalDias * 100 }}%"></div>
                                    <div class="bg-blue-500" style="width: {{ $r['justificados'] / $totalDias * 100 }}%"></div>
                                </div>
                                <div class="flex gap-1.5">
                                    <span class="stat-pill px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-300">{{ $r['presentes'] }}</span>
                                    <span class="stat-pill px-2 py-0.5 rounded-full text-xs font-semibold bg-yellow-100 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-300">{{ $r['tardanzas'] }}</span>
                                    <span class="stat-pill px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300">{{ $r['faltas'] }}</span>
                                </div>
                                <flux:icon.chevron-down class="size-4 text-zinc-400 transition-transform group-open:rotate-180" />
                            </div>
                        </summary>

                        <div class="p-4 border-b border-zinc-200 dark:border-zinc-700 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <div class="text-xs font-semibold text-zinc-400 uppercase tracking-wide mb-2">{{ __('Datos del personal') }}</div>
                                <dl class="grid grid-cols-2 gap-x-3 gap-y-1.5 text-xs">
                                    <dt class="text-zinc-400">{{ __('DNI') }}</dt>
                                    <dd class="text-zinc-700 dark:text-zinc-300 font-mono">{{ $persona['dni'] }}</dd>
                                    <dt class="text-zinc-400">{{ __('Tipo') }}</dt>
                                    <dd class="text-zinc-700 dark:text-zinc-300">{{ $persona['tipo'] }}</dd>
                                    <dt class="text-zinc-400">{{ __('Cargo') }}</dt>
                                    <dd class="text-zinc-700 dark:text-zinc-300">{{ $persona['cargo'] ?: '—' }}</dd>
                                    <dt class="text-zinc-400">{{ __('Teléfono') }}</dt>
                                    <dd class="text-zinc-700 dark:text-zinc-300">{{ $persona['telefono'] ?: '—' }}</dd>
                                    <dt class="text-zinc-400">{{ __('Ingreso') }}</dt>
                                    <dd class="text-zinc-700 dark:text-zinc-300">{{ $persona['fecha_ingreso'] ?: '—' }}</dd>
                                </dl>
                            </div>
                            <div>
                                <div class="text-xs font-semibold text-zinc-400 uppercase tracking-wide mb-2">{{ __('Horario semanal') }}</div>
                                @if (empty($persona['horarios']))
                                    <p class="text-xs text-zinc-400">{{ __('Sin horario configurado.') }}</p>
                                @else
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($persona['horarios'] as $h)
                                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300"
                                                  title="{{ __('Tolerancia: :min min', ['min' => $h['tolerancia']]) }}">
                                                <span class="font-semibold">{{ $h['dia'] }}</span>
                                                <span class="font-mono">{{ $h['entrada'] }}–{{ $h['entrada_tarde'] ? $h['salida_manana'] : $h['salida'] }}</span>
                                                @if ($h['entrada_tarde'])
                                                    <span class="font-mono">/ {{ $h['entrada_tarde'] }}–{{ $h['salida'] }}</span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-zinc-50 dark:bg-zinc-800">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">{{ __('Día') }}</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">{{ __('Hora oficial') }}</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">{{ __('Entrada') }}</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">{{ __('Estado') }}</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">{{ __('Tardanza') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                    @foreach ($persona['filas'] as $fila)
                                        <tr wire:key="fila-{{ $persona['personal_id'] }}-{{ $fila['fecha'] }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition">
                                            <td class="px-4 py-2 text-zinc-700 dark:text-zinc-300">{{ $fila['dia_label'] }}</td>
                                            <td class="px-4 py-2 font-mono text-xs text-zinc-500">{{ $fila['hora_oficial_entrada'] }}</td>
                                            <td class="px-4 py-2 font-mono text-xs font-medium text-zinc-800 dark:text-zinc-200">{{ $fila['hora_entrada'] ?? '—' }}</td>
                                            <td class="px-4 py-2">
                                                <span @class([
                                                    'inline-flex px-2 py-0.5 rounded-full text-xs font-semibold',
                                                    'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-300' => $fila['estado'] === 'presente',
                                                    'bg-yellow-100 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-300' => $fila['estado'] === 'tarde',
                                                    'bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300' => $fila['estado'] === 'ausente',
                                                    'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300' => $fila['estado'] === 'justificado',
                                                    'bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400' => $fila['estado'] === 'sin_registro',
                                                ])>
                                                    {{ ucfirst(str_replace('_', ' ', $fila['estado'])) }}
                                                </span>
                                            </td>
                                            <td class="px-4 py-2 text-red-600 dark:text-red-400 font-semibold text-xs">{{ \App\Support\Tiempo::formato($fila['minutos_tardanza'], '—') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @empty
                    <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 px-6 py-16 text-center">
                        <flux:icon.document-magnifying-glass class="w-12 h-12 text-zinc-300 dark:text-zinc-600 mx-auto mb-3" />
                        <h3 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100 mb-1">{{ __('Sin resultados') }}</h3>
                        <p class="text-sm text-zinc-500">{{ __('No hay datos de asistencia para el rango y filtros seleccionados.') }}</p>
                    </div>
                @endforelse
            </div>
        @endif
    </div>
