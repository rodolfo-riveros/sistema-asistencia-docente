<?php

use App\Models\Asistencia_personals;
use App\Models\Personal_ies;
use App\Models\SiteSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const TOKEN_PRUEBA = '123456:ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Http::preventStrayRequests();
    aLas('08:00:00');
    SiteSetting::current()->update(['telegram_activo' => true, 'telegram_token' => TOKEN_PRUEBA, 'telegram_chat_id' => '555']);
});

// Miércoles 6 de mayo de 2026.
function aLas(string $hora): void
{
    test()->travelTo(CarbonImmutable::parse("2026-05-06 {$hora}", 'America/Lima'));
}

function telegramResponde(): void
{
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
}

function personaConTurno(array $persona = [], array $horario = []): Personal_ies
{
    $p = Personal_ies::factory()->create($persona + ['fecha_ingreso' => '2026-01-01']);
    $p->horarios()->create($horario + ['dia_semana' => 3, 'hora_entrada' => '07:30:00', 'hora_salida' => '15:30:00', 'activo' => true]);

    return $p;
}

function registrarHoy(Personal_ies $p, array $datos): void
{
    Asistencia_personals::updateOrCreate(['personal_id' => $p->id, 'fecha' => '2026-05-06'], $datos);
}

/** @return list<string> textos enviados */
function textosEnviados(): array
{
    return Http::recorded()->map(fn (array $par) => $par[0]['text'])->values()->all();
}

test('la tardanza marcada en el biometrico se avisa una sola vez', function () {
    telegramResponde();
    $p = personaConTurno(['nombres' => 'Ana <b>', 'apellido_paterno' => 'Rojas']);

    $this->postJson("/api/asistencia-personal-biometrico/notificar/{$p->id}", ['fecha_hora' => '2026-05-06 07:50:00'])->assertCreated();

    $this->artisan('asistencia:avisar-telegram')->assertSuccessful();
    $this->artisan('asistencia:avisar-telegram')->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'bot'.TOKEN_PRUEBA.'/sendMessage')
        && $r['chat_id'] === '555'
        && str_contains($r['text'], 'Tardanza')
        && str_contains($r['text'], 'Ana &lt;b&gt; Rojas')
        && str_contains($r['text'], 'Entrada 07:30, marcó 07:50 (20 min tarde)'));
});

test('la falta se avisa al pasar la espera y no antes', function () {
    telegramResponde();
    personaConTurno();

    aLas('09:00:00');
    $this->artisan('asistencia:avisar-telegram');
    Http::assertNothingSent();

    aLas('09:01:00');
    $this->artisan('asistencia:avisar-telegram');
    aLas('09:02:00');
    $this->artisan('asistencia:avisar-telegram');

    expect(textosEnviados())->toHaveCount(1)
        ->and(textosEnviados()[0])->toContain('Falta')->toContain('07:30')->toContain('nadie tiene marcación');
});

test('no avisa a quien no corresponde', function (Closure $preparar) {
    telegramResponde();
    aLas('12:00:00');
    $preparar();

    $this->artisan('asistencia:avisar-telegram')->assertSuccessful();

    Http::assertNothingSent();
})->with([
    'puntual' => fn () => registrarHoy(personaConTurno(), ['hora_entrada_maniana' => '07:20:00', 'estado_entrada' => 'presente']),
    'justificado' => fn () => registrarHoy(personaConTurno(), ['estado_entrada' => 'justificado']),
    'sin horario hoy' => fn () => personaConTurno([], ['dia_semana' => 4]),
    'horario inactivo' => fn () => personaConTurno([], ['activo' => false]),
    'inactivo' => fn () => personaConTurno(['activo' => false]),
    'aun no ingresa' => fn () => personaConTurno(['fecha_ingreso' => '2026-06-01']),
    'no es docente' => fn () => personaConTurno(['tipo_personal' => 'limpieza']),
    'avisos apagados' => function () {
        personaConTurno();
        SiteSetting::current()->update(['telegram_activo' => false]);
    },
    'faltas apagadas' => function () {
        personaConTurno();
        SiteSetting::current()->update(['telegram_avisar_faltas' => false]);
    },
]);

