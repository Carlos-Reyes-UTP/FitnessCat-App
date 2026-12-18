<?php

namespace App\Modules\Organizacion\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VerificarPropietario extends Mailable
{
    public function __construct(public string $gimnasio, public string $enlace, public int $horas) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Verifica tu correo para activar FitnessCat');
    }

    public function content(): Content
    {
        return new Content(view: 'auth.correo-propietario');
    }
}
