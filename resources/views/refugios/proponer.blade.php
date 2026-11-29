@extends('layouts.app')

@section('titulo', 'Proponer un refugio')

@section('content')
    <section class="contenedor pagina-formulario">
        <a class="enlace-regreso" href="{{ route('panel') }}">← Mi panel</a>
        <div class="tarjeta-formulario">
            <span class="sobrelinea">Participación comunitaria</span>
            <h1>Proponer un refugio</h1>
            <p>Comparte información de un lugar que podría servir como refugio. Administración verificará los datos antes de agregarlo al mapa.</p>
            <form method="post" action="{{ route('refugios.propuestas.guardar') }}" class="formulario-propuesta-refugio" data-formulario-comunidad data-url-datos-ubicacion="{{ route('propuestas.ubicacion') }}">
                @csrf
                <label>Nombre del refugio
                    <input name="nombre" value="{{ old('nombre') }}" maxlength="160" required>
                </label>
                <label>Dirección o referencia para encontrarlo
                    <input name="direccion" value="{{ old('direccion') }}" maxlength="255" required>
                </label>
                <label>Descripción y datos que puedan ayudar a verificarlo
                    <textarea name="descripcion" rows="3" maxlength="2000">{{ old('descripcion') }}</textarea>
                </label>
                <div class="campos-propuesta-comunidad">
                    <label>Capacidad aproximada (personas)
                        <input name="capacidad" type="number" min="0" max="100000" value="{{ old('capacidad', 0) }}" required>
                    </label>
                    <label>Comunidad (opcional)
                        <select name="comunidad_id">
                            <option value="">Sin comunidad asociada</option>
                            @foreach ($comunidades as $comunidad)
                                <option value="{{ $comunidad->id }}" @selected(old('comunidad_id') == $comunidad->id)>{{ $comunidad->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="campos-propuesta-comunidad">
                    <label>Ciudad o localidad (aproximada)
                        <input name="ciudad" value="{{ old('ciudad') }}" maxlength="120">
                    </label>
                    <label>Distrito (opcional)
                        <input name="distrito" value="{{ old('distrito') }}" maxlength="120">
                    </label>
                    <label>Provincia (opcional)
                        <input name="provincia" value="{{ old('provincia') }}" maxlength="120">
                    </label>
                    <label>Altitud (m s. n. m., aproximada)
                        <input name="altitud_msnm" type="number" min="0" max="8000" value="{{ old('altitud_msnm') }}">
                    </label>
                </div>
                <div class="campo-ubicacion-comunidad">
                    <span class="etiqueta-campo">Ubicación del refugio</span>
                    <p class="texto-atenuado">Marca el punto de referencia en el mapa para completar automáticamente ciudad, distrito, provincia y altitud. Revisa la dirección antes de enviarla.</p>
                    <small class="texto-atenuado">Ciudad y límites administrativos: Photon / OpenStreetMap. Altitud estimada: Open-Meteo.</small>
                    <div class="mapa-selector-comunidad" data-mapa-comunidad role="region" aria-label="Mapa para ubicar el refugio"></div>
                    <p class="estado-mapa-comunidad" data-estado-mapa-comunidad role="status" aria-live="polite">Haz clic en el mapa para seleccionar la ubicación.</p>
                    <div class="fila-formulario fila-coordenadas-comunidad">
                        <label>Latitud
                            <input name="latitud" type="number" step="any" min="-90" max="90" value="{{ old('latitud') }}">
                        </label>
                        <label>Longitud
                            <input name="longitud" type="number" step="any" min="-180" max="180" value="{{ old('longitud') }}">
                        </label>
                    </div>
                </div>
                <div class="acciones-formulario">
                    <a class="boton boton-claro" href="{{ route('panel') }}">Cancelar</a>
                    <button class="boton" type="submit">Enviar para aprobación</button>
                </div>
            </form>
        </div>

        @if ($misPropuestas->isNotEmpty())
            <section class="seccion-propuestas-propias seccion-superior" aria-labelledby="titulo-mis-propuestas-refugios">
                <h2 id="titulo-mis-propuestas-refugios">Mis propuestas de refugio</h2>
                @foreach ($misPropuestas as $propuesta)
                    <article class="detalle-pedido">
                        <div class="encabezado-panel">
                            <strong>{{ $propuesta->nombre }}</strong>
                            <span class="etiqueta-estado">{{ ucfirst($propuesta->estado) }}</span>
                        </div>
                        <small>{{ $propuesta->direccion }} · {{ $propuesta->capacidad }} personas</small>
                        @if ($propuesta->observacion_administrativa)
                            <p>{{ $propuesta->observacion_administrativa }}</p>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif
    </section>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="{{ asset('js/mapa-comunidades-admin.js') }}?v={{ filemtime(public_path('js/mapa-comunidades-admin.js')) }}" defer></script>
@endsection