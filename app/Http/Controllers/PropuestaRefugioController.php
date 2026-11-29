<?php

namespace App\Http\Controllers;

use App\Models\Comunidad;
use App\Models\PropuestaRefugio;
use App\Models\Refugio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PropuestaRefugioController extends Controller
{
    public function index(): View
    {
        $this->verificarParticipante();

        return view('refugios.proponer', [
            'comunidades' => Comunidad::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'misPropuestas' => PropuestaRefugio::where('usuario_id', Auth::id())->latest()->limit(10)->get(),
        ]);
    }

    /** Recibe una propuesta pendiente, sin publicar el refugio en el mapa. */
    public function store(Request $request): RedirectResponse
    {
        $this->verificarParticipante();
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:160'],
            'direccion' => ['required', 'string', 'max:255'],
            'ciudad' => ['nullable', 'string', 'max:120'],
            'distrito' => ['nullable', 'string', 'max:120'],
            'provincia' => ['nullable', 'string', 'max:120'],
            'altitud_msnm' => ['nullable', 'integer', 'between:0,8000'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'capacidad' => ['required', 'integer', 'between:0,100000'],
            'comunidad_id' => ['nullable', Rule::exists('comunidades', 'id')->where('activo', true)],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
        ]);

        $datos['nombre'] = trim($datos['nombre']);
        $datos['direccion'] = trim($datos['direccion']);

        $nombre = mb_strtolower(trim($datos['nombre']));
        $direccion = mb_strtolower(trim($datos['direccion']));
        $coincide = static fn ($consulta) => $consulta
            ->whereRaw('LOWER(nombre) = ?', [$nombre])
            ->whereRaw('LOWER(direccion) = ?', [$direccion]);

        if ($coincide(Refugio::query())->exists()) {
            throw ValidationException::withMessages([
                'nombre' => 'Ya existe un refugio con ese nombre y dirección. Revisa el mapa antes de enviar otra propuesta.',
            ]);
        }
        if ($coincide(PropuestaRefugio::query()->where('estado', 'pendiente'))->exists()) {
            throw ValidationException::withMessages([
                'nombre' => 'Ya existe una propuesta pendiente para ese refugio.',
            ]);
        }

        PropuestaRefugio::create([
            ...$datos,
            'usuario_id' => Auth::id(),
            'estado' => 'pendiente',
        ]);

        return redirect()->route('refugios.proponer')
            ->with('success', 'Tu propuesta de refugio fue enviada a administración. Se publicará solo si la aprueban.');
    }

    private function verificarParticipante(): void
    {
        abort_unless(in_array(Auth::user()?->rol, ['comprador', 'productor'], true), 403);
    }
}