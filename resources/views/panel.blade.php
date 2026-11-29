@extends ('layouts.app')
@section ('titulo', 'Mi panel')
@section ('content')
    <section class="encabezado-pagina">
        <div>
            <span class="sobrelinea">{{ ucfirst(auth()->user()->rol) }}</span>
            <h1>Hola, {{ auth()->user()->name }}</h1>
            <p>Este es el resumen de tu actividad en Chaskayni.</p>
        </div>
        @if (auth()->user()->esProductor())
            <a class="boton" href="{{ route('productos.crear') }}">+ Publicar cosecha</a>
        @endif
    </section>
    <section class="seccion seccion-superior">
        <div class="cuadricula-estadisticas">
            <article class="tarjeta-estadistica">
                <span>Mis publicaciones</span><strong>{{ $cantidadPublicaciones }}</strong
                ><small>Productos que has publicado</small>
            </article>
            <article class="tarjeta-estadistica">
                <span>{{ auth()->user()->esProductor() ? 'Pedidos recibidos' : 'Mis pedidos' }}</span><strong>{{ $cantidadPedidos }}</strong><small>{{ auth()->user()->esProductor() ? 'Solicitudes sobre tus publicaciones' : 'Solicitudes realizadas' }}</small>
            </article>
            <article class="tarjeta-estadistica">
                <span>Alertas activas</span><strong>{{ $cantidadAlertas }}</strong
                ><small>Avisos comunitarios publicados</small>
            </article>
        </div>
        <div class="cuadricula-panel">
            <article class="panel">
                <div class="encabezado-panel">
                    <div>
                        <span class="sobrelinea">{{ auth()->user()->esProductor() ? 'Ventas' : 'Compras' }}</span>
                        <h2>{{ auth()->user()->esProductor() ? 'Solicitudes recibidas' : 'Pedidos recientes' }}</h2>
                    </div>
                    <a class="enlace-texto" href="{{ route(auth()->user()->esProductor() ? 'pedidos.recibidos' : 'pedidos.indice') }}">Ver todos →</a>
                </div>
                @forelse ($pedidosRecientes as $pedido)
                    <div class="fila-pedido">
                        <div>
                            <strong>Pedido #{{ $pedido->id }}</strong
                            ><small
                                >{{ $pedido->created_at->format('d/m/Y') }} · {{ $pedido->detalles->first()?->producto?->nombre ?: 'Producto no disponible' }}</small
                            >
                        </div>
                        <span class="etiqueta-estado {{ $pedido->claseEstado() }}">{{ ucfirst($pedido->estado) }}</span
                        ><strong>S/ {{ number_format((float) $pedido->total, 2) }}</strong>
                    </div>
                @empty
                    <div class="vacio-en-linea">
                        <p>{{ auth()->user()->esProductor() ? 'No tienes pedidos recibidos todavía.' : 'Aún no has realizado pedidos.' }}</p>
                        <a href="{{ route(auth()->user()->esProductor() ? 'pedidos.recibidos' : 'mercado.indice') }}">{{ auth()->user()->esProductor() ? 'Ver pedidos recibidos' : 'Explora el mercado' }}</a>
                    </div>
                @endforelse
            </article>
            <aside class="panel panel-resaltado">
                <span class="sobrelinea">Participa</span>
                <h2>¿Ves una situación de riesgo?</h2>
                <p>Comparte un reporte para que el equipo pueda revisarlo.</p>
                <a class="boton boton-oscuro" href="{{ route('riesgos.crear') }}">Crear reporte</a
                ><a class="enlace-lateral" href="{{ route('clima.indice') }}#propuesta-comunidad">Proponer una comunidad →</a>
                ><a class="enlace-lateral" href="{{ route('refugios.proponer') }}">Proponer un refugio →</a>
                ><a class="enlace-lateral" href="{{ route('alertas.indice') }}">Consultar alertas publicadas →</a>
            </aside>
        </div>
        @if (auth()->user()->esProductor() && $productosOcultos->isNotEmpty())
            <article class="panel publicaciones-ocultas">
                <div class="encabezado-panel">
                    <div>
                        <span class="sobrelinea">Visibilidad</span>
                        <h2>Publicaciones ocultas</h2>
                    </div>
                    <small>Solo tú puedes verlas aquí.</small>
                </div>
                <div class="cuadricula-productos">
                    @foreach ($productosOcultos as $producto)
                        @include ('components.tarjeta-producto', ['producto' => $producto])
                    @endforeach
                </div>
            </article>
        @endif
    </section>
@endsection
