<?php

namespace App\Modules\Socios\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AvisoSocio extends Mailable
{
    public function __construct(
        public string $gimnasio,
        public string $nombre,
        public string $tipo,
        public string $ultimoDia,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->tipo === 'vencimiento'
            ? "Tu membresía en {$this->gimnasio} vence el {$this->ultimoDia}"
            : "Te esperamos en {$this->gimnasio}");
    }

    public function content(): Content
    {
        return new Content(view: 'socios.correo-aviso');
    }
}
