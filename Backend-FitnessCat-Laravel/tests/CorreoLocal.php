<?php

namespace Tests;

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Process\Process;

trait CorreoLocal
{
    private function recibirCorreo(string $destino, ?string $ruta, callable $accion): string
    {
        $server = new Process([PHP_BINARY, __DIR__.'/ServidorSmtp.php']);
        $server->setTimeout(20);
        $server->start();
        try {
            $server->waitUntil(fn (string $tipo, string $salida): bool => str_contains($salida, "\n"));
            $origen = trim($server->getOutput());
            $this->assertMatchesRegularExpression('/^127\.0\.0\.1:\d+$/', $origen);
            config(['mail.default' => 'buzon_pruebas', 'mail.from.address' => 'pruebas@example.test',
                'mail.mailers.buzon_pruebas' => ['transport' => 'smtp', 'scheme' => 'smtp', 'host' => '127.0.0.1',
                    'port' => (int) explode(':', $origen)[1], 'timeout' => 5]]);
            $accion();
            $this->assertSame(0, $server->wait());
            $mensaje = json_decode(trim(explode("\n", $server->getOutput(), 2)[1]), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($destino, $mensaje['recipient']);
            if ($ruta === null) {
                return '';
            }
            $this->assertTrue(str_starts_with($mensaje['link'], rtrim(config('app.url'), '/').$ruta.'#'));
            $token = explode('#', $mensaje['link'])[1];
            $this->assertSame(64, strlen($token));

            return $token;
        } finally {
            Mail::purge('buzon_pruebas');
            $server->stop();
        }
    }
}
