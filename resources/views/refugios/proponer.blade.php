@extends('layouts.app')

@section('titulo', 'Proponer un refugio')

@section('content')
    <section class="contenedor pagina-formulario">
        <a class="enlace-regreso" href="{{ route('panel') }}">← Mi panel</a>
        <div class="tarjeta-formulario">
            <span class="sobrelinea">Participación comunitaria</span>
            <h1>Proponer un refugio</h1>
            <p>Comparte información de un lugar que podría servir como refugio. Administración verificará los datos antes de agregarlo al mapa.</p>
            <form method="post" action="{{ route('refugios.propuestas.guardar') }}" class="formulario-propuesta-refugio">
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
                <p class="nota-clima-local">Si conoces las coordenadas, puedes incluirlas para ubicar el refugio en el mapa. Administración también podrá completarlas después.</p>
                <div class="campos-propuesta-comunidad">
                    <label>Latitud (opcional)
                        <input name="latitud" type="number" step="any" min="-90" max="90" value="{{ old('latitud') }}">
                    </label>
                    <label>Longitud (opcional)
                        <input name="longitud" type="number" step="any" min="-180" max="180" value="{{ old('longitud') }}">
                    </label>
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
@endsection