<?php

use App\Models\Asistencia_personals;
use App\Models\Personal_ies;
use App\Services\ReporteAsistenciaCalendario;
use App\Support\Tiempo;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use PhpOffice\PhpSpreadsheet\IOFactory;

test('los minutos se expresan en horas a partir de 60', function (int $minutos, string $esperado) {
    expect(Tiempo::formato($minutos))->toBe($esperado);
})->with([
    [0, '0 min'],
    [1, '1 min'],
    [45, '45 min'],
    [59, '59 min'],
    [60, '1 h'],
    [65, '1 h 05 min'],
    [90, '1 h 30 min'],
    [120, '2 h'],
    [1500, '25 h'],
    [1505, '25 h 05 min'],
]);

test('sin tardanza se puede mostrar un texto alterno y las horas decimales sirven para la tarifa', function () {
    expect(Tiempo::formato(0, '—'))->toBe('—')
        ->and(Tiempo::formato(null, ''))->toBe('')
        ->and(Tiempo::horasDecimales(90))->toBe(1.5)
        ->and(Tiempo::horasDecimales(65))->toBe(1.08);
});

test('el excel resume la tardanza en horas y minutos y en horas decimales para pagos', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-05-20 10:00:00', 'America/Lima'));

    $p = Personal_ies::factory()->create(['fecha_ingreso' => '2026-01-01']);
    foreach (range(1, 5) as $dia) {
        $p->horarios()->create(['dia_semana' => $dia, 'hora_entrada' => '07:30:00', 'hora_salida' => '15:30:00', 'tolerancia_minutos' => 10, 'activo' => true]);
    }
    // lunes 40 min tarde + martes 25 min tarde = 65 min = 1 h 05 min
    Asistencia_personals::create(['personal_id' => $p->id, 'fecha' => '2026-05-04', 'estado_entrada' => 'tarde', 'hora_entrada_maniana' => '08:10:00']);
    Asistencia_personals::create(['personal_id' => $p->id, 'fecha' => '2026-05-05', 'estado_entrada' => 'tarde', 'hora_entrada_maniana' => '07:55:00']);

    $reporte = app(ReporteAsistenciaCalendario::class)->generar('2026-05-04', '2026-05-05');
    expect($reporte['personas'][0]['resumen']['min_tardanza'])->toBe(65);

    $admin = \App\Models\User::factory()->create();
    $admin->assignRole('Administrador');

    $ruta = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    file_put_contents($ruta, $this->actingAs($admin)->get(route('reporte-asistencia-personal.exportar', ['fecha_inicio' => '2026-05-04', 'fecha_fin' => '2026-05-05']))->streamedContent());
    $libro = IOFactory::load($ruta);

    $resumen = $libro->getSheetByName('Resumen');
    expect($resumen->getCell('M5')->getValue())->toBe('Tiempo de tardanza')
        ->and($resumen->getCell('M6')->getValue())->toBe('1 h 05 min')
        ->and($resumen->getCell('N6')->getValue())->toBe(1.08);

    $detalle = $libro->getSheetByName('Detalle');
    expect($detalle->getCell('J2')->getValue())->toBe(40)
        ->and($detalle->getCell('K2')->getValue())->toBe('40 min');
});
