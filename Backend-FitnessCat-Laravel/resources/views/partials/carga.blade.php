@php
    $variante = $variante ?? 'app';
    $anchosMenu = [92, 78, 84, 70, 88, 64];
    $anchosMenuInferior = [86, 74, 68];
@endphp
{{-- Pantalla de carga con estilo skeleton: solo se muestra en la primera carga de la sesión. --}}
<style>
    [x-cloak] {
        display: none !important;
    }

    html {
        background-color: #fbf9fc;
    }

    html.dark {
        background-color: #131314;
    }

    #fc-carga {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: none;
        overflow: hidden;
        background-color: #fbf9fc;
        transition: opacity 0.18s ease;
    }

    html.dark #fc-carga {
        background-color: #131314;
    }

    html.fc-carga-on #fc-carga {
        display: block;
    }

    #fc-carga.fc-oculto {
        opacity: 0;
        pointer-events: none;
    }

    .fc-carga-bloque {
        background-color: #e9e7ea;
        border-radius: 12px;
        animation: fc-latido 1.4s ease-in-out infinite;
    }

    html.dark .fc-carga-bloque {
        background-color: #2f3133;
    }

    @keyframes fc-latido {
        0%,
        100% {
            opacity: 1;
        }

        50% {
            opacity: 0.45;
        }
    }

    /* Variante app (dashboard y páginas internas) */
    .fc-carga-app {
        display: flex;
        min-height: 100vh;
        gap: 8px;
    }

    .fc-carga-sidebar {
        width: 256px;
        flex: none;
        margin: 12px;
        padding: 20px 16px;
        border-radius: 24px;
        background-color: #f5f3f6;
        display: flex;
        flex-direction: column;
        gap: 28px;
    }

    html.dark .fc-carga-sidebar {
        background-color: #1e1f20;
    }

    .fc-carga-main {
        flex: 1;
        min-width: 0;
        padding: 32px;
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    .fc-carga-fila {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
    }

    .fc-carga-grid-4 {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }

    .fc-carga-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 24px;
    }

    .fc-carga-card {
        border-radius: 24px;
        background-color: #ffffff;
        padding: 24px;
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    html.dark .fc-carga-card {
        background-color: #1e1f20;
    }

    .fc-carga-panel {
        min-height: 220px;
    }

    .fc-carga-menu {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .fc-carga-menu-item {
        height: 34px;
        border-radius: 9999px;
    }

    /* Variante guest (login, registro, errores) */
    .fc-carga-guest {
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 24px;
    }

    .fc-carga-guest .fc-carga-card {
        width: 100%;
        max-width: 420px;
        padding: 32px;
        gap: 16px;
        border: 1px solid #efedf0;
    }

    html.dark .fc-carga-guest .fc-carga-card {
        border-color: #2f3133;
    }

    /* Variante POS */
    .fc-carga-pos {
        min-height: 100vh;
        display: flex;
        flex-direction: column;
    }

    .fc-carga-pos-header {
        height: 56px;
        flex: none;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0 16px;
        border-bottom: 1px solid #efedf0;
        background-color: #ffffff;
    }

    html.dark .fc-carga-pos-header {
        background-color: #1e1f20;
        border-color: #2f3133;
    }

    .fc-carga-pos-main {
        padding: 24px;
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    @media (max-width: 767px) {
        .fc-carga-sidebar {
            display: none;
        }

        .fc-carga-main {
            padding: 16px;
        }

        .fc-carga-grid-4,
        .fc-carga-grid-2 {
            grid-template-columns: repeat(1, minmax(0, 1fr));
        }
    }

    @media (prefers-reduced-motion: reduce) {
        #fc-carga {
            transition: none;
        }

        .fc-carga-bloque {
            animation: none;
        }
    }
</style>

<div id="fc-carga" role="status" aria-live="polite" aria-label="Cargando FitnessCat">
    @if ($variante === 'app')
        <div class="fc-carga-app">
            <aside class="fc-carga-sidebar">
                <div class="fc-carga-bloque" style="width: 110px; height: 24px;"></div>
                <div class="fc-carga-menu">
                    @for ($i = 0; $i < 6; $i++)
                        <div class="fc-carga-menu-item fc-carga-bloque" style="width: {{ $anchosMenu[$i] }}%;"></div>
                    @endfor
                </div>
                <div class="fc-carga-menu" style="margin-top: auto;">
                    @for ($i = 0; $i < 3; $i++)
                        <div class="fc-carga-menu-item fc-carga-bloque" style="width: {{ $anchosMenuInferior[$i] }}%;"></div>
                    @endfor
                </div>
            </aside>

            <main class="fc-carga-main">
                <div class="fc-carga-fila">
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <div class="fc-carga-bloque" style="width: 150px; height: 12px;"></div>
                        <div class="fc-carga-bloque" style="width: 220px; height: 28px;"></div>
                    </div>
                    <div class="fc-carga-bloque" style="width: 150px; height: 42px; border-radius: 9999px;"></div>
                </div>

                <div class="fc-carga-bloque" style="width: 260px; height: 12px;"></div>

                <div class="fc-carga-grid-4">
                    @for ($i = 0; $i < 4; $i++)
                        <div class="fc-carga-card">
                            <div class="fc-carga-bloque" style="width: 55%; height: 12px;"></div>
                            <div class="fc-carga-bloque" style="width: 70%; height: 34px;"></div>
                            <div class="fc-carga-bloque" style="width: 75%; height: 20px; border-radius: 9999px;"></div>
                        </div>
                    @endfor
                </div>

                <div class="fc-carga-grid-2">
                    @for ($i = 0; $i < 2; $i++)
                        <div class="fc-carga-card fc-carga-panel">
                            <div class="fc-carga-bloque" style="width: 50%; height: 16px;"></div>
                            @for ($j = 0; $j < 3; $j++)
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                    <div style="display: flex; flex-direction: column; gap: 6px; flex: 1;">
                                        <div class="fc-carga-bloque" style="width: 60%; height: 12px;"></div>
                                        <div class="fc-carga-bloque" style="width: 40%; height: 10px;"></div>
                                    </div>
                                    <div class="fc-carga-bloque" style="width: 70px; height: 20px; border-radius: 9999px;"></div>
                                </div>
                            @endfor
                        </div>
                    @endfor
                </div>
            </main>
        </div>
    @elseif ($variante === 'guest')
        <div class="fc-carga-guest">
            <div class="fc-carga-bloque" style="width: 130px; height: 24px; margin-bottom: 24px;"></div>
            <div class="fc-carga-card">
                <div class="fc-carga-bloque" style="width: 55%; height: 28px; margin-bottom: 8px;"></div>
                <div class="fc-carga-bloque" style="width: 80%; height: 14px; margin-bottom: 12px;"></div>
                @for ($i = 0; $i < 2; $i++)
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <div class="fc-carga-bloque" style="width: 35%; height: 12px;"></div>
                        <div class="fc-carga-bloque" style="width: 100%; height: 44px; border-radius: 12px;"></div>
                    </div>
                @endfor
                <div class="fc-carga-bloque" style="width: 100%; height: 44px; border-radius: 8px; margin-top: 4px;"></div>
            </div>
        </div>
    @else
        <div class="fc-carga-pos">
            <div class="fc-carga-pos-header">
                <div class="fc-carga-bloque" style="width: 160px; height: 20px;"></div>
                <div class="fc-carga-bloque" style="width: 36px; height: 36px; border-radius: 9999px;"></div>
            </div>
            <div class="fc-carga-pos-main">
                <div class="fc-carga-bloque" style="width: 220px; height: 26px;"></div>
                <div class="fc-carga-grid-4">
                    @for ($i = 0; $i < 4; $i++)
                        <div class="fc-carga-card">
                            <div class="fc-carga-bloque" style="width: 55%; height: 12px;"></div>
                            <div class="fc-carga-bloque" style="width: 70%; height: 30px;"></div>
                        </div>
                    @endfor
                </div>
            </div>
        </div>
    @endif
</div>

<script>
    (function () {
        var MIN_MS = 150;
        var MAX_MS = 1500;
        var CLAVE = 'fitnesscat-carga-vista';

        var html = document.documentElement;
        var primeraCarga = true;

        try {
            primeraCarga = !sessionStorage.getItem(CLAVE);
        } catch (e) {
            primeraCarga = true;
        }

        var carga = document.getElementById('fc-carga');

        if (!primeraCarga) {
            if (carga && carga.parentNode) {
                carga.parentNode.removeChild(carga);
            }
            return;
        }

        html.classList.add('fc-carga-on');

        var inicio = Date.now();
        var ocultado = false;

        function ocultar() {
            if (ocultado) {
                return;
            }

            ocultado = true;

            if (carga) {
                carga.classList.add('fc-oculto');
                window.setTimeout(function () {
                    if (carga.parentNode) {
                        carga.parentNode.removeChild(carga);
                    }
                }, 200);
            }

            html.classList.remove('fc-carga-on');

            try {
                sessionStorage.setItem(CLAVE, '1');
            } catch (e) {}
        }

        function alParsear() {
            var restante = Math.max(0, MIN_MS - (Date.now() - inicio));
            window.setTimeout(ocultar, restante);
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', alParsear, { once: true });
        } else {
            alParsear();
        }

        // Red de seguridad: nunca dejar la pantalla bloqueada.
        window.setTimeout(ocultar, MAX_MS);
    })();
</script>
