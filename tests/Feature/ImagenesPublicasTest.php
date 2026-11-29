<?php

namespace Tests\Feature;

use App\Models\AlertaHelada;
use App\Models\Producto;
use App\Models\ReporteRiesgo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImagenesPublicasTest extends TestCase
{
    use RefreshDatabase;

    public function test_foto_de_producto_se_sirve_desde_almacenamiento_publico(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('productos/papa.png', 'contenido-ficticio-de-prueba');
        $productor = Usuario::factory()->create(['rol' => 'productor']);
        $producto = Producto::create([
            'usuario_id' => $productor->id, 'nombre' => 'Papa de prueba', 'cantidad' => 3,
            'unidad' => 'kg', 'precio_unitario' => 4, 'imagen_url' => 'productos/papa.png', 'estado' => 'disponible',
        ]);

        $respuesta = $this->get(route('productos.imagen', $producto))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $cache = $respuesta->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cache);
        $this->assertStringContainsString('max-age=3600', $cache);
    }

    public function test_fotos_de_alerta_solo_se_muestran_mientras_esta_publicada(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('alertas/aviso.png', 'contenido-ficticio-de-prueba');
        $autor = Usuario::factory()->create(['rol' => 'administrador']);
        $publicada = AlertaHelada::create([
            'creado_por' => $autor->id, 'titulo' => 'Aviso con foto', 'mensaje' => 'Alerta de prueba.',
            'foto' => 'alertas/aviso.png', 'nivel' => 'informacion', 'estado' => 'publicada',
        ]);
        $cerrada = AlertaHelada::create([
            'creado_por' => $autor->id, 'titulo' => 'Aviso cerrado', 'mensaje' => 'Alerta de prueba cerrada.',
            'foto' => 'alertas/aviso.png', 'nivel' => 'informacion', 'estado' => 'cerrada',
        ]);

        $this->get(route('alertas.foto', $publicada))->assertOk();
        $this->get(route('alertas.foto', $cerrada))->assertNotFound();
    }

    public function test_evidencia_de_reporte_solo_se_publica_tras_aprobacion(): void
    {
        Storage::fake('privado');
        Storage::disk('privado')->put('evidencias-reportes/incidente.png', 'contenido-ficticio-de-prueba');
        $reportante = Usuario::factory()->create();
        $pendiente = ReporteRiesgo::create([
            'reportante_id' => $reportante->id, 'tipo' => 'otro', 'tipo_personalizado' => 'Incidente de prueba',
            'titulo' => 'Reporte pendiente', 'descripcion' => 'Descripción de prueba.',
            'foto_evidencia' => 'evidencias-reportes/incidente.png', 'estado' => 'pendiente',
        ]);
        $publicado = ReporteRiesgo::create([
            'reportante_id' => $reportante->id, 'tipo' => 'otro', 'tipo_personalizado' => 'Incidente de prueba',
            'titulo' => 'Reporte publicado', 'descripcion' => 'Descripción de prueba.',
            'foto_evidencia' => 'evidencias-reportes/incidente.png', 'estado' => 'publicado',
        ]);

        $this->get(route('riesgos.foto', $pendiente))->assertNotFound();
        $respuesta = $this->get(route('riesgos.foto', $publicado))->assertOk();
        $cache = $respuesta->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cache);
        $this->assertStringContainsString('max-age=300', $cache);
        $this->assertStringContainsString('must-revalidate', $cache);
    }

    public function test_evidencia_privada_solo_esta_disponible_para_administracion(): void
    {
        Storage::fake('privado');
        Storage::disk('privado')->put('evidencias-reportes/privada.png', 'contenido-ficticio-de-prueba');
        $reporte = ReporteRiesgo::create([
            'tipo' => 'otro', 'tipo_personalizado' => 'Incidente de prueba',
            'titulo' => 'Reporte para revisar', 'descripcion' => 'Descripción de prueba.',
            'foto_evidencia' => 'evidencias-reportes/privada.png', 'estado' => 'pendiente',
        ]);

        $this->get(route('administracion.reportes.evidencia', $reporte))->assertRedirect(route('login'));
        $administrador = Usuario::factory()->create(['rol' => 'administrador']);
        $respuesta = $this->actingAs($administrador)->get(route('administracion.reportes.evidencia', $reporte))->assertOk();
        $cache = $respuesta->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
        $this->assertStringContainsString('max-age=0', $cache);
    }
}
