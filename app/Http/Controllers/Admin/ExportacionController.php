<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HorarioPersonals;
use App\Models\Personal_ies;
use App\Services\ImportadorPersonal;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descargas masivas en CSV (se abre directo en Excel: UTF-8 con BOM y separador ";").
 */
class ExportacionController extends Controller
{
    /** Listado de personal con su horario semanal. */
    public function personal(Request $request): StreamedResponse
    {
        $personal = Personal_ies::query()
            ->with(['horarios' => fn ($q) => $q->activos()->orderBy('dia_semana')])
            ->when($request->search, fn ($q, $s) => $q->where(function ($q) use ($s) {
                $q->where('nombres', 'like', "%{$s}%")
                    ->orWhere('apellido_paterno', 'like', "%{$s}%")
                    ->orWhere('apellido_materno', 'like', "%{$s}%")
                    ->orWhere('dni', 'like', "%{$s}%");
            }))
            ->when($request->tipo, fn ($q, $t) => $q->where('tipo_personal', $t))
            ->when($request->filled('activo'), fn ($q) => $q->where('activo', (bool) $request->activo))
            ->orderBy('id')
            ->get();

        $cabecera = ['ID', 'DNI', 'Apellido paterno', 'Apellido materno', 'Nombres', 'Tipo', 'Cargo', 'Teléfono', 'Fecha de ingreso', 'Estado'];
        foreach (HorarioPersonals::DIAS as $dia) {
            $cabecera[] = $dia;
        }

        return $this->csv('personal-'.now()->format('Y-m-d').'.csv', $cabecera, function () use ($personal) {
            foreach ($personal as $p) {
                $fila = [
                    $p->id,
                    $p->dni,
                    $p->apellido_paterno,
                    $p->apellido_materno,
                    $p->nombres,
                    $p->tipo_personal_label,
                    $p->cargo,
                    $p->telefono,
                    $p->fecha_ingreso?->format('d/m/Y'),
                    $p->activo ? 'Activo' : 'Inactivo',
                ];

                foreach (array_keys(HorarioPersonals::DIAS) as $dia) {
                    $h = $p->horarios->firstWhere('dia_semana', $dia);
                    $fila[] = $h ? $this->textoHorario($h) : '';
                }

                yield $fila;
            }
        });
    }

    /** Plantilla de ejemplo para la carga masiva de personal y horarios. */
    public function plantilla(): StreamedResponse
    {
        $filas = ImportadorPersonal::plantilla();
        $cabecera = array_shift($filas);

        return $this->csv('plantilla-importar-personal.csv', $cabecera, function () use ($filas) {
            yield from $filas;
        });
    }

    private function textoHorario(HorarioPersonals $h): string
    {
        $entrada = substr($h->hora_entrada, 0, 5);
        $salida = substr($h->hora_salida, 0, 5);

        if ($h->esDobleJornada()) {
            return $entrada.'-'.substr($h->hora_salida_maniana, 0, 5).' / '.substr($h->hora_entrada_tarde, 0, 5).'-'.$salida;
        }

        return $entrada.'-'.$salida;
    }

    private function csv(string $nombre, array $cabecera, callable $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($cabecera, $filas) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $cabecera, ';');

            foreach ($filas() as $fila) {
                fputcsv($salida, $this->protegerFormulas($fila), ';');
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita que un valor que empiece con = + - @ se ejecute como fórmula al abrirlo en Excel. */
    private function protegerFormulas(array $fila): array
    {
        return array_map(function ($valor) {
            if (is_string($valor) && $valor !== '' && str_contains('=+-@', $valor[0]) && ! preg_match('/^-?\d+([.,]\d+)?$/', $valor)) {
                return "'".$valor;
            }

            return $valor;
        }, $fila);
    }
}
