<?php

namespace App\Http\Controllers;

use App\Models\AlertaHelada;
use App\Models\Pedido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PanelController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $usuario = Auth::user();

        if ($usuario->esAdministrador()) {
            return redirect()->route('administracion.panel');
        }

        $consultaPedidos = Pedido::query();
        if ($usuario->esProductor()) {
            $consultaPedidos->whereHas(
                'detalles.producto',
                fn ($consulta) => $consulta->where('usuario_id', $usuario->id),
            );
        } else {
            $consultaPedidos->where('comprador_id', $usuario->id);
        }

        $cantidadPedidos = (clone $consultaPedidos)->count();
        $pedidosRecientes = (clone $consultaPedidos)
            ->with('detalles.producto')
            ->latest()
            ->take(5)
            ->get();

        return view('panel', [
            'cantidadPublicaciones' => $usuario->productos()->count(),
            'productosOcultos' => $usuario->esProductor()
                ? $usuario->productos()->with(['vendedor', 'comunidad'])->where('estado', 'oculto')->latest()->get()
                : collect(),
            'cantidadPedidos' => $cantidadPedidos,
            'cantidadAlertas' => AlertaHelada::activas()->count(),
            'pedidosRecientes' => $pedidosRecientes,
        ]);
    }
}
