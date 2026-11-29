@extends('layouts.app')

@section('titulo', 'Clima local')

@section('content')
    <section class="contenedor pagina-clima-local" data-consulta-clima
        data-url-comunidad="{{ route('clima.comunidad', ['comunidad' => '__ID__']) }}"
        data-url-ubicacion="{{ route('clima.ubicacion') }}">
        <a class="enlace-volver" href="{{ route('panel') }}">← Mi panel</a>
        <div class="encabezado-seccion">
            <p class="sobrelinea">Pronóstico comunitario</p>
            <h1>Consulta el clima de tu zona</h1>
            <p>Revisa las condiciones actuales y las temperaturas previstas para las próximas horas.</p>
        </div>

        <div class="tarjeta-clima-seleccion">
            <label for="comunidad-clima">Comunidad registrada (opcional)</label>
            <select id="comunidad-clima" data-comunidad>
                <option value="">Seleccionar en el mapa o usar mi ubicación</option>
                @foreach ($comunidades as $comunidad)
                    <option value="{{ $comunidad->id }}" data-latitud="{{ $comunidad->latitud }}"
                        data-longitud="{{ $comunidad->longitud }}">
                        {{ $comunidad->nombre }}{{ $comunidad->distrito ? ' · '.$comunidad->distrito : '' }}{{ $comunidad->altitud_msnm ? ' · '.$comunidad->altitud_msnm.' m s. n. m.' : '' }}
                    </option>
                @endforeach
            </select>
            <div class="acciones-clima-local">
                <button class="boton boton-secundario" type="button" data-gps>Usar mi ubicación</button>
                <button class="boton" type="button" data-consultar disabled>Consultar pronóstico</button>
            </div>
            <p class="estado-clima-local" data-estado aria-live="polite">Elige una comunidad, marca un punto del mapa o comparte tu ubicación.</p>
            <div class="mapa-clima-local" data-mapa aria-label="Mapa para seleccionar una ubicación"></div>
            <p class="nota-clima-local">La ubicación GPS solo se solicita cuando eliges “Usar mi ubicación”. El punto marcado se utiliza para consultar el pronóstico.</p>
        </div>

        <section class="tarjeta-clima-seleccion propuesta-comunidad" id="propuesta-comunidad">
            <h2>¿Tu comunidad no aparece? Propón una comunidad</h2>
            <p>La propuesta quedará pendiente hasta que administración revise los datos. No es necesario enviar un reporte de situación.</p>
            <form method="post" action="{{ route('clima.propuestas.guardar') }}" class="formulario-propuesta-comunidad" data-formulario-comunidad data-url-datos-ubicacion="{{ route('propuestas.ubicacion') }}">
                @csrf
                <label>Nombre de la comunidad
                    <input type="text" name="nombre" value="{{ old('nombre') }}" maxlength="120" required>
                </label>
                <div class="campos-propuesta-comunidad">
                    <label>Ciudad o localidad (aproximada)
                        <input type="text" name="ciudad" value="{{ old('ciudad') }}" maxlength="120">
                    </label>
                    <label>Distrito (opcional)
                        <input type="text" name="distrito" value="{{ old('distrito') }}" maxlength="120">
                    </label>
                    <label>Provincia
                        <input type="text" name="provincia" value="{{ old('provincia') }}" maxlength="120" required>
                    </label>
                    <label>Altitud (m s. n. m., aproximada)
                        <input type="number" name="altitud_msnm" value="{{ old('altitud_msnm') }}" min="0" max="8000">
                    </label>
                </div>
                <div class="campo-ubicacion-comunidad">
                    <span class="etiqueta-campo">Ubicación de la comunidad</span>
                    <p class="texto-atenuado">Marca en el mapa el centro aproximado. Los datos se completan automáticamente y puedes corregirlos antes de enviar.</p>
                    <small class="texto-atenuado">Ciudad y límites administrativos: Photon / OpenStreetMap. Altitud estimada: Open-Meteo.</small>
                    <div class="mapa-selector-comunidad" data-mapa-comunidad role="region" aria-label="Mapa para ubicar la comunidad"></div>
                    <p class="estado-mapa-comunidad" data-estado-mapa-comunidad role="status" aria-live="polite">Haz clic en el mapa para seleccionar la ubicación.</p>
                    <div class="fila-formulario fila-coordenadas-comunidad">
                        <label>Latitud
                            <input type="number" name="latitud" step="any" min="-90" max="90" value="{{ old('latitud') }}">
                        </label>
                        <label>Longitud
                            <input type="number" name="longitud" step="any" min="-180" max="180" value="{{ old('longitud') }}">
                        </label>
                    </div>
                </div>
                <button class="boton" type="submit">Enviar propuesta a administración</button>
            </form>
        </section>

        @if ($misPropuestas->isNotEmpty())
            <section class="seccion-propuestas-propias" aria-labelledby="titulo-mis-propuestas">
                <h2 id="titulo-mis-propuestas">Mis propuestas de comunidad</h2>
                @foreach ($misPropuestas as $propuesta)
                    <article class="detalle-pedido">
                        <strong>{{ $propuesta->nombre }}</strong>
                        <span class="etiqueta-estado">{{ ucfirst($propuesta->estado) }}</span>
                        <small>{{ $propuesta->distrito ? $propuesta->distrito.' · ' : '' }}{{ $propuesta->provincia }}</small>
                        @if ($propuesta->observacion_administrativa)
                            <p>{{ $propuesta->observacion_administrativa }}</p>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif
        <section class="panel-clima-comunidad resultado-clima-local" data-resultado hidden aria-live="polite">
            <div class="encabezado-clima-comunidad">
                <div>
                    <p class="sobrelinea">Pronóstico de referencia</p>
                    <h2 data-ubicacion>Clima cercano</h2>
                    <p class="ubicacion-clima-comunidad">Actualizado: <span data-actualizado>—</span></p>
                </div>
                <span class="icono-clima-actual" data-icono aria-hidden="true">☁️</span>
            </div>
            <div class="datos-clima-comunidad">
                <div class="clima-actual">
                    <div>
                        <strong class="temperatura-clima-actual" data-temperatura>— °C</strong>
                        <p class="descripcion-clima-actual" data-descripcion>Condición actual</p>
                        <p class="maximos-clima-actual">Sensación térmica: <strong data-sensacion>—</strong></p>
                    </div>
                    <div>
                        <p class="maximos-clima-actual">Máxima hoy: <strong data-maxima>—</strong></p>
                        <p class="maximos-clima-actual">Mínima hoy: <strong data-minima>—</strong></p>
                        <p class="maximos-clima-actual">Mínima próximas 24 h: <strong data-minima-24>—</strong></p>
                        <p class="maximos-clima-actual">Humedad: <strong data-humedad>—</strong></p>
                        <p class="maximos-clima-actual">Viento: <strong data-viento>—</strong></p>
                    </div>
                </div>
                <div class="franja-pronostico-horas">
                    <div class="encabezado-pronostico-horas">
                        <h3>Próximas horas</h3><span>Mínima prevista cerca de las <strong data-hora-minima>—</strong></span>
                    </div>
                    <div class="pronostico-horas" data-horario></div>
                </div>
            </div>
            <p class="aviso aviso-informativo" data-interpretacion></p>
            <p class="nota-clima-local">Estimación meteorológica de Open-Meteo. No constituye una alerta oficial. Revisa la sección Alertas para consultar avisos publicados por la administración.</p>
        </section>
    </section>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="{{ asset('js/mapa-comunidades-admin.js') }}?v={{ filemtime(public_path('js/mapa-comunidades-admin.js')) }}" defer></script>
    <script src="{{ asset('js/clima-consulta.js') }}?v={{ filemtime(public_path('js/clima-consulta.js')) }}" defer></script>
@endsection
