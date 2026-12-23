<?php

namespace App\Support;

final class IdCampo
{
    public static function para(string $nombre, ?string $id): string
    {
        $atributos = request()->attributes;
        $usados = $atributos->get('ids_campos', []);
        $campo = $id ?: $nombre;
        if (! $id) {
            for ($i = 2; isset($usados[$campo]); $i++) {
                $campo = $nombre.'-'.$i;
            }
        }
        $usados[$campo] = true;
        $atributos->set('ids_campos', $usados);

        return $campo;
    }
}
