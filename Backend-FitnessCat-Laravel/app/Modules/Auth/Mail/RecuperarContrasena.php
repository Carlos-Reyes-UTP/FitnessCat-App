<?php

namespace App\Modules\Auth\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RecuperarContrasena extends Mailable
{
    public function __construct(public string $enlace, public int $minutos) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Restablece tu contraseña de FitnessCat');
    }

    public function content(): Content
    {
        return new Content(view: 'auth.correo-recuperacion');
    }
}
