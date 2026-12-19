<?php

namespace App\Modules\Socios\Jobs;

use App\Modules\Socios\Services\AvisosSociosService;
use App\Support\CorreoOperativo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class EnviarAvisoSocio implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $avisoId) {}

    public function handle(AvisosSociosService $servicio): void
    {
        $envio = $servicio->reservar($this->avisoId);
        if (! $envio) {
            return;
        }

        $consulta = DB::table('avisos_socios')->where('id', $this->avisoId)->where('estado', 'enviando');
        try {
            $mailer = $envio['simulacion'] ? 'array' : config('mail.default');
            $transporte = config('mail.mailers.'.$mailer.'.transport');
            if ($envio['simulacion'] ? $transporte !== 'array' : ! CorreoOperativo::transporteReal()) {
                throw new RuntimeException('Transporte de avisos incompatible.');
            }
            $correo = Mail::mailer($mailer);
            if ($envio['simulacion'] && ! app()->runningUnitTests()) {
                $correo->getSymfonyTransport()->flush();
            }
            $enviado = $correo->to($envio['correo'])->send($envio['mensaje']);
            if ($enviado === null) {
                throw new RuntimeException('El transporte no confirmó el envío.');
            }
        } catch (Throwable $error) {
            $consulta->update(['estado' => 'reintentando', 'ultimo_error' => class_basename($error), 'actualizado_en' => now()]);

            throw new RuntimeException('No se pudo entregar el aviso de socio.');
        }

        // Tras la aceptación del transporte, un fallo al guardar exige conciliación, nunca un segundo envío automático.
        $consulta->update(['estado' => $envio['simulacion'] ? 'simulado' : 'enviado', 'ultimo_error' => null, 'actualizado_en' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('avisos_socios')->where('id', $this->avisoId)->whereIn('estado', ['pendiente', 'reintentando'])
            ->update(['estado' => 'fallido', 'actualizado_en' => now()]);
    }
}
