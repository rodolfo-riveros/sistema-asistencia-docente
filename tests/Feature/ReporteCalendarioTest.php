<?php

use App\Models\Asistencia_personals;
use App\Models\Personal_ies;
use App\Models\User;
use App\Services\ReporteAsistenciaCalendario;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // Miércoles 20 de mayo de 2026, 10:00 (Lima)
    $this->travelTo(CarbonImmutable::parse('2026-05-20 10:00:00', 'America/Lima'));
});

function personalLunesAViernes(array $atributos = []): Personal_ies
{
    $p = Personal_ies::factory()->create($atributos + ['fecha_ingreso' => '2026-01-01']);

    foreach (range(1, 5) as $dia) {
        $p->horarios()->create(['dia_semana' => $dia, 'hora_entrada' => '07:30:00', 'hora_salida' => '15:30:00', 'tolerancia_minutos' => 10, 'activo' => true]);
    }

    return $p;
}

function asistencia(Personal_ies $p, string $fecha, string $estado, ?string $entrada = '07:25:00', ?string $salida = '15:31:00'): void
{
    Asistencia_personals::create([
        'personal_id' => $p->id, 'fecha' => $fecha, 'estado_entrada' => $estado,
        'hora_entrada_maniana' => $entrada, 'hora_salida_tarde' => $salida,
    ]);
}

function usuarioReportes(string $rol = 'Administrador'): User
{
    $u = User::factory()->create();
    $u->assignRole($rol);

    return $u;
}

test('arma el calendario por mes con el estado de cada dia', function () {
    $p = personalLunesAViernes();
    asistencia($p, '2026-05-04', 'presente');            // lunes
    asistencia($p, '2026-05-05', 'tarde', '07:50:00');    // martes, 20 min tarde
    asistencia($p, '2026-05-06', 'justificado', null, null);
    // jueves 07 y viernes 08: sin registro; sábado 09: libre

    $r = app(ReporteAsistenciaCalendario::class)->generar('2026-05-04', '2026-05-10');
    $celdas = $r['personas'][0]['celdas'];

    expect($r['meses'])->toHaveCount(1)
        ->and($r['meses'][0]['titulo'])->toBe('Mayo 2026')
        ->and($r['meses'][0]['dias'])->toHaveCount(7)
        ->and($celdas['2026-05-04']['letra'])->toBe('P')
        ->and($celdas['2026-05-05']['estado'])->toBe('tarde')
        ->and($celdas['2026-05-05']['min'])->toBe(20)
        ->and($celdas['2026-05-06']['letra'])->toBe('J')
        ->and($celdas['2026-05-07']['letra'])->toBe('SR')
        ->and($celdas['2026-05-09']['estado'])->toBe('libre')
        ->and($r['personas'][0]['resumen'])->toMatchArray([
            'presentes' => 1, 'tardanzas' => 1, 'justificados' => 1, 'sin_registro' => 2, 'min_tardanza' => 20,
        ])
        ->and($r['personas'][0]['resumen']['porcentaje'])->toBe(50.0)   // 2 de 4 (el justificado no cuenta)
        ->and($r['personas'][0]['horario_resumen'])->toBe('Lun–Vie 07:30–15:30');
});

test('los dias futuros y hoy dentro de tolerancia no cuentan como falta', function () {
    $this->travelTo(CarbonImmutable::parse('2026-05-20 07:35:00', 'America/Lima'));
    $p = personalLunesAViernes();

    $r = app(ReporteAsistenciaCalendario::class)->generar('2026-05-20', '2026-05-22');
    $celdas = $r['personas'][0]['celdas'];

    expect($celdas['2026-05-20']['estado'])->toBe('pendiente')
        ->and($celdas['2026-05-21']['estado'])->toBe('futuro')
        ->and($r['personas'][0]['resumen']['sin_registro'])->toBe(0);
});

test('un periodo que cruza de mes genera un bloque por mes con sus semanas', function () {
    personalLunesAViernes();

    $r = app(ReporteAsistenciaCalendario::class)->generar('2026-04-27', '2026-05-03');

    expect(array_column($r['meses'], 'clave'))->toBe(['2026-04', '2026-05'])
        ->and($r['meses'][0]['dias'])->toHaveCount(4)      // 27 al 30 de abril
        ->and($r['meses'][1]['dias'])->toHaveCount(3)      // 1 al 3 de mayo
        ->and($r['meses'][1]['semanas'][0][3])->toBeNull() // el jueves 30/04 no pertenece a mayo
        ->and($r['meses'][1]['semanas'][0][4]['dia'])->toBe(1);
});

