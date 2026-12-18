<?php

namespace App\Modules\Personal\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvitacionEquipo extends Mailable
{
    public function __construct(
        public string $gimnasio,
        public string $enlace,
        public string $vencimiento,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Invitación al equipo de FitnessCat');
    }

    public function content(): Content
    {
        return new Content(view: 'personal.correo-invitacion');
    }
}
