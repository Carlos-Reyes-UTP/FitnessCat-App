<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;

trait LeeInvitaciones
{
    private function token(string $correo = 'nuevo@fitnesscat.local'): string
    {
        $mensaje = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame($correo, $mensaje->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('~/invitacion#([a-f0-9]{64})~', $mensaje->getHtmlBody(), $m));

        return $m[1];
    }
}
