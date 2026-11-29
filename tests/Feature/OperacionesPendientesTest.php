<?php

namespace Tests\Feature;

use App\Models\AlertaHelada;
use App\Models\Producto;
use App\Models\ReporteRiesgo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperacionesPendientesTest extends TestCase
{
    use RefreshDatabase;

    public function test_aprobar_reporte_crea_una_alerta_publica_sin_duplicados(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador']);
        $reporte = ReporteRiesgo::create([
            'tipo' => 'otro', 'tipo_personalizado' => 'Daño de prueba',
            'titulo' => 'Incidente para moderar', 'descripcion' => 'Descripción de prueba.', 'estado' => 'pendiente',
        ]);

        $this->actingAs($administrador)->patch(route('administracion.reportes.revisar', $reporte), ['estado' => 'publicado'])
            ->assertRedirect();
        $this->assertSame('publicado', $reporte->fresh()->estado);
        $this->assertDatabaseHas('alertas_heladas', [
            'reporte_riesgo_id' => $reporte->id, 'titulo' => 'Incidente para moderar',
            'tipo_personalizado' => 'Daño de prueba', 'estado' => 'publicada',
        ]);

        $this->actingAs($administrador)->patch(route('administracion.reportes.revisar', $reporte->fresh()), ['estado' => 'publicado'])
            ->assertRedirect();
        $this->assertSame(1, AlertaHelada::where('reporte_riesgo_id', $reporte->id)->count());
        $this->get(route('riesgos.detalle', $reporte))->assertOk()->assertSee('Incidente para moderar');
    }

    public function test_producto_puede_ocultarse_y_volver_a_publicarse(): void
    {
        $productor = Usuario::factory()->create(['rol' => 'productor', 'activo' => true, 'aprobado_en' => now()]);
        $producto = Producto::create([
            'usuario_id' => $productor->id, 'nombre' => 'Producto visible para la prueba',
            'cantidad' => 3, 'unidad' => 'kg', 'precio_unitario' => 5, 'estado' => 'disponible',
        ]);

        $this->actingAs($productor)->patch(route('productos.visibilidad', $producto))->assertRedirect(route('panel'));
        $this->assertSame('oculto', $producto->fresh()->estado);
        $this->get(route('mercado.indice'))->assertDontSee('Producto visible para la prueba');

        $this->patch(route('productos.visibilidad', $producto->fresh()))->assertRedirect(route('panel'));
        $this->assertSame('disponible', $producto->fresh()->estado);
        $this->get(route('mercado.indice'))->assertSee('Producto visible para la prueba');
    }

    public function test_productor_no_puede_modificar_publicacion_ajena(): void
    {
        $propietario = Usuario::factory()->create(['rol' => 'productor', 'activo' => true, 'aprobado_en' => now()]);
        $otroProductor = Usuario::factory()->create(['rol' => 'productor', 'activo' => true, 'aprobado_en' => now()]);
        $producto = Producto::create([
            'usuario_id' => $propietario->id, 'nombre' => 'Publicación protegida',
            'cantidad' => 3, 'unidad' => 'kg', 'precio_unitario' => 5, 'estado' => 'disponible',
        ]);

        $this->actingAs($otroProductor)->patch(route('productos.visibilidad', $producto))->assertForbidden();
        $this->assertSame('disponible', $producto->fresh()->estado);
    }

    public function test_administracion_publica_una_alerta_visible_en_pagina_publica(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador']);
        $this->actingAs($administrador)->post(route('administracion.alertas.guardar'), [
            'tipo' => 'otro', 'tipo_personalizado' => 'Aviso de prueba',
            'titulo' => 'Alerta publicada para prueba', 'mensaje' => 'Mensaje ficticio de prueba.',
            'nivel' => 'precaucion',
        ])->assertRedirect(route('alertas.indice'));

        $this->assertDatabaseHas('alertas_heladas', ['titulo' => 'Alerta publicada para prueba', 'estado' => 'publicada']);
        $this->get(route('alertas.indice'))->assertOk()->assertSee('Alerta publicada para prueba');
    }

    public function test_administracion_puede_editar_un_aviso_manual(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador']);
        $alerta = AlertaHelada::create([
            'creado_por' => $administrador->id, 'tipo' => 'otro', 'tipo_personalizado' => 'Aviso anterior',
            'titulo' => 'Título anterior', 'mensaje' => 'Mensaje anterior.',
            'nivel' => 'informacion', 'estado' => 'publicada',
        ]);

        $this->actingAs($administrador)->put(route('administracion.alertas.actualizar', $alerta), [
            'tipo' => 'otro', 'tipo_personalizado' => 'Aviso actualizado',
            'titulo' => 'Título actualizado', 'mensaje' => 'Mensaje actualizado.', 'nivel' => 'urgente',
        ])->assertRedirect(route('administracion.alertas.indice'));

        $this->assertDatabaseHas('alertas_heladas', [
            'id' => $alerta->id, 'titulo' => 'Título actualizado',
            'tipo_personalizado' => 'Aviso actualizado', 'nivel' => 'urgente',
        ]);
    }

    public function test_administracion_puede_descartar_un_reporte_sin_publicarlo(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador']);
        $reporte = ReporteRiesgo::create([
            'tipo' => 'otro', 'tipo_personalizado' => 'Incidente de prueba',
            'titulo' => 'Reporte descartable', 'descripcion' => 'Descripción de prueba.', 'estado' => 'pendiente',
        ]);

        $this->actingAs($administrador)->patch(route('administracion.reportes.revisar', $reporte), ['estado' => 'descartado'])
            ->assertRedirect();

        $this->assertSame('descartado', $reporte->fresh()->estado);
        $this->assertDatabaseMissing('alertas_heladas', ['reporte_riesgo_id' => $reporte->id]);
        $this->get(route('riesgos.detalle', $reporte))->assertNotFound();
    }

    public function test_administracion_puede_corregir_un_reporte_que_sigue_en_revision(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador']);
        $reporte = ReporteRiesgo::create([
            'tipo' => 'otro', 'tipo_personalizado' => 'Incidente de prueba',
            'titulo' => 'Título anterior', 'descripcion' => 'Descripción anterior.', 'estado' => 'pendiente',
        ]);

        $this->actingAs($administrador)->put(route('administracion.reportes.actualizar', $reporte), [
            'tipo' => 'otro', 'tipo_personalizado' => 'Incidente actualizado',
            'titulo' => 'Título corregido', 'descripcion' => 'Descripción corregida.', 'prioridad' => 'alta',
        ])->assertRedirect(route('administracion.reportes.indice'));

        $this->assertDatabaseHas('reportes_riesgo', [
            'id' => $reporte->id, 'titulo' => 'Título corregido',
            'tipo_personalizado' => 'Incidente actualizado', 'prioridad' => 'alta', 'estado' => 'pendiente',
        ]);
    }

    public function test_administrador_no_puede_quitarse_su_propio_rol(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador', 'activo' => true]);

        $this->actingAs($administrador)->patch(route('administracion.usuarios.actualizar', $administrador), [
            'rol' => 'comprador', 'activo' => 1, 'aprobado' => 0,
        ])->assertRedirect()->assertSessionHasErrors('cuenta');

        $this->assertSame('administrador', $administrador->fresh()->rol);
        $this->assertTrue($administrador->fresh()->activo);
    }
}
