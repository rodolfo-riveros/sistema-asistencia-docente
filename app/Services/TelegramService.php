<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente mínimo de la API de bots de Telegram.
 *
 * El token viaja en la URL, por eso los errores se relanzan con un mensaje propio: así no termina
 * en el log ni en pantalla.
 */
class TelegramService
{
    /** @throws RuntimeException */
    public function enviar(string $token, string $chatId, string $html): void
    {
        $this->llamar($token, 'sendMessage', [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
        ]);
    }

    /**
     * Último chat que le escribió al bot (o grupo al que se le agregó).
     *
     * @return array{id:string, nombre:string}|null
     *
     * @throws RuntimeException
     */
    public function ultimoChat(string $token): ?array
    {
        foreach (array_reverse($this->llamar($token, 'getUpdates')) as $evento) {
            $chat = $evento['message']['chat'] ?? $evento['my_chat_member']['chat'] ?? $evento['channel_post']['chat'] ?? null;

            if ($chat) {
                $nombre = $chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? ''));

                return ['id' => (string) $chat['id'], 'nombre' => $nombre ?: (string) $chat['id']];
            }
        }

        return null;
    }

    /**
     * @param  array<string,string>  $datos
     * @return array<int|string,mixed>
     */
    private function llamar(string $token, string $metodo, array $datos = []): array
    {
        try {
            $respuesta = Http::connectTimeout(5)->timeout(10)->asJson()
                ->post("https://api.telegram.org/bot{$token}/{$metodo}", $datos);
        } catch (ConnectionException) {
            throw new RuntimeException('No se pudo conectar con Telegram. Revisa la conexión a internet del servidor.');
        }

        if ($respuesta->json('ok') === true) {
            return (array) $respuesta->json('result');
        }

        throw new RuntimeException(match ($respuesta->status()) {
            401, 404 => 'Telegram rechazó el token del bot. Cópialo de nuevo desde @BotFather.',
            403 => 'El bot no puede escribir en ese chat. Ábrelo en Telegram y pulsa Iniciar.',
            default => 'Telegram respondió: '.($respuesta->json('description') ?: 'error '.$respuesta->status()),
        });
    }
}
