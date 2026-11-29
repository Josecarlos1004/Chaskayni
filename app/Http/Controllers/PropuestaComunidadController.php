<?php

namespace App\Http\Controllers;

use App\Models\Comunidad;
use App\Models\PropuestaComunidad;
use App\Services\DatosUbicacionMapa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PropuestaComunidadController extends Controller
{
    /** Recibe una propuesta sin crear ni activar una comunidad. */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(in_array(Auth::user()?->rol, ['comprador', 'productor'], true), 403);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:120'],
            'ciudad' => ['nullable', 'string', 'max:120'],
            'distrito' => ['nullable', 'string', 'max:120'],
            'provincia' => ['required', 'string', 'max:120'],
            'altitud_msnm' => ['nullable', 'integer', 'between:0,8000'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
        ]);

        $nombre = mb_strtolower(trim($datos['nombre']));
        $existeRegistrada = Comunidad::query()
            ->whereRaw('LOWER(nombre) = ?', [$nombre])
            ->exists();
        $existePendiente = PropuestaComunidad::query()
            ->where('estado', 'pendiente')
            ->whereRaw('LOWER(nombre) = ?', [$nombre])
            ->exists();

        if ($existeRegistrada) {
            throw ValidationException::withMessages([
                'nombre' => 'Ya existe una comunidad registrada con ese nombre. Selecciónala en la lista.',
            ]);
        }
        if ($existePendiente) {
            throw ValidationException::withMessages([
                'nombre' => 'Ya existe una propuesta pendiente con ese nombre.',
            ]);
        }

        PropuestaComunidad::create([
            ...$datos,
            'usuario_id' => Auth::id(),
            'estado' => 'pendiente',
        ]);

        return redirect()->route('clima.indice')
            ->with('success', 'Tu propuesta fue enviada a administración para su revisión. Aún no está publicada.');
    }

    /** Devuelve datos geográficos aproximados para los formularios de propuesta. */
    public function ubicacion(Request $request, DatosUbicacionMapa $datosUbicacion): JsonResponse
    {
        abort_unless(in_array(Auth::user()?->rol, ['comprador', 'productor', 'administrador'], true), 403);
        $coordenadas = $request->validate([
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return response()->json($datosUbicacion->buscar((float) $coordenadas['latitud'], (float) $coordenadas['longitud']));
    }
}
