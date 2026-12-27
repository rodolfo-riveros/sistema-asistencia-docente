<?php

use App\Models\SiteSetting;
use App\Services\AvisosAsistencia;
use App\Services\TelegramService;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

new class extends Component {
    public bool $activo = false;

    // Solo lleva valor mientras se escribe uno nuevo; el guardado nunca se envía al navegador.
    public string $token = '';

    public string $chat_id = '';

    public bool $avisar_tardanzas = true;

    public bool $avisar_faltas = true;

    public bool $solo_docentes = true;

    public int $espera_falta = 90;

    public function mount(): void
    {
        $this->autorizar();

        $s = SiteSetting::current();
        $this->activo = $s->telegram_activo;
        $this->chat_id = (string) $s->telegram_chat_id;
        $this->avisar_tardanzas = $s->telegram_avisar_tardanzas;
        $this->avisar_faltas = $s->telegram_avisar_faltas;
        $this->solo_docentes = $s->telegram_solo_docentes;
        $this->espera_falta = $s->telegram_espera_falta;
    }

    public function detectarChat(TelegramService $telegram): void
    {
        $this->autorizar();
        $this->validarToken();

        try {
            $chat = $telegram->ultimoChat($this->tokenVigente());
        } catch (RuntimeException $e) {
            $this->addError('token', $e->getMessage());

            return;
        }

        if (! $chat) {
            $this->addError('chat_id', __('El bot aún no tiene mensajes. Escríbele "hola" en Telegram y vuelve a intentar.'));

            return;
        }

        $this->resetErrorBag('chat_id');
        $this->chat_id = $chat['id'];
        Flux::toast(variant: 'success', text: __('Chat encontrado: :nombre. Guarda para usarlo.', ['nombre' => $chat['nombre']]));
    }

    public function guardar(): void
    {
        $this->autorizar();

        if ($this->activo || $this->token !== '') {
            $this->validarToken();
        }

        $this->validate([
            'chat_id' => [$this->activo ? 'required' : 'nullable', 'regex:/^(-?\d{1,20}|@\w{5,32})$/'],
            'espera_falta' => 'required|integer|min:0|max:600',
        ], [
            'chat_id.required' => __('Indica el chat que recibirá los avisos.'),
            'chat_id.regex' => __('El ID del chat es un número (o @canal).'),
        ]);

        $datos = [
            'telegram_activo' => $this->activo,
            'telegram_chat_id' => $this->chat_id ?: null,
            'telegram_avisar_tardanzas' => $this->avisar_tardanzas,
            'telegram_avisar_faltas' => $this->avisar_faltas,
            'telegram_solo_docentes' => $this->solo_docentes,
            'telegram_espera_falta' => $this->espera_falta,
        ];

        if ($this->token !== '') {
            $datos['telegram_token'] = trim($this->token);
        }

        SiteSetting::current()->update($datos);
        $this->reset('token');

        Flux::toast(variant: 'success', text: __('Avisos de Telegram guardados.'));
    }

    public function probar(TelegramService $telegram): void
    {
        $this->autorizar();

        $s = SiteSetting::current();

        if (! $s->telegram_token || ! $s->telegram_chat_id) {
            Flux::toast(variant: 'danger', text: __('Guarda primero el token y el chat.'));

            return;
        }

        try {
            $telegram->enviar($s->telegram_token, $s->telegram_chat_id, '✅ '.e($s->display_name).': los avisos de asistencia llegarán a este chat.');
            Flux::toast(variant: 'success', text: __('Mensaje de prueba enviado.'));
        } catch (RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }

    public function with(): array
    {
        $ultima = Cache::get(AvisosAsistencia::ULTIMA_REVISION);
        $ultima = $ultima ? CarbonImmutable::parse($ultima) : null;

        return [
            'tokenGuardado' => (bool) SiteSetting::current()->telegram_token,
            'ultimaRevision' => $ultima,
            'revisionAlDia' => $ultima && $ultima->gt(now()->subMinutes(5)),
        ];
    }

    private function autorizar(): void
    {
        abort_unless(auth()->user()?->can('configuracion.gestionar'), 403);
    }

    private function tokenVigente(): string
    {
        return trim($this->token) ?: (string) SiteSetting::current()->telegram_token;
    }

    private function validarToken(): void
    {
        $this->resetErrorBag('token');

        if (! preg_match('/^\d+:[\w-]{30,}$/', $this->tokenVigente())) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'token' => __('Pega el token completo que te dio @BotFather.'),
            ]);
        }
    }
}; ?>

<div class="lg:col-span-2 bg-white dark:bg-zinc-900 rounded-xl shadow-sm border border-zinc-200 dark:border-zinc-800 p-6">
    <h2 class="text-base font-semibold text-zinc-900 dark:text-white mb-1 flex items-center gap-2">
        <flux:icon.paper-airplane class="w-5 h-5 text-emerald-500" />
        {{ __('Avisos por Telegram') }}
    </h2>
    <p class="text-sm text-zinc-500 dark:text-zinc-400 mb-5">
        {{ __('Recibe un mensaje cuando un docente llegue tarde o falte según su horario.') }}
    </p>

    <form wire:submit="guardar" class="grid grid-cols-1 lg:grid-cols-2 gap-x-8 gap-y-5">
        <div class="flex flex-col gap-5">
            <flux:input wire:model="token" type="password" autocomplete="new-password" :label="__('Token del bot')"
                :placeholder="$tokenGuardado ? __('Guardado. Escribe otro para cambiarlo') : '123456789:AA...'"
                :description="__('En Telegram, escribe /newbot a @BotFather y copia aquí el token.')" />

            <flux:field>
                <flux:label>{{ __('ID del chat') }}</flux:label>
                <flux:description>{{ __('Escríbele "hola" a tu bot (o agrégalo a un grupo) y pulsa Detectar.') }}</flux:description>
                <div class="flex gap-2">
                    <flux:input wire:model="chat_id" placeholder="123456789" class="flex-1" />
                    <flux:button type="button" wire:click="detectarChat">{{ __('Detectar') }}</flux:button>
                </div>
                <flux:error name="chat_id" />
            </flux:field>
        </div>

        <div class="flex flex-col gap-4">
            <flux:switch wire:model="activo" :label="__('Avisos activos')" align="left" />
            <flux:switch wire:model="avisar_tardanzas" :label="__('Avisar tardanzas')" align="left" />
            <flux:switch wire:model="avisar_faltas" :label="__('Avisar faltas')" align="left" />
            <flux:switch wire:model="solo_docentes" :label="__('Solo docentes (sin el resto del personal)')" align="left" />
            <flux:input wire:model="espera_falta" type="number" min="0" max="600" :label="__('Minutos de espera para avisar una falta')"
                :description="__('Se cuentan desde la hora de entrada. El biométrico acepta entradas hasta 90 minutos después.')" />
        </div>

        <div class="lg:col-span-2 flex flex-wrap items-center gap-3">
            <flux:button type="submit" variant="primary">{{ __('Guardar') }}</flux:button>
            <flux:button type="button" wire:click="probar">{{ __('Enviar prueba') }}</flux:button>

            <p @class(['text-xs', 'text-zinc-500 dark:text-zinc-400' => $revisionAlDia, 'text-amber-600 dark:text-amber-400' => ! $revisionAlDia])>
                @if ($revisionAlDia)
                    {{ __('Última revisión de asistencia: :hora', ['hora' => $ultimaRevision->format('H:i')]) }}
                @else
                    {{ __('La revisión automática no está corriendo, así que no saldrán avisos. En el servidor debe ejecutarse: php artisan schedule:work') }}
                @endif
            </p>
        </div>
    </form>
</div>