test('respeta el filtro por tipo y deja fuera al personal inactivo', function () {
    personalLunesAViernes(['tipo_personal' => 'docente']);
    personalLunesAViernes(['tipo_personal' => 'auxiliar']);
    personalLunesAViernes(['activo' => false]);

    $todos = app(ReporteAsistenciaCalendario::class)->generar('2026-05-04', '2026-05-08');
    $docentes = app(ReporteAsistenciaCalendario::class)->generar('2026-05-04', '2026-05-08', 'docente');

    expect($todos['totales']['personal'])->toBe(2)->and($docentes['totales']['personal'])->toBe(1);
});

test('el excel trae una hoja de calendario por mes, resumen y detalle con colores', function () {
    $p = personalLunesAViernes(['apellido_paterno' => 'Quispe', 'apellido_materno' => 'Mamani', 'nombres' => 'Ana']);
    asistencia($p, '2026-05-04', 'presente');
    asistencia($p, '2026-05-05', 'tarde', '07:50:00');

    $respuesta = $this->actingAs(usuarioReportes())->get(route('reporte-asistencia-personal.exportar', [
        'fecha_inicio' => '2026-05-04', 'fecha_fin' => '2026-05-08',
    ]));

    $respuesta->assertOk();
    expect($respuesta->headers->get('content-type'))->toContain('spreadsheetml');

    $ruta = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    file_put_contents($ruta, $respuesta->streamedContent());
    $libro = IOFactory::load($ruta);

    expect($libro->getSheetNames())->toBe(['Calendario May 2026', 'Resumen', 'Detalle']);

    $cal = $libro->getSheetByName('Calendario May 2026');
    expect($cal->getCell('B7')->getValue())->toBe('Quispe Mamani, Ana')
        ->and($cal->getCell('D5')->getValue())->toBe('L')       // lunes
        ->and($cal->getCell('D6')->getValue())->toBe(4)
        ->and($cal->getCell('D7')->getValue())->toBe('P')
        ->and($cal->getCell('E7')->getValue())->toBe('T')
        ->and($cal->getCell('F7')->getValue())->toBe('SR')      // miércoles sin marca
        ->and($cal->getStyle('D7')->getFill()->getStartColor()->getRGB())->toBe('D1FAE5')
        ->and($cal->getStyle('E7')->getFill()->getStartColor()->getRGB())->toBe('FEF3C7');

    $detalle = $libro->getSheetByName('Detalle');
    expect($detalle->getCell('G3')->getValue())->toBe('07:50')
        ->and($detalle->getCell('I3')->getValue())->toBe('Tardanza')
        ->and($detalle->getCell('J3')->getValue())->toBe(20);
});

test('el pdf se genera en los dos formatos', function () {
    $p = personalLunesAViernes();
    asistencia($p, '2026-05-04', 'presente');

    $admin = usuarioReportes();

    foreach (['calendario', 'personas'] as $formato) {
        $respuesta = $this->actingAs($admin)->get(route('reporte-asistencia-personal.pdf', [
            'fecha_inicio' => '2026-05-04', 'fecha_fin' => '2026-05-08', 'formato' => $formato,
        ]));

        $respuesta->assertOk();
        expect($respuesta->headers->get('content-type'))->toContain('application/pdf')
            ->and(substr($respuesta->getContent(), 0, 4))->toBe('%PDF');
    }
});

test('rechaza periodos de mas de un año y rangos invertidos', function () {
    $admin = usuarioReportes();

    $this->actingAs($admin)->get(route('reporte-asistencia-personal.exportar', ['fecha_inicio' => '2024-01-01', 'fecha_fin' => '2026-01-01']))
        ->assertStatus(422);

    $this->actingAs($admin)->get(route('reporte-asistencia-personal.pdf', ['fecha_inicio' => '2026-05-10', 'fecha_fin' => '2026-05-01']))
        ->assertSessionHasErrors('fecha_fin');
});

test('sin el permiso de reportes no se descarga ni el excel ni el pdf', function () {
    $consulta = User::factory()->create();
    $consulta->givePermissionTo('asistencia.ver');

    foreach (['reporte-asistencia-personal.exportar', 'reporte-asistencia-personal.pdf'] as $ruta) {
        $this->actingAs($consulta)->get(route($ruta, ['fecha_inicio' => '2026-05-04', 'fecha_fin' => '2026-05-08']))->assertForbidden();
    }
});

test('la pagina del reporte muestra el calendario y los enlaces de descarga', function () {
    $p = personalLunesAViernes(['apellido_paterno' => 'Quispe']);
    asistencia($p, '2026-05-04', 'presente');

    Livewire::actingAs(usuarioReportes())->test('pages::asistencia-personal.reporte')
        ->set('fecha_inicio', '2026-05-04')
        ->set('fecha_fin', '2026-05-08')
        ->call('generarReporte')
        ->assertSee('Mayo 2026')
        ->assertSee('Quispe')
        ->assertSee('Excel (calendario)')
        ->assertSee('PDF por persona')
        ->assertSee('formato=personas', false);
});
