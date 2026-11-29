<?php

namespace App\Http\Controllers;

use App\Models\Comunidad;
use App\Models\PropuestaComunidad;
use App\Services\ClimaComunidad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Throwable;

class PronosticoComunitarioController extends Controller
{
    public function index(): View
    {
        $this->verificarAcceso();

        return view('clima.indice', [
            'comunidades' => Comunidad::where('activo', true)
                ->whereNotNull('latitud')
                ->whereNotNull('longitud')
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'distrito', 'provincia', 'altitud_msnm', 'latitud', 'longitud']),
            'misPropuestas' => PropuestaComunidad::where('usuario_id', Auth::id())->latest()->limit(8)->get(),
        ]);
    }

    public function comunidad(Comunidad $comunidad, ClimaComunidad $consultaClima): JsonResponse
    {
        $this->verificarAcceso();
        abort_unless($comunidad->activo, 404);

        if ($comunidad->latitud === null || $comunidad->longitud === null) {
            return response()->json(['mensaje' => 'Esta comunidad todavía no tiene una ubicación para consultar el pronóstico.'], 422);
        }

        return $this->consultar($comunidad, $consultaClima);
    }

    public function ubicacion(Request $request, ClimaComunidad $consultaClima): JsonResponse
    {
        $this->verificarAcceso();
        $coordenadas = $request->validate([
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $punto = new Comunidad([
            'nombre' => 'Ubicación seleccionada',
            'provincia' => 'Cusco',
            'latitud' => $coordenadas['latitud'],
            'longitud' => $coordenadas['longitud'],
        ]);

        return $this->consultar($punto, $consultaClima);
    }

    private function consultar(Comunidad $comunidad, ClimaComunidad $consultaClima): JsonResponse
    {
        try {
            return response()->json($consultaClima->consultar($comunidad));
        } catch (Throwable) {
            return response()->json([
                'mensaje' => 'No se pudo obtener el pronóstico ahora. Inténtalo de nuevo más tarde.',
            ], 503);
        }
    }

    private function verificarAcceso(): void
    {
        abort_unless(in_array(Auth::user()?->rol, ['comprador', 'productor'], true), 403);
    }
}
