<p>Hola, {{ $nombre }}.</p>
@if ($tipo === 'vencimiento')
    <p>El último día de tu membresía en <strong>{{ $gimnasio }}</strong> es el <strong>{{ $ultimoDia }}</strong>.</p>
    <p>Si quieres continuar sin interrupciones, consulta las opciones de renovación en recepción.</p>
@else
    <p>Hace un tiempo que no te vemos en <strong>{{ $gimnasio }}</strong>. Tu membresía sigue vigente.</p>
    <p>Si necesitas ayuda para retomar tus entrenamientos, acércate a recepción. ¡Te esperamos!</p>
@endif
<p>El equipo de {{ $gimnasio }}</p>
