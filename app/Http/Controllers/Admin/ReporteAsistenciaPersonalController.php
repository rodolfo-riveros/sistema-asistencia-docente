<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Personal_ies;
use App\Models\SiteSetting;
use App\Services\ExportadorReporteExcel;
use App\Services\ReporteAsistenciaCalendario;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descargas del reporte de asistencia en formato calendario (Excel y PDF).
 */
class ReporteAsistenciaPersonalController extends Controller
{
    /** Máximo de días por reporte (un año) para no generar archivos gigantes. */
    private const MAX_DIAS = 366;

    /** PDF: "calendario" = todo el personal en una matriz por mes; "personas" = una ficha con calendario por persona. */
    public function pdf(Request $request)
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $reporte = $this->reporte($request);
        $formato = $request->input('formato') === 'personas' ? 'personas' : 'calendario';
        $ajustes = SiteSetting::current();

        $pdf = Pdf::loadView('pdf.reporte-asistencia', [
            'reporte' => $reporte,
            'formato' => $formato,
            'institucion' => $ajustes->display_name,
            'logo' => $this->logoParaPdf($ajustes),
            'filtro' => $this->textoFiltro($request),
        ])
            ->setPaper('a4', $formato === 'personas' ? 'portrait' : 'landscape')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);

        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 80, $canvas->get_height() - 22, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7, [0.42, 0.45, 0.5]);
        $canvas->page_text(26, $canvas->get_height() - 22, $ajustes->display_name.' · Reporte de asistencia del personal', $fuente, 7, [0.42, 0.45, 0.5]);

        return $pdf->stream($this->nombreArchivo($reporte, 'pdf'));
    }

    /** Excel con una hoja de calendario por mes, más "Resumen" y "Detalle". */
    public function excel(Request $request): StreamedResponse
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $reporte = $this->reporte($request);
        $libro = app(ExportadorReporteExcel::class)->generar($reporte);

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, $this->nombreArchivo($reporte, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function reporte(Request $request): array
    {
        $datos = $request->validate([
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
            'tipo_personal' => 'nullable|string|max:30',
            'personal_id' => 'nullable|integer',
        ]);

        $dias = CarbonImmutable::parse($datos['fecha_inicio'])->diffInDays(CarbonImmutable::parse($datos['fecha_fin']));
        abort_if($dias >= self::MAX_DIAS, 422, 'El período no puede superar un año. Reduce el rango de fechas.');

        return app(ReporteAsistenciaCalendario::class)->generar(
            $datos['fecha_inicio'],
            $datos['fecha_fin'],
            $datos['tipo_personal'] ?? null,
            isset($datos['personal_id']) ? (int) $datos['personal_id'] : null,
        );
    }

    private function textoFiltro(Request $request): ?string
    {
        $partes = [];

        if ($request->filled('tipo_personal')) {
            $partes[] = 'Tipo: '.(new Personal_ies(['tipo_personal' => $request->tipo_personal]))->tipo_personal_label;
        }

        if ($request->filled('personal_id')) {
            $persona = Personal_ies::find($request->integer('personal_id'));
            $partes[] = 'Personal: '.($persona?->nombre_completo ?? '#'.$request->integer('personal_id'));
        }

        return $partes ? implode(' · ', $partes) : null;
    }

    /** @param  array<string,mixed>  $reporte */
    private function nombreArchivo(array $reporte, string $extension): string
    {
        return "reporte-asistencia-{$reporte['inicio']}-al-{$reporte['fin']}.{$extension}";
    }

    /** El PDF no puede leer URLs: se incrusta el logo como data URI (solo formatos que dompdf soporta). */
    private function logoParaPdf(SiteSetting $ajustes): ?string
    {
        if (! $ajustes->logo_path) {
            return null;
        }

        $ruta = storage_path('app/public/'.$ajustes->logo_path);
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'svg' => 'image/svg+xml'][strtolower(pathinfo($ruta, PATHINFO_EXTENSION))] ?? null;

        if (! $mime || ! is_file($ruta)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($ruta));
    }
}
