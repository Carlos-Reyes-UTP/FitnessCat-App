<?php

namespace App\Support;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

class CorreoOperativo
{
    public static function transporteReal(): bool
    {
        $tipo = config('mail.mailers.'.config('mail.default').'.transport');

        return is_string($tipo) && $tipo !== '' && ! in_array($tipo, ['array', 'log', 'failover', 'roundrobin'], true);
    }

    public static function enviarEnlace(string $correo, Mailable $mensaje): bool
    {
        $prueba = app()->runningUnitTests() && config('mail.mailers.'.config('mail.default').'.transport') === 'array';
        if (! $prueba && ! self::transporteReal()) {
            return false;
        }

        try {
            return Mail::to($correo)->send($mensaje) !== null;
        } catch (Throwable) {
            // La excepción del transporte puede incluir datos del mensaje.
            return false;
        }
    }

    /** @return list<string> */
    public static function problemas(): array
    {
        $errores = [];
        $url = (string) config('app.url');
        $partes = parse_url($url);
        $host = strtolower(trim($partes['host'] ?? '', '[].'));
        if (! filter_var($url, FILTER_VALIDATE_URL) || ($partes['scheme'] ?? '') !== 'https'
            || isset($partes['user']) || isset($partes['query']) || isset($partes['fragment'])
            || in_array($host, ['', 'localhost', '::1', '::', '0.0.0.0'], true) || str_starts_with($host, '127.') || str_ends_with($host, '.localhost')) {
            $errores[] = 'APP_URL debe indicar la URL HTTPS accesible desde el dispositivo del destinatario.';
        }
        if (! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'Revisar MAIL_FROM_ADDRESS.';
        }
        $mailer = config('mail.mailers.'.config('mail.default'));
        if (! self::transporteReal()) {
            $errores[] = 'MAIL_MAILER debe utilizar un transporte de entrega directa.';
        } elseif ($mailer['transport'] === 'smtp' && empty($mailer['url'])) {
            if (blank($mailer['host'] ?? null) || ! filter_var($mailer['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]])) {
                $errores[] = 'Revisar MAIL_HOST y MAIL_PORT.';
            }
            if (filled($mailer['username'] ?? null) !== filled($mailer['password'] ?? null)) {
                $errores[] = 'Completar las credenciales SMTP del remitente.';
            }
        }

        return $errores;
    }
}