test('la falta registrada a mano se avisa de inmediato', function () {
    telegramResponde();
    registrarHoy(personaConTurno(), ['estado_entrada' => 'ausente']);

    $this->artisan('asistencia:avisar-telegram');

    expect(textosEnviados())->toHaveCount(1)->and(textosEnviados()[0])->toContain('Falta');
});

test('en doble jornada cada turno se avisa por separado', function () {
    telegramResponde();
    $turnos = ['hora_salida_maniana' => '12:00:00', 'hora_entrada_tarde' => '14:00:00', 'hora_salida' => '18:00:00'];
    $tarde = personaConTurno([], $turnos);
    $falta = personaConTurno([], $turnos);
    registrarHoy($tarde, ['hora_entrada_maniana' => '07:30:00', 'estado_entrada' => 'presente', 'hora_entrada_tarde' => '14:10:00', 'estado_entrada_tarde' => 'tarde']);
    registrarHoy($falta, ['hora_entrada_maniana' => '07:30:00', 'estado_entrada' => 'presente']);

    aLas('15:31:00');
    $this->artisan('asistencia:avisar-telegram');

    expect(textosEnviados())->toHaveCount(2)
        ->and(textosEnviados()[0])->toContain('Tardanza')->toContain('turno tarde')->toContain('10 min tarde')
        ->and(textosEnviados()[1])->toContain('Falta')->toContain('turno tarde')->toContain('14:00');
});

test('si telegram falla el aviso se reintenta en la siguiente revision', function () {
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false, 'description' => 'Too Many Requests'], 429)
        ->push(['ok' => true, 'result' => []])]);
    personaConTurno();
    aLas('10:00:00');

    $this->artisan('asistencia:avisar-telegram')->assertFailed();
    $this->assertDatabaseCount('avisos_telegram', 0);

    $this->artisan('asistencia:avisar-telegram')->assertSuccessful();
    $this->assertDatabaseCount('avisos_telegram', 1);
});

test('muchos avisos se agrupan en mensajes que telegram acepta', function () {
    telegramResponde();
    foreach (range(1, 45) as $i) {
        personaConTurno(['nombres' => str_repeat('N', 50)]);
    }
    aLas('10:00:00');

    $this->artisan('asistencia:avisar-telegram');

    expect(textosEnviados())->toHaveCount(3);
    foreach (textosEnviados() as $texto) {
        expect(mb_strlen($texto))->toBeLessThan(4096);
    }
    $this->assertDatabaseCount('avisos_telegram', 45);
});

test('la configuracion detecta el chat y guarda el token cifrado sin mostrarlo', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => [
        ['message' => ['chat' => ['id' => 111, 'first_name' => 'Otro']]],
        ['message' => ['chat' => ['id' => -100222, 'title' => 'Dirección']]],
    ]])]);
    $admin = User::factory()->create();
    $admin->assignRole('Administrador');
    $nuevo = '999:'.str_repeat('z', 35);

    Livewire::actingAs($admin)->test('pages::configuracion.telegram')
        ->assertDontSee(TOKEN_PRUEBA)
        ->set('token', $nuevo)
        ->call('detectarChat')
        ->assertSet('chat_id', '-100222')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('token', '');

    expect(SiteSetting::current()->telegram_token)->toBe($nuevo)
        ->and(SiteSetting::current()->telegram_chat_id)->toBe('-100222')
        ->and(DB::table('site_settings')->value('telegram_token'))->not->toContain('zzz');
});

test('un token mal copiado no se guarda y sin permiso no se accede', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Administrador');

    Livewire::actingAs($admin)->test('pages::configuracion.telegram')
        ->set('token', 'cualquier cosa')->call('guardar')->assertHasErrors('token');

    $consulta = User::factory()->create();
    $consulta->assignRole('Consulta');
    Livewire::actingAs($consulta)->test('pages::configuracion.telegram')->assertForbidden();
});
