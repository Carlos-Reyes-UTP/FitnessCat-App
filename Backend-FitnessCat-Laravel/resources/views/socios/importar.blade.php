@extends('layouts.app')
@section('titulo','Importar socios')
@section('encabezado')
    <h1 class="text-headline-small font-headline-small text-default-font">Importar socios desde Excel</h1>
@endsection
@section('contenido')
    @include('partials.subnav-socios')
    @isset($token)
        <section class="w-full min-w-0 space-y-4 rounded-card bg-surface-lowest p-5">
            <h2 class="font-body-bold">Revisar antes de guardar · {{ $sedes->firstWhere('id',$sede)->nombre }}</h2>
            <p>{{ count($filas) }} socios nuevos · {{ collect($filas)->whereNotNull('plan_id')->count() }} membresías · Saldo inicial {{ \App\Support\Dinero::formato(array_sum(array_column($filas,'saldo'))) }}</p>
            <div class="max-h-96 overflow-auto">
                <table class="w-full whitespace-nowrap text-left">
                    <thead><tr>
                        @foreach (['Fila','Número','Nombre','Teléfono','Correo','Alta','Plan','Inicio','Último día','Saldo','Sesiones'] as $col)
                            <th class="sticky top-0 bg-surface-low p-2">{{ $col }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($filas as $n=>$f)
                            <tr class="border-b border-surface-high">
                                <td class="p-2">{{ $n }}</td>
                                @foreach (['numero_socio','nombre_completo','telefono','correo','fecha_alta','plan','inicio','ultimo_dia','saldo_soles','sesiones_restantes'] as $campo)
                                    <td class="p-2">{{ $f[$campo] ?? '—' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p>Confirma en los próximos 15 minutos. Solo se trasladará el saldo pendiente. Se aplicarán las condiciones de abono del gimnasio sin registrar cobros en caja.</p>
            <form class="flex flex-wrap gap-3" method="post" action="{{ route('socios.confirmar') }}">
                @csrf
                <input type="hidden" name="sede_id" value="{{ $sede }}">
                <input type="hidden" name="token" value="{{ $token }}">
                <x-ui.button type="submit">Confirmar importación</x-ui.button>
                <x-ui.button variant="outlined" :href="route('socios.importar')">Descartar</x-ui.button>
            </form>
        </section>
    @else
        <section class="w-full min-w-0 space-y-4 rounded-card bg-surface-lowest p-5">
            <h2 class="font-body-bold">1 · Prepara el archivo</h2>
            <x-ui.button variant="outlined" :href="route('socios.plantilla')">Descargar plantilla CSV</x-ui.button>
            <p>Guarda en Excel como CSV UTF-8 con coma o punto y coma. Máximo 300 filas y 256 KB. Conserva los encabezados y usa texto para mantener ceros iniciales. Las fechas llevan el formato AAAA-MM-DD.</p>
            <p>Usa un número único por socio y su nombre completo. Si omites la fecha de alta se toma el inicio de la membresía o la fecha de hoy, la que sea anterior. La carga solo admite socios nuevos.</p>
            <p>Para trasladar una membresía agrega el ID del plan, inicio, último día incluido y saldo pendiente en soles (0 si ya pagó). Para planes por sesiones indica cuántas quedan. Deja estos campos vacíos si solo quieres registrar al socio.</p>
            <details>
                <summary class="cursor-pointer text-brand-primary">Ver planes disponibles</summary>
                @forelse ($planes as $plan)
                    <p>#{{ $plan->id }} · {{ $plan->nombre }} · {{ $plan->sesiones ? $plan->sesiones.' sesiones' : 'Sin límite de sesiones' }}</p>
                @empty
                    <p>Crea un plan antes de importar membresías.</p>
                @endforelse
            </details>
        </section>
        <form method="post" action="{{ route('socios.importar') }}" enctype="multipart/form-data" class="w-full min-w-0 space-y-4 rounded-card bg-surface-lowest p-5">
            @csrf
            <h2 class="font-body-bold">2 · Elige sede y archivo</h2>
            <label class="block">Sede de las membresías
                <select name="sede_id" class="max-w-full rounded-xl bg-surface-low p-2" required>
                    @foreach ($sedes as $s)
                        <option value="{{ $s->id }}" @selected(old('sede_id',request()->attributes->get('sede_activa_id')) == $s->id)>{{ $s->nombre }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">Archivo CSV <input class="block w-full min-w-0" type="file" name="archivo" accept=".csv,text/csv" required></label>
            <x-ui.button type="submit">Revisar archivo</x-ui.button>
        </form>
    @endisset
@endsection
