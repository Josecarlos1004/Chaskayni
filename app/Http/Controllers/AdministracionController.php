<?php

namespace App\Http\Controllers;

use App\Models\AlertaHelada;
use App\Models\Comunidad;
use App\Models\ConsultaContacto;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\PropuestaComunidad;
use App\Models\PropuestaRefugio;
use App\Models\Refugio;
use App\Models\ReporteRiesgo;
use App\Models\Usuario;
use App\Services\ClimaComunidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AdministracionController extends Controller
{
    private function verificarAdministrador(): void
    {
        abort_unless(Auth::user()->esAdministrador(), 403, 'Esta sección es solo para administración.');
    }

    /** Resume los indicadores principales y enlaza las herramientas administrativas. */
    public function panel(): View
    {
        $this->verificarAdministrador();

        return view('administracion.panel', $this->datosEstadisticos());
    }

    /** Entrega datos recientes al panel para actualizar el gráfico sin recargar. */
    public function estadisticas(): JsonResponse
    {
        $this->verificarAdministrador();

        return response()->json($this->datosEstadisticos());
    }

    /** Resume los indicadores actuales que utiliza el gráfico del panel. */
    private function datosEstadisticos(): array
    {
        $indicadores = [
            'usuarios' => Usuario::count(),
            'cuentas_pendientes' => Schema::hasColumn('users', 'aprobado_en') ? Usuario::whereNull('aprobado_en')->count() : 0,
            'productos' => Producto::where('estado', 'disponible')->count(),
            'pedidos_pendientes' => Pedido::where('estado', 'pendiente')->count(),
            'reportes_pendientes' => ReporteRiesgo::where('estado', 'pendiente')->count(),
            'alertas_activas' => AlertaHelada::activas()->count(),
            'refugios_activos' => Refugio::where('activo', true)->count(),
            'propuestas_comunidades_pendientes' => PropuestaComunidad::where('estado', 'pendiente')->count(),
        ];

        return [
            'indicadores' => $indicadores,
            'grafico' => [
                'series' => [
                    'usuarios' => $indicadores['usuarios'],
                    'productos' => $indicadores['productos'],
                    'pedidos' => $indicadores['pedidos_pendientes'],
                    'reportes' => $indicadores['reportes_pendientes'],
                ],
            ],
            'actualizado_en' => now()->format('H:i:s'),
        ];
    }

    /** Lista cuentas para que administración pueda revisar roles y accesos. */
    public function listarUsuarios(): View
    {
        $this->verificarAdministrador();

        $consultaUsuarios = Usuario::with('comunidad');
        if (Schema::hasColumn('users', 'aprobado_en')) {
            $consultaUsuarios->orderBy('aprobado_en');
        }

        return view('administracion.usuarios', [
            'usuarios' => $consultaUsuarios->orderBy('name')->paginate(15),
            'comunidades' => Comunidad::orderBy('nombre')->get(['id', 'nombre', 'activo']),
        ]);
    }

    /** Muestra los mensajes recibidos para que administración pueda responderlos. */
    public function listarConsultas(): View
    {
        $this->verificarAdministrador();

        return view('administracion.consultas', [
            'consultas' => ConsultaContacto::latest()->paginate(15),
        ]);
    }

    public function marcarConsultaLeida(ConsultaContacto $consulta): RedirectResponse
    {
        $this->verificarAdministrador();
        $consulta->update(['leido_en' => $consulta->leido_en ?? now()]);

        return back()->with('success', 'La consulta quedó marcada como leída.');
    }

    /** Muestra todas las publicaciones, incluidas las ocultas, para administración. */
    public function listarProductos(): View
    {
        $this->verificarAdministrador();

        return view('administracion.productos', [
            'productos' => Producto::with(['vendedor', 'comunidad'])->latest()->paginate(12),
        ]);
    }

    /** Muestra todas las alertas, incluso las que ya fueron cerradas. */
    public function listarAlertas(): View
    {
        $this->verificarAdministrador();

        return view('administracion.alertas', [
            'alertas' => AlertaHelada::with(['comunidad', 'autor', 'reporteOrigen'])->latest()->paginate(15),
            'reportesPendientes' => ReporteRiesgo::where('estado', 'pendiente')->count(),
        ]);
    }

    /** Abre la edición de un reporte antes de que se apruebe y se publique como alerta. */
    public function editarReporte(ReporteRiesgo $reporteRiesgo): View
    {
        $this->verificarAdministrador();
        abort_unless(in_array($reporteRiesgo->estado, ['pendiente', 'revisado'], true), 404);

        return view('administracion.editar-reporte', [
            'reporte' => $reporteRiesgo,
            'comunidades' => Comunidad::where('activo', true)
                ->orWhere('id', $reporteRiesgo->comunidad_id)
                ->orderBy('nombre')
                ->get(),
        ]);
    }

    /** Actualiza el contenido de un reporte mientras todavía está en revisión. */
    public function actualizarReporte(Request $request, ReporteRiesgo $reporteRiesgo): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'tipo' => ['required', 'in:clima,refugio,otro'],
            'tipo_personalizado' => ['exclude_unless:tipo,otro', 'required', 'string', 'min:3', 'max:100'],
            'titulo' => ['required', 'string', 'max:160'],
            'descripcion' => ['required', 'string', 'max:3000'],
            'comunidad_id' => ['nullable', Rule::exists('comunidades', 'id')
                ->where(fn ($consulta) => $consulta->where('activo', true)->orWhere('id', $reporteRiesgo->comunidad_id))],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
            'ubicacion_detallada' => ['nullable', 'string', 'max:500'],
            'prioridad' => ['required', 'in:alta,media,baja'],
        ]);
        $datos['tipo_personalizado'] = $datos['tipo'] === 'otro' ? ($datos['tipo_personalizado'] ?? null) : null;

        DB::transaction(function () use ($reporteRiesgo, $datos): void {
            $reporte = ReporteRiesgo::query()->lockForUpdate()->findOrFail($reporteRiesgo->id);
            if (! in_array($reporte->estado, ['pendiente', 'revisado'], true)) {
                throw ValidationException::withMessages(['reporte' => 'Solo se pueden editar reportes que siguen en revisión.']);
            }
            $reporte->update($datos);
        });

        return redirect()->route('administracion.reportes.indice')
            ->with('success', 'Se actualizaron los datos del reporte. Ya puedes revisarlo y aprobarlo.');
    }

    /** Actualiza rol y acceso sin permitir que se desactive al último administrador. */
    public function actualizarUsuario(Request $request, Usuario $usuario): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'rol' => ['required', 'in:productor,comprador,administrador'],
            'activo' => ['required', 'boolean'],
            'aprobado' => ['required', 'boolean'],
            'comunidad_id' => ['nullable', Rule::exists('comunidades', 'id')],
        ]);

        $activo = (bool) $datos['activo'];
        $comunidadId = array_key_exists('comunidad_id', $datos) ? $datos['comunidad_id'] : $usuario->comunidad_id;
        if ((bool) $datos['aprobado'] && $datos['rol'] !== 'administrador'
            && (! $comunidadId || ! Comunidad::whereKey($comunidadId)->where('activo', true)->exists())) {
            return back()->withErrors(['comunidad_id' => 'Asigna una comunidad activa antes de aprobar esta cuenta.'])->withInput();
        }
        $datos['comunidad_id'] = $comunidadId;
        if ($usuario->is(Auth::user()) && ($datos['rol'] !== 'administrador' || ! $activo || ! (bool) $datos['aprobado'])) {
            return back()->withErrors(['cuenta' => 'No puedes quitarte el rol de administrador ni desactivar tu propia cuenta.']);
        }

        return DB::transaction(function () use ($usuario, $datos, $activo): RedirectResponse {
            // Serializa cambios de administración para proteger la última cuenta activa.
            $administradoresActivos = Usuario::where('rol', 'administrador')
                ->where('activo', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $seRetiraUltimoAdministrador = $usuario->rol === 'administrador'
                && $usuario->activo
                && ($datos['rol'] !== 'administrador' || ! $activo)
                && $administradoresActivos->count() <= 1;

            if ($seRetiraUltimoAdministrador) {
                return back()->withErrors(['cuenta' => 'Debe quedar al menos una cuenta administradora activa.']);
            }

            $usuario->update([
                'rol' => $datos['rol'],
                'comunidad_id' => $datos['comunidad_id'] ?? null,
                'comunidad_propuesta' => (bool) $datos['aprobado'] ? null : $usuario->comunidad_propuesta,
                'distrito_propuesto' => (bool) $datos['aprobado'] ? null : $usuario->distrito_propuesto,
                'activo' => $activo,
                'aprobado_en' => (bool) $datos['aprobado'] ? ($usuario->aprobado_en ?? now()) : null,
            ]);

            return back()->with('success', 'Se actualizaron los permisos de la cuenta.');
        });
    }

    /** Elimina una cuenta solo si no tiene información vinculada que dependa de ella. */
    public function eliminarUsuario(Usuario $usuario): RedirectResponse
    {
        $this->verificarAdministrador();

        if ($usuario->is(Auth::user())) {
            return back()->withErrors(['cuenta' => 'No puedes eliminar la cuenta con la que tienes abierta esta sesión.']);
        }

        $administradoresActivos = Usuario::where('rol', 'administrador')->where('activo', true)->count();
        if ($usuario->rol === 'administrador' && $usuario->activo && $administradoresActivos <= 1) {
            return back()->withErrors(['cuenta' => 'No se puede eliminar la última cuenta administradora activa.']);
        }

        $tieneRegistros = $usuario->productos()->exists()
            || $usuario->pedidos()->exists()
            || ReporteRiesgo::where('reportante_id', $usuario->id)->exists()
            || AlertaHelada::where('creado_por', $usuario->id)->exists();

        if ($tieneRegistros) {
            return back()->withErrors(['cuenta' => 'Esta cuenta tiene publicaciones, pedidos o aportes vinculados. Desactívala para conservar el historial.']);
        }

        $usuario->delete();

        return back()->with('success', 'Se eliminó la cuenta.');
    }

    public function listarComunidades(): View
    {
        $this->verificarAdministrador();

        return view('administracion.comunidades', [
            'comunidades' => Comunidad::withCount(['usuarios', 'productos'])->orderBy('nombre')->get(),
            'propuestas' => PropuestaComunidad::with('proponente')->where('estado', 'pendiente')->oldest()->get(),
        ]);
    }

    /** Aprueba o rechaza una propuesta; solo la aprobación crea o asocia una comunidad. */
    public function resolverPropuestaComunidad(Request $request, PropuestaComunidad $propuestaComunidad): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'estado' => ['required', Rule::in(['aprobada', 'rechazada'])],
            'observacion_administrativa' => ['nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($datos, $propuestaComunidad): RedirectResponse {
            $propuesta = PropuestaComunidad::query()->lockForUpdate()->findOrFail($propuestaComunidad->id);
            if ($propuesta->estado !== 'pendiente') {
                return back()->withErrors(['propuesta' => 'Esta propuesta ya fue revisada.']);
            }

            $comunidadId = null;
            if ($datos['estado'] === 'aprobada') {
                $coincidencias = Comunidad::query()
                    ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($propuesta->nombre)])
                    ->get();
                $existente = $coincidencias->first(fn (Comunidad $comunidad): bool => mb_strtolower($comunidad->provincia) === mb_strtolower($propuesta->provincia)
                    && mb_strtolower((string) $comunidad->distrito) === mb_strtolower((string) $propuesta->distrito)
                );

                if ($coincidencias->isNotEmpty() && ! $existente) {
                    return back()->withErrors(['propuesta' => 'Ya hay una comunidad con ese nombre en otra ubicación. Revisa los datos antes de aprobarla.']);
                }
                if ($existente && ! $existente->activo) {
                    return back()->withErrors(['propuesta' => 'La comunidad coincidente está inactiva. Actívala desde Comunidades antes de aprobar esta solicitud.']);
                }

                $comunidad = $existente ?? Comunidad::create([
                    'nombre' => $propuesta->nombre,
                    'distrito' => $propuesta->distrito,
                    'provincia' => $propuesta->provincia,
                    'altitud_msnm' => $propuesta->altitud_msnm,
                    'latitud' => $propuesta->latitud,
                    'longitud' => $propuesta->longitud,
                    'activo' => true,
                ]);
                $comunidadId = $comunidad->id;
            }

            $propuesta->update([
                'estado' => $datos['estado'],
                'revisado_por' => Auth::id(),
                'revisado_en' => now(),
                'comunidad_id' => $comunidadId,
                'observacion_administrativa' => $datos['observacion_administrativa'] ?? null,
            ]);

            return back()->with('success', $datos['estado'] === 'aprobada'
                ? 'Propuesta aprobada. La comunidad ya está disponible en el catálogo.'
                : 'Propuesta rechazada; la comunidad no fue agregada.');
        });
    }

    public function guardarComunidad(Request $request): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', 'unique:comunidades,nombre'],
            'distrito' => ['nullable', 'string', 'max:120'],
            'provincia' => ['required', 'string', 'max:120'],
            'altitud_msnm' => ['nullable', 'integer', 'between:0,8000'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
        ]);

        Comunidad::create($datos);

        return back()->with('success', 'La comunidad quedó registrada.');
    }

    /** Edita datos de una comunidad y permite suspender nuevas asociaciones. */
    public function actualizarComunidad(Request $request, Comunidad $comunidad): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', Rule::unique('comunidades', 'nombre')->ignore($comunidad->id)],
            'distrito' => ['nullable', 'string', 'max:120'],
            'provincia' => ['required', 'string', 'max:120'],
            'altitud_msnm' => ['nullable', 'integer', 'between:0,8000'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'activo' => ['required', 'boolean'],
        ]);
        $comunidad->update([...$datos, 'activo' => (bool) $datos['activo']]);

        return back()->with('success', 'Se actualizaron los datos de la comunidad.');
    }

    /** Elimina la comunidad; conserva las personas y publicaciones sin esa asociación. */
    public function eliminarComunidad(Comunidad $comunidad): RedirectResponse
    {
        $this->verificarAdministrador();
        $comunidad->delete();

        return back()->with('success', 'Se eliminó la comunidad. Los registros relacionados se conservaron sin comunidad asociada.');
    }

    public function crearAlerta(): View
    {
        $this->verificarAdministrador();

        return view('administracion.crear-alerta', [
            'comunidades' => Comunidad::where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    /** Registra una comunidad activa desde el formulario de alertas. */
    public function guardarComunidadRapida(Request $request): JsonResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', 'unique:comunidades,nombre'],
            'distrito' => ['nullable', 'string', 'max:120'],
            'provincia' => ['required', 'string', 'max:120'],
            'altitud_msnm' => ['nullable', 'integer', 'between:0,8000'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
        ]);

        $comunidad = Comunidad::create([...$datos, 'activo' => true]);

        if (! $request->expectsJson()) {
            return redirect()->route('administracion.alertas.crear')
                ->with('success', 'La comunidad se registró. Ya puedes seleccionarla para la alerta.')
                ->with('comunidadCreadaId', $comunidad->id);
        }

        return response()->json([
            'id' => $comunidad->id,
            'nombre' => $comunidad->nombre,
            'altitud_msnm' => $comunidad->altitud_msnm,
            'latitud' => $comunidad->latitud,
            'longitud' => $comunidad->longitud,
        ], 201);
    }

    /** Completa distrito, provincia y altitud a partir del punto elegido. */
    public function datosUbicacionComunidad(Request $request): JsonResponse
    {
        $this->verificarAdministrador();
        $coordenadas = $request->validate([
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $latitud = number_format((float) $coordenadas['latitud'], 5, '.', '');
        $longitud = number_format((float) $coordenadas['longitud'], 5, '.', '');
        $claveCache = 'datos-comunidad:'.sha1($latitud.','.$longitud);

        $datos = Cache::remember($claveCache, now()->addHours(6), function () use ($latitud, $longitud): array {
            $propiedades = [];
            try {
                $respuestaLugar = Http::acceptJson()
                    ->withHeaders(['User-Agent' => config('app.name').' (registro de comunidades)', 'Accept-Language' => 'es'])
                    ->timeout(5)
                    ->get(config('services.photon.url'), ['lat' => $latitud, 'lon' => $longitud, 'lang' => 'es', 'countrycode' => 'PE']);

                if ($respuestaLugar->successful()) {
                    $propiedades = $respuestaLugar->json('features.0.properties', []);
                }
            } catch (Throwable) {
                // La altitud todavía puede obtenerse aunque falle la búsqueda del nombre.
            }

            $altitud = null;
            try {
                $respuestaAltitud = Http::acceptJson()
                    ->timeout(5)
                    ->get('https://api.open-meteo.com/v1/elevation', [
                        'latitude' => $latitud,
                        'longitude' => $longitud,
                    ]);
                $valorAltitud = $respuestaAltitud->json('elevation.0');
                if ($respuestaAltitud->successful() && is_numeric($valorAltitud)) {
                    $altitud = (int) round((float) $valorAltitud);
                }
            } catch (Throwable) {
                // Se dejan vacíos los datos que el proveedor no pudo determinar.
            }

            return [
                'distrito' => $propiedades['district'] ?? $propiedades['locality'] ?? null,
                'provincia' => $propiedades['county'] ?? $propiedades['city'] ?? null,
                'altitud_msnm' => $altitud,
            ];
        });

        return response()->json($datos);
    }

    /** Actualiza las coordenadas elegidas en el mapa o recibidas del GPS del dispositivo. */
    public function actualizarCoordenadasComunidad(Request $request, Comunidad $comunidad): JsonResponse
    {
        $this->verificarAdministrador();
        abort_unless($comunidad->activo, 404);

        $datos = $request->validate([
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $comunidad->update($datos);

        return response()->json([
            'mensaje' => 'Se actualizaron las coordenadas de la comunidad.',
            'latitud' => (float) $comunidad->latitud,
            'longitud' => (float) $comunidad->longitud,
        ]);
    }

    /** Consulta el pronóstico con las coordenadas registradas de la comunidad. */
    public function climaComunidad(Comunidad $comunidad, ClimaComunidad $consultaClima): JsonResponse
    {
        $this->verificarAdministrador();
        abort_unless($comunidad->activo, 404);

        if ($comunidad->latitud === null || $comunidad->longitud === null) {
            return response()->json([
                'mensaje' => 'Esta comunidad aún no tiene coordenadas. Selecciónalas en el mapa de comunidades o ingresa la temperatura manualmente.',
            ], 422);
        }

        try {
            return response()->json($consultaClima->consultar($comunidad));
        } catch (Throwable) {
            return response()->json([
                'mensaje' => 'No se pudo obtener el clima de esta comunidad. Puedes ingresar la temperatura manualmente.',
            ], 503);
        }
    }

    /** Consulta el pronóstico para el punto elegido, aunque no pertenezca a una comunidad registrada. */
    public function climaUbicacion(Request $request, ClimaComunidad $consultaClima): JsonResponse
    {
        $this->verificarAdministrador();
        $coordenadas = $request->validate([
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ]);

        try {
            $punto = new Comunidad([
                'nombre' => 'Ubicación seleccionada',
                'provincia' => 'Cusco',
                'latitud' => $coordenadas['latitud'],
                'longitud' => $coordenadas['longitud'],
            ]);

            return response()->json($consultaClima->consultar($punto));
        } catch (Throwable) {
            return response()->json([
                'mensaje' => 'No se pudo obtener el clima para este punto. Puedes ingresar la temperatura manualmente.',
            ], 503);
        }
    }

    /** Muestra una foto de alerta solo dentro del panel administrativo. */
    public function verFotoAlerta(AlertaHelada $alertaHelada): StreamedResponse
    {
        $this->verificarAdministrador();
        abort_unless($alertaHelada->foto && Storage::disk('public')->exists($alertaHelada->foto), 404);

        return Storage::disk('public')->response($alertaHelada->foto, 'foto-alerta-'.$alertaHelada->id, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /** Solo las alertas manuales se editan aquí; los reportes se administran desde su revisión. */
    public function editarAlerta(AlertaHelada $alertaHelada): View
    {
        $this->verificarAdministrador();
        abort_if($alertaHelada->reporte_riesgo_id, 404);

        return view('administracion.editar-alerta', [
            'alerta' => $alertaHelada,
            'comunidades' => Comunidad::where('activo', true)
                ->orWhere('id', $alertaHelada->comunidad_id)
                ->orderBy('nombre')
                ->get(),
        ]);
    }

    public function actualizarAlerta(Request $request, AlertaHelada $alertaHelada): RedirectResponse
    {
        $this->verificarAdministrador();
        abort_if($alertaHelada->reporte_riesgo_id, 404);
        $datos = $request->validate([
            'tipo' => ['required', 'in:clima,refugio,otro'],
            'tipo_personalizado' => ['exclude_unless:tipo,otro', 'required', 'string', 'min:3', 'max:100'],
            'titulo' => ['required', 'string', 'max:160'],
            'mensaje' => ['required', 'string', 'max:3000'],
            'nivel' => ['required', 'in:informacion,precaucion,urgente'],
            'comunidad_id' => ['nullable', Rule::exists('comunidades', 'id')->where(fn ($consulta) => $consulta->where('activo', true)->orWhere('id', $alertaHelada->comunidad_id))],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'quitar_foto' => ['nullable', 'boolean'],
        ]);
        $datos['tipo_personalizado'] = $datos['tipo'] === 'otro' ? ($datos['tipo_personalizado'] ?? null) : null;
        $foto = $datos['foto'] ?? null;
        $quitarFoto = (bool) ($datos['quitar_foto'] ?? false);
        unset($datos['foto'], $datos['quitar_foto']);
        $rutaNueva = null;
        $rutaAnterior = $alertaHelada->foto;

        try {
            if ($foto) {
                $rutaNueva = $foto->store('alertas', 'public');
                if (! $rutaNueva) {
                    throw ValidationException::withMessages(['foto' => 'No se pudo guardar la fotografía. Inténtalo nuevamente.']);
                }
            }
            $datos['foto'] = $rutaNueva ?: ($quitarFoto ? null : $rutaAnterior);
            $alertaHelada->update($datos);
        } catch (Throwable $error) {
            if ($rutaNueva) {
                Storage::disk('public')->delete($rutaNueva);
            }
            throw $error;
        }
        if ($rutaAnterior && $rutaAnterior !== $alertaHelada->foto) {
            Storage::disk('public')->delete($rutaAnterior);
        }

        return redirect()->route('administracion.alertas.indice')->with('success', 'Se actualizaron los datos de la alerta.');
    }

    public function guardarAlerta(Request $request): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'tipo' => ['required', 'in:refugio,otro'],
            'tipo_personalizado' => ['exclude_unless:tipo,otro', 'required', 'string', 'min:3', 'max:100'],
            'titulo' => ['required', 'string', 'max:160'],
            'mensaje' => ['required', 'string', 'max:3000'],
            'nivel' => ['required', 'in:informacion,precaucion,urgente'],
            'comunidad_id' => ['nullable', Rule::exists('comunidades', 'id')->where('activo', true)],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $datos['tipo_personalizado'] = $datos['tipo'] === 'otro' ? ($datos['tipo_personalizado'] ?? null) : null;
        $foto = $datos['foto'] ?? null;
        unset($datos['foto']);
        $rutaFoto = null;

        try {
            if ($foto) {
                $rutaFoto = $foto->store('alertas', 'public');
                if (! $rutaFoto) {
                    throw ValidationException::withMessages(['foto' => 'No se pudo guardar la fotografía. Inténtalo nuevamente.']);
                }
            }
            AlertaHelada::create([...$datos, 'foto' => $rutaFoto, 'creado_por' => Auth::id(), 'estado' => 'publicada']);
        } catch (Throwable $error) {
            if ($rutaFoto) {
                Storage::disk('public')->delete($rutaFoto);
            }
            throw $error;
        }

        return redirect()->route('alertas.indice')->with('success', 'La alerta fue publicada por administración.');
    }

    public function evaluarTemperatura(Request $request): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'comunidad_id' => ['nullable', Rule::exists('comunidades', 'id')->where('activo', true)],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'temperatura_c' => ['required', 'numeric', 'between:-80,60'],
            'indicaciones' => ['nullable', 'string', 'max:1000'],
        ]);
        $temperatura = round((float) $datos['temperatura_c'], 2);

        if ($temperatura >= 0) {
            return back()->withErrors([
                'temperatura_c' => 'Con 0 °C o más no se genera una alerta de helada.',
            ])->withInput();
        }

        $riesgo = match (true) {
            $temperatura <= -5 => 'alto',
            $temperatura <= -2 => 'medio',
            default => 'bajo',
        };
        $nivelAviso = match ($riesgo) {
            'alto' => 'urgente',
            'medio' => 'precaucion',
            default => 'informacion',
        };

        $comunidad = isset($datos['comunidad_id']) ? Comunidad::find($datos['comunidad_id']) : null;
        $latitud = $datos['latitud'] ?? $comunidad?->latitud;
        $longitud = $datos['longitud'] ?? $comunidad?->longitud;

        AlertaHelada::create([
            'creado_por' => Auth::id(),
            'comunidad_id' => $datos['comunidad_id'] ?? null,
            'latitud' => $latitud,
            'longitud' => $longitud,
            'tipo' => 'clima',
            'titulo' => 'Riesgo '.$riesgo.' de helada',
            'mensaje' => 'Temperatura prevista: '.$temperatura.' °C. Revisa las medidas de protección frente a heladas recomendadas para la ubicación indicada.'.(! empty($datos['indicaciones']) ? "\n\n".$datos['indicaciones'] : ''),
            'nivel' => $nivelAviso,
            'temperatura_c' => $temperatura,
            'nivel_riesgo' => $riesgo,
            'fecha_inicio' => now(),
            'estado' => 'publicada',
        ]);

        return redirect()->route('alertas.indice')->with('success', 'Se evaluó la temperatura y se publicó la alerta.');
    }

    public function cerrarAlerta(AlertaHelada $alertaHelada): RedirectResponse
    {
        $this->verificarAdministrador();
        abort_unless($alertaHelada->estado === 'publicada', 404);

        $alertaHelada->update([
            'estado' => 'cerrada',
            'cerrado_en' => now(),
        ]);

        return back()->with('success', 'La alerta se cerró.');
    }

    /** Elimina una alerta individual publicada o cerrada por administración. */
    public function eliminarAlerta(AlertaHelada $alertaHelada): RedirectResponse
    {
        $this->verificarAdministrador();
        $rutaFoto = $alertaHelada->foto;
        $alertaHelada->delete();
        if ($rutaFoto) {
            Storage::disk('public')->delete($rutaFoto);
        }

        return back()->with('success', 'Se eliminó la alerta.');
    }

    public function listarReportes(): View
    {
        $this->verificarAdministrador();

        return view('administracion.reportes', [
            'reportes' => ReporteRiesgo::with(['reportante', 'comunidad'])
                ->orderByRaw("CASE estado WHEN 'pendiente' THEN 0 WHEN 'revisado' THEN 1 WHEN 'publicado' THEN 2 ELSE 3 END")
                ->orderByRaw("CASE prioridad WHEN 'alta' THEN 0 WHEN 'media' THEN 1 WHEN 'baja' THEN 2 ELSE 3 END")
                ->oldest('created_at')
                ->paginate(15),
            'reportesPendientes' => ReporteRiesgo::where('estado', 'pendiente')->count(),
        ]);
    }

    /** Muestra evidencia privada solo al administrador que revisa el reporte. */
    public function verEvidenciaReporte(ReporteRiesgo $reporteRiesgo): StreamedResponse
    {
        $this->verificarAdministrador();
        $rutaEvidencia = $reporteRiesgo->foto_evidencia;
        abort_unless($rutaEvidencia && Storage::disk('privado')->exists($rutaEvidencia), 404);

        return Storage::disk('privado')->response(
            $rutaEvidencia,
            'evidencia-reporte-'.$reporteRiesgo->id,
            [
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    /** Reemplaza evidencia privada solo mientras el reporte siga en revisión. */
    public function actualizarEvidenciaReporte(Request $request, ReporteRiesgo $reporteRiesgo): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate(['foto_evidencia' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $rutaNueva = $datos['foto_evidencia']->store('evidencias-reportes', 'privado');
        if (! $rutaNueva) {
            throw ValidationException::withMessages(['foto_evidencia' => 'No se pudo guardar la fotografía. Inténtalo nuevamente.']);
        }

        try {
            $rutaAnterior = DB::transaction(function () use ($reporteRiesgo, $rutaNueva): ?string {
                $reporte = ReporteRiesgo::query()->lockForUpdate()->findOrFail($reporteRiesgo->id);
                if (! in_array($reporte->estado, ['pendiente', 'revisado', 'publicado'], true)) {
                    throw ValidationException::withMessages(['reporte' => 'Solo se puede cambiar la evidencia de reportes pendientes, en revisión o publicados.']);
                }
                $anterior = $reporte->foto_evidencia;
                $reporte->update(['foto_evidencia' => $rutaNueva]);

                return $anterior;
            });
        } catch (Throwable $error) {
            Storage::disk('privado')->delete($rutaNueva);
            throw $error;
        }
        if ($rutaAnterior && $rutaAnterior !== $rutaNueva) {
            Storage::disk('privado')->delete($rutaAnterior);
        }

        return back()->with('success', 'Se reemplazó la evidencia privada del reporte.');
    }

    public function revisarReporte(Request $request, ReporteRiesgo $reporteRiesgo): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate(['estado' => ['required', 'in:publicado,descartado']]);

        return DB::transaction(function () use ($reporteRiesgo, $datos): RedirectResponse {
            // Bloquea el reporte para evitar que dos aprobaciones creen alertas duplicadas.
            $reporte = ReporteRiesgo::query()->lockForUpdate()->findOrFail($reporteRiesgo->id);

            if (! in_array($reporte->estado, ['pendiente', 'revisado', 'publicado'], true)) {
                return back()->withErrors(['reporte' => 'Este reporte ya fue revisado.']);
            }

            if ($datos['estado'] === 'descartado') {
                $reporte->update(['estado' => 'descartado']);

                return back()->with('success', 'El reporte fue descartado.');
            }

            // La aprobación publica una alerta relacionada que conserva el origen del aviso.
            $reporte->alerta()->firstOrCreate([], [
                'creado_por' => Auth::id(),
                'comunidad_id' => $reporte->comunidad_id,
                'tipo' => in_array($reporte->tipo, ['clima', 'refugio', 'otro'], true) ? $reporte->tipo : 'clima',
                'tipo_personalizado' => $reporte->tipo === 'otro' ? $reporte->tipo_personalizado : null,
                'titulo' => $reporte->titulo,
                'mensaje' => $reporte->descripcion,
                'nivel' => 'precaucion',
                'fecha_inicio' => now(),
                'estado' => 'publicada',
            ]);
            $reporte->update(['estado' => 'publicado']);

            return back()->with('success', 'El reporte fue aprobado y publicado como alerta comunitaria.');
        });
    }

    /** Elimina un reporte individual después de que administración confirma la acción. */
    public function eliminarReporte(ReporteRiesgo $reporteRiesgo): RedirectResponse
    {
        $this->verificarAdministrador();
        $rutaEvidencia = $reporteRiesgo->foto_evidencia;
        $reporteRiesgo->delete();
        if ($rutaEvidencia) {
            Storage::disk('privado')->delete($rutaEvidencia);
        }

        return back()->with('success', 'Se eliminó el reporte comunitario.');
    }

    /** Cancela y elimina un pedido; devuelve existencias si seguía pendiente o aceptado. */
    public function eliminarPedido(Pedido $pedido): RedirectResponse
    {
        $this->verificarAdministrador();

        DB::transaction(function () use ($pedido): void {
            $pedidoBloqueado = Pedido::query()->lockForUpdate()->findOrFail($pedido->id);
            $detalles = $pedidoBloqueado->detalles()->orderBy('id')->lockForUpdate()->get();

            if (in_array($pedidoBloqueado->estado, ['pendiente', 'aceptado', 'preparando', 'en_camino'], true)) {
                foreach ($detalles as $detalle) {
                    $producto = Producto::query()->lockForUpdate()->find($detalle->producto_id);
                    if ($producto) {
                        $producto->cantidad = round((float) $producto->cantidad + (float) $detalle->cantidad, 2);
                        if ($producto->estado === 'agotado' && (float) $producto->cantidad > 0) {
                            $producto->estado = 'disponible';
                        }
                        $producto->save();
                    }
                }
            }

            $pedidoBloqueado->delete();
        });

        return back()->with('success', 'Se eliminó el pedido y se ajustaron las existencias cuando correspondía.');
    }

    public function listarRefugios(): View
    {
        $this->verificarAdministrador();

        return view('administracion.refugios', [
            'comunidades' => Comunidad::where('activo', true)->orderBy('nombre')->get(),
            'comunidadesTodas' => Comunidad::orderBy('nombre')->get(),
            'refugios' => Refugio::with('comunidad')->latest()->get(),
            'propuestas' => PropuestaRefugio::with(['proponente', 'comunidad'])->where('estado', 'pendiente')->oldest()->get(),
            'datosMapa' => ['refugios' => Refugio::where('activo', true)->whereNotNull('latitud')->whereNotNull('longitud')->get(['nombre', 'direccion', 'latitud', 'longitud'])],
        ]);
    }

    /** Aprueba o rechaza propuestas de refugio antes de agregarlas al mapa. */
    public function resolverPropuestaRefugio(Request $request, PropuestaRefugio $propuestaRefugio): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'estado' => ['required', Rule::in(['aprobada', 'rechazada'])],
            'observacion_administrativa' => ['nullable', 'string', 'max:500'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
        ]);

        return DB::transaction(function () use ($datos, $propuestaRefugio): RedirectResponse {
            $propuesta = PropuestaRefugio::query()->lockForUpdate()->findOrFail($propuestaRefugio->id);
            if ($propuesta->estado !== 'pendiente') {
                return back()->withErrors(['propuesta' => 'Esta propuesta ya fue revisada.']);
            }

            $refugioId = null;
            if ($datos['estado'] === 'aprobada') {
                $existente = Refugio::query()
                    ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($propuesta->nombre)])
                    ->whereRaw('LOWER(direccion) = ?', [mb_strtolower($propuesta->direccion)])
                    ->first();

                if ($existente && ! $existente->activo) {
                    return back()->withErrors(['propuesta' => 'Ya existe un refugio coincidente inactivo. Revísalo desde el catálogo antes de aprobar.']);
                }

                $refugio = $existente ?? Refugio::create([
                    'nombre' => $propuesta->nombre,
                    'direccion' => $propuesta->direccion,
                    'descripcion' => $propuesta->descripcion,
                    'capacidad' => $propuesta->capacidad,
                    'comunidad_id' => $propuesta->comunidad_id,
                    'latitud' => $datos['latitud'] ?? $propuesta->latitud,
                    'longitud' => $datos['longitud'] ?? $propuesta->longitud,
                    'activo' => true,
                ]);
                $refugioId = $refugio->id;
            }

            $propuesta->update([
                'estado' => $datos['estado'],
                'revisado_por' => Auth::id(),
                'revisado_en' => now(),
                'refugio_id' => $refugioId,
                'observacion_administrativa' => $datos['observacion_administrativa'] ?? null,
            ]);

            return back()->with('success', $datos['estado'] === 'aprobada'
                ? 'Propuesta aprobada. El refugio ya está en el catálogo.'
                : 'Propuesta rechazada; el refugio no fue agregado.');
        });
    }

    /** Actualiza un refugio y controla si sigue publicado en el mapa. */
    public function actualizarRefugio(Request $request, Refugio $refugio): RedirectResponse
    {
        $this->verificarAdministrador();
        $reglaComunidad = Rule::exists('comunidades', 'id');
        if ((string) $request->input('comunidad_id') !== (string) $refugio->comunidad_id) {
            $reglaComunidad->where('activo', true);
        }
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'direccion' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'capacidad' => ['required', 'integer', 'between:0,100000'],
            'comunidad_id' => ['nullable', $reglaComunidad],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
            'activo' => ['required', 'boolean'],
        ]);
        $refugio->update([...$datos, 'activo' => (bool) $datos['activo']]);

        return back()->with('success', 'Se actualizaron los datos del refugio.');
    }

    /** Elimina el refugio del mapa y del registro administrativo. */
    public function eliminarRefugio(Refugio $refugio): RedirectResponse
    {
        $this->verificarAdministrador();
        $refugio->delete();

        return back()->with('success', 'Se eliminó el refugio.');
    }

    public function guardarRefugio(Request $request): RedirectResponse
    {
        $this->verificarAdministrador();
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'direccion' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'capacidad' => ['required', 'integer', 'between:0,100000'],
            'comunidad_id' => ['nullable', Rule::exists('comunidades', 'id')->where('activo', true)],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        Refugio::create([...$datos, 'activo' => true]);

        return back()->with('success', 'El refugio quedó registrado.');
    }
}
