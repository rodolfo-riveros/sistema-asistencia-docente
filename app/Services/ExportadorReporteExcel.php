<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Support\Tiempo;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel del reporte de asistencia con formato de calendario:
 *  - Una hoja por mes: personas en filas, días en columnas, cada celda con su estado y coloreada.
 *  - "Resumen": totales y porcentajes por persona.
 *  - "Detalle": una fila por persona y día con horas de entrada y salida.
 */
class ExportadorReporteExcel
{
    private const VERDE = '047857';

    private const COLORES = [
        'presente' => ['fondo' => 'D1FAE5', 'texto' => '047857'],
        'tarde' => ['fondo' => 'FEF3C7', 'texto' => 'B45309'],
        'ausente' => ['fondo' => 'FEE2E2', 'texto' => 'B91C1C'],
        'justificado' => ['fondo' => 'DBEAFE', 'texto' => '1D4ED8'],
        'sin_registro' => ['fondo' => 'FCE7F3', 'texto' => '9D174D'],
    ];

    private const FINDE = 'E5E7EB';

    /**
     * @param  array<string,mixed>  $reporte  salida de ReporteAsistenciaCalendario::generar()
     */
    public function generar(array $reporte): Spreadsheet
    {
        $libro = new Spreadsheet;
        $libro->getProperties()->setCreator(SiteSetting::current()->display_name)->setTitle('Reporte de asistencia del personal');

        $libro->removeSheetByIndex(0);

        foreach ($reporte['meses'] as $mes) {
            $this->hojaCalendario($libro->createSheet(), $reporte, $mes);
        }

        $this->hojaResumen($libro->createSheet(), $reporte);
        $this->hojaDetalle($libro->createSheet(), $reporte);

        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    // ── Hoja por mes (calendario) ────────────────────────────────────────────

    /**
     * @param  array<string,mixed>  $reporte
     * @param  array<string,mixed>  $mes
     */
    private function hojaCalendario(Worksheet $hoja, array $reporte, array $mes): void
    {
        $hoja->setTitle(mb_substr('Calendario '.$mes['corto'], 0, 31));
        $hoja->setShowGridlines(false);

        $dias = $mes['dias'];
        $primeraDia = 4;                                    // D
        $ultimaDia = $primeraDia + count($dias) - 1;
        $totales = ['Asist.', 'Tard.', 'Faltas', 'Just.', 'S/R', 'Tiempo tarde', '% Asist.'];
        $primeraTotal = $ultimaDia + 1;
        $ultimaCol = $ultimaDia + count($totales);
        $letraUltima = Coordinate::stringFromColumnIndex($ultimaCol);

        // Título
        $hoja->setCellValue('A1', mb_strtoupper(SiteSetting::current()->display_name));
        $hoja->setCellValue('A2', 'REPORTE DE ASISTENCIA DEL PERSONAL — '.mb_strtoupper($mes['titulo']));
        $hoja->setCellValue('A3', 'Período del reporte: '.$reporte['rango'].'    ·    Generado: '.$reporte['generado']);
        foreach ([1 => 15, 2 => 12, 3 => 9] as $fila => $tamano) {
            $hoja->mergeCells("A{$fila}:{$letraUltima}{$fila}");
            $hoja->getStyle("A{$fila}")->getFont()->setBold($fila < 3)->setSize($tamano)->getColor()->setRGB($fila === 3 ? '6B7280' : self::VERDE);
        }

        // Encabezados (filas 5 y 6)
        $hoja->setCellValue('A5', 'ID');
        $hoja->setCellValue('B5', 'Apellidos y nombres');
        $hoja->setCellValue('C5', 'Tipo');
        foreach (['A', 'B', 'C'] as $col) {
            $hoja->mergeCells("{$col}5:{$col}6");
        }

        foreach ($dias as $i => $d) {
            $col = Coordinate::stringFromColumnIndex($primeraDia + $i);
            $hoja->setCellValue("{$col}5", $d['letra']);
            $hoja->setCellValue("{$col}6", $d['dia']);
            $hoja->getColumnDimension($col)->setWidth(4.3);
        }

        foreach ($totales as $i => $titulo) {
            $col = Coordinate::stringFromColumnIndex($primeraTotal + $i);
            $hoja->setCellValue("{$col}5", $titulo);
            $hoja->mergeCells("{$col}5:{$col}6");
            $hoja->getColumnDimension($col)->setWidth($i >= 5 ? 11 : 7);
        }

        $hoja->getStyle("A5:{$letraUltima}6")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 9],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::VERDE]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
        ]);

        foreach ($dias as $i => $d) {
            if ($d['finde']) {
                $col = Coordinate::stringFromColumnIndex($primeraDia + $i);
                $hoja->getStyle("{$col}5:{$col}6")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('6B7280');
            }
        }

        $hoja->getColumnDimension('A')->setWidth(5);
        $hoja->getColumnDimension('B')->setWidth(36);
        $hoja->getColumnDimension('C')->setWidth(17);
        $hoja->getRowDimension(5)->setRowHeight(16);
        $hoja->getRowDimension(6)->setRowHeight(16);

        // Cuerpo
        $fila = 7;
        foreach ($reporte['personas'] as $persona) {
            $hoja->setCellValue("A{$fila}", $persona['personal_id']);
            $hoja->setCellValue("B{$fila}", $persona['nombre_lista']);
            $hoja->setCellValue("C{$fila}", $persona['tipo']);

            $r = $persona['resumen'];
            $mesR = ['presentes' => 0, 'tardanzas' => 0, 'faltas' => 0, 'justificados' => 0, 'sin_registro' => 0, 'min' => 0];

            foreach ($dias as $i => $d) {
                $col = Coordinate::stringFromColumnIndex($primeraDia + $i);
                $celda = $persona['celdas'][$d['fecha']] ?? ['estado' => 'libre', 'letra' => '', 'min' => 0];
                $estilo = self::COLORES[$celda['estado']] ?? null;

                if ($celda['letra'] !== '') {
                    $hoja->setCellValue("{$col}{$fila}", $celda['letra']);
                }

                if ($estilo) {
                    $hoja->getStyle("{$col}{$fila}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 8, 'color' => ['rgb' => $estilo['texto']]],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $estilo['fondo']]],
                    ]);
                } elseif ($d['finde'] || $celda['estado'] === 'libre') {
                    $hoja->getStyle("{$col}{$fila}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::FINDE);
                }

                match ($celda['estado']) {
                    'presente' => $mesR['presentes']++,
                    'tarde' => $mesR['tardanzas']++,
                    'ausente' => $mesR['faltas']++,
                    'justificado' => $mesR['justificados']++,
                    'sin_registro' => $mesR['sin_registro']++,
                    default => null,
                };
                $mesR['min'] += $celda['min'] ?? 0;
            }

            $asistio = $mesR['presentes'] + $mesR['tardanzas'];
            $base = $asistio + $mesR['faltas'] + $mesR['sin_registro'];
            $porc = $base > 0 ? round($asistio / $base * 100, 1) : null;

            $valores = [$asistio, $mesR['tardanzas'], $mesR['faltas'], $mesR['justificados'], $mesR['sin_registro'], Tiempo::formato($mesR['min'], '—'), $porc === null ? '—' : $porc / 100];
            foreach ($valores as $i => $v) {
                $hoja->setCellValue(Coordinate::stringFromColumnIndex($primeraTotal + $i).$fila, $v);
            }

            $colPorc = Coordinate::stringFromColumnIndex($ultimaCol);
            if ($porc !== null) {
                $hoja->getStyle("{$colPorc}{$fila}")->getNumberFormat()->setFormatCode('0.0%');
                $this->colorPorcentaje($hoja, "{$colPorc}{$fila}", $porc);
            }

            $hoja->getStyle("{$letraUltima}{$fila}")->getFont()->setBold(true);
            $fila++;
        }

        $ultimaFila = $fila - 1;

        if ($ultimaFila >= 7) {
            $hoja->getStyle("A7:{$letraUltima}{$ultimaFila}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'font' => ['size' => 9],
            ]);
            $hoja->getStyle("A7:A{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $hoja->getStyle(Coordinate::stringFromColumnIndex($primeraDia)."7:{$letraUltima}{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            for ($f = 7; $f <= $ultimaFila; $f++) {
                $hoja->getRowDimension($f)->setRowHeight(17);
                if ($f % 2 === 0) {
                    $hoja->getStyle("A{$f}:C{$f}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F9FAFB');
                }
            }
        } else {
            $hoja->setCellValue('A7', 'No hay personal con horario en este período.');
            $ultimaFila = 7;
        }

        $this->leyenda($hoja, $ultimaFila + 2, $letraUltima);

        $hoja->freezePane('D7');
        $hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $hoja->getSheetView()->setZoomScale(100);
        $hoja->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(5, 6);
        $hoja->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
        $hoja->getPageSetup()->setFitToPage(true);
    }

    private function leyenda(Worksheet $hoja, int $fila, string $letraUltima): void
    {
        $hoja->setCellValue("B{$fila}", 'Leyenda');
        $hoja->getStyle("B{$fila}")->getFont()->setBold(true)->setSize(9);

        $items = [
            'presente' => 'P = Presente (a tiempo)',
            'tarde' => 'T = Tardanza',
            'ausente' => 'F = Falta',
            'justificado' => 'J = Justificado',
            'sin_registro' => 'SR = Sin registro de marcación',
        ];

        $f = $fila + 1;
        foreach ($items as $estado => $texto) {
            $hoja->setCellValue("C{$f}", explode(' = ', $texto)[0]);
            $hoja->getStyle("C{$f}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 8, 'color' => ['rgb' => self::COLORES[$estado]['texto']]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::COLORES[$estado]['fondo']]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $hoja->setCellValue("D{$f}", explode(' = ', $texto)[1]);
            $hoja->getStyle("D{$f}")->getFont()->setSize(9);
            $f++;
        }

        $hoja->getStyle("C{$f}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::FINDE);
        $hoja->setCellValue("D{$f}", 'Sin horario / día libre / aún no corresponde');
        $hoja->getStyle("D{$f}")->getFont()->setSize(9);
        $f++;
        $hoja->setCellValue("D{$f}", '% Asist. = (presentes + tardanzas) ÷ (presentes + tardanzas + faltas + sin registro). Los justificados no cuentan en contra.');
        $hoja->getStyle("D{$f}")->getFont()->setSize(8)->getColor()->setRGB('6B7280');
        $f++;
        $hoja->setCellValue("D{$f}", 'Tiempo tarde = suma de los minutos de tardanza (hora de entrada real − hora oficial). Desde 60 min se expresa en horas, p. ej. 1 h 05 min.');
        $hoja->getStyle("D{$f}")->getFont()->setSize(8)->getColor()->setRGB('6B7280');
    }

    // ── Resumen ──────────────────────────────────────────────────────────────

    /**
     * @param  array<string,mixed>  $reporte
     */
    private function hojaResumen(Worksheet $hoja, array $reporte): void
    {
        $hoja->setTitle('Resumen');
        $hoja->setShowGridlines(false);

        $hoja->setCellValue('A1', mb_strtoupper(SiteSetting::current()->display_name));
        $hoja->setCellValue('A2', 'RESUMEN DE ASISTENCIA POR PERSONA');
        $hoja->setCellValue('A3', 'Período: '.$reporte['rango']);
        $hoja->mergeCells('A1:P1');
        $hoja->mergeCells('A2:P2');
        $hoja->mergeCells('A3:P3');
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(15)->getColor()->setRGB(self::VERDE);
        $hoja->getStyle('A2')->getFont()->setBold(true)->setSize(12);
        $hoja->getStyle('A3')->getFont()->setSize(9)->getColor()->setRGB('6B7280');

        $cabecera = ['ID', 'Apellidos y nombres', 'DNI', 'Tipo', 'Cargo', 'Horario', 'Días prog.', 'Presentes', 'Tardanzas', 'Faltas', 'Justificados', 'Sin registro', 'Tiempo de tardanza', 'Horas de tardanza (decimal)', '% Asistencia', '% Puntualidad'];
        foreach ($cabecera as $i => $titulo) {
            $hoja->setCellValue([$i + 1, 5], $titulo);
        }
        $this->estiloCabecera($hoja, 'A5:P5');

        $fila = 6;
        foreach ($reporte['personas'] as $p) {
            $r = $p['resumen'];
            $hoja->fromArray([
                $p['personal_id'], $p['nombre_lista'], $p['dni'], $p['tipo'], $p['cargo'], $p['horario_resumen'],
                $r['total_dias'], $r['presentes'], $r['tardanzas'], $r['faltas'], $r['justificados'], $r['sin_registro'], Tiempo::formato($r['min_tardanza'], '—'), Tiempo::horasDecimales($r['min_tardanza']),
                $r['porcentaje'] === null ? '—' : $r['porcentaje'] / 100,
                $r['puntualidad'] === null ? '—' : $r['puntualidad'] / 100,
            ], null, "A{$fila}");

            $hoja->getCell("C{$fila}")->setValueExplicit((string) $p['dni'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);

            $hoja->getStyle("N{$fila}")->getNumberFormat()->setFormatCode('0.00');
            foreach (['O', 'P'] as $col) {
                $hoja->getStyle("{$col}{$fila}")->getNumberFormat()->setFormatCode('0.0%');
            }
            if ($r['porcentaje'] !== null) {
                $this->colorPorcentaje($hoja, "O{$fila}", $r['porcentaje']);
            }
            $fila++;
        }

        $t = $reporte['totales'];
        $hoja->fromArray([
            '', 'TOTAL ('.$t['personal'].' personas)', '', '', '', '',
            $t['presentes'] + $t['tardanzas'] + $t['faltas'] + $t['justificados'] + $t['sin_registro'],
            $t['presentes'], $t['tardanzas'], $t['faltas'], $t['justificados'], $t['sin_registro'], Tiempo::formato($t['min_tardanza'], '—'), Tiempo::horasDecimales($t['min_tardanza']),
            $t['porcentaje'] === null ? '—' : $t['porcentaje'] / 100, '',
        ], null, "A{$fila}");
        $hoja->getStyle("N{$fila}")->getNumberFormat()->setFormatCode('0.00');
        $hoja->getStyle("O{$fila}")->getNumberFormat()->setFormatCode('0.0%');
        $hoja->getStyle("A{$fila}:P{$fila}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'ECFDF5']],
        ]);

        $hoja->getStyle("A6:P{$fila}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
            'font' => ['size' => 9],
        ]);
        $hoja->getStyle("G6:P{$fila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $hoja->getStyle("A6:A{$fila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        foreach (['A' => 5, 'B' => 34, 'C' => 11, 'D' => 18, 'E' => 18, 'F' => 30, 'G' => 9, 'H' => 10, 'I' => 10, 'J' => 8, 'K' => 12, 'L' => 12, 'M' => 16, 'N' => 14, 'O' => 13, 'P' => 14] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }

        $hoja->freezePane('C6');
        $hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $hoja->getPageSetup()->setFitToPage(true);
    }

    // ── Detalle ──────────────────────────────────────────────────────────────

    /**
     * @param  array<string,mixed>  $reporte
     */
    private function hojaDetalle(Worksheet $hoja, array $reporte): void
    {
        $hoja->setTitle('Detalle');

        $cabecera = ['Fecha', 'Día', 'ID', 'Apellidos y nombres', 'Tipo', 'Horario oficial', 'Entrada', 'Salida', 'Estado', 'Min. tardanza', 'Tiempo de tardanza', 'Observación'];
        foreach ($cabecera as $i => $titulo) {
            $hoja->setCellValue([$i + 1, 1], $titulo);
        }
        $this->estiloCabecera($hoja, 'A1:L1');

        $fila = 2;
        foreach ($reporte['personas'] as $p) {
            foreach ($p['filas'] as $f) {
                $hoja->fromArray([
                    \Carbon\CarbonImmutable::parse($f['fecha'])->format('d/m/Y'),
                    $f['dia_semana'],
                    $p['personal_id'],
                    $p['nombre_lista'],
                    $p['tipo'],
                    $f['hora_oficial_entrada'] ? $f['hora_oficial_entrada'].'–'.$f['hora_oficial_salida'] : '—',
                    $f['hora_entrada'] ?? '',
                    $f['hora_salida'] ?? '',
                    ReporteAsistenciaCalendario::NOMBRES[$f['estado']] ?? $f['estado'],
                    $f['minutos_tardanza'] ?: '',
                    Tiempo::formato($f['minutos_tardanza'], ''),
                    $f['observacion'] ?? '',
                ], null, "A{$fila}");

                $estilo = self::COLORES[$f['estado']] ?? null;
                if ($estilo) {
                    $hoja->getStyle("I{$fila}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => $estilo['texto']]],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $estilo['fondo']]],
                    ]);
                }
                $fila++;
            }
        }

        if ($fila > 2) {
            $hoja->getStyle('A2:L'.($fila - 1))->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E5E7EB']]],
                'font' => ['size' => 9],
            ]);
            $hoja->getStyle('A2:C'.($fila - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $hoja->getStyle('F2:K'.($fila - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $hoja->setAutoFilter('A1:L'.($fila - 1));
        }

        foreach (['A' => 11, 'B' => 6, 'C' => 5, 'D' => 34, 'E' => 18, 'F' => 14, 'G' => 9, 'H' => 9, 'I' => 14, 'J' => 12, 'K' => 18, 'L' => 40] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }

        $hoja->freezePane('A2');
        $hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        $hoja->getPageSetup()->setFitToPage(true);
        $hoja->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 1);
    }

    // ── Estilos compartidos ──────────────────────────────────────────────────

    private function estiloCabecera(Worksheet $hoja, string $rango): void
    {
        $hoja->getStyle($rango)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 9],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::VERDE]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
    }

    private function colorPorcentaje(Worksheet $hoja, string $celda, float $porcentaje): void
    {
        [$fondo, $texto] = match (true) {
            $porcentaje >= EstadisticasAsistencia::META_ASISTENCIA => ['D1FAE5', '047857'],
            $porcentaje >= 85 => ['FEF3C7', 'B45309'],
            default => ['FEE2E2', 'B91C1C'],
        };

        $hoja->getStyle($celda)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => $texto]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fondo]],
        ]);
    }
}
