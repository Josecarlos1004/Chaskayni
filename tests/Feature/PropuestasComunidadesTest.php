<?php

namespace Tests\Feature;

use App\Models\Comunidad;
use App\Models\PropuestaComunidad;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PropuestasComunidadesTest extends TestCase
{
    use RefreshDatabase;

    public function test_compradores_y_productores_pueden_proponer_comunidad_sin_crear_reporte(): void
    {
        foreach (['comprador', 'productor'] as $indice => $rol) {
            $usuario = Usuario::factory()->create([
                'rol' => $rol,
                'activo' => true,
                'aprobado_en' => now(),
            ]);

            $this->actingAs($usuario)
                ->post(route('clima.propuestas.guardar'), [
                    'nombre' => 'Comunidad propuesta '.$indice,
                    'distrito' => 'San Sebastián',
                    'provincia' => 'Cusco',
                    'altitud_msnm' => 3400,
                    'latitud' => '-13.5300000',
                    'longitud' => '-71.9600000',
                ])
                ->assertRedirect(route('clima.indice'))
                ->assertSessionHas('success');

            $this->assertDatabaseHas('propuestas_comunidades', [
                'usuario_id' => $usuario->id,
                'nombre' => 'Comunidad propuesta '.$indice,
                'estado' => 'pendiente',
            ]);
        }

        $this->assertDatabaseCount('comunidades', 0);
        $this->assertDatabaseCount('reportes_riesgo', 0);
    }

    public function test_administracion_puede_aprobar_y_agregar_la_comunidad_al_catalogo(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador', 'activo' => true]);
        $usuario = Usuario::factory()->create([
            'rol' => 'comprador',
            'activo' => true,
            'aprobado_en' => now(),
        ]);
        $propuesta = PropuestaComunidad::create([
            'usuario_id' => $usuario->id,
            'nombre' => 'Comunidad aprobada',
            'distrito' => 'San Sebastián',
            'provincia' => 'Cusco',
            'altitud_msnm' => 3400,
            'latitud' => -13.53,
            'longitud' => -71.96,
            'estado' => 'pendiente',
        ]);

        $this->actingAs($administrador)
            ->patch(route('administracion.propuestas-comunidades.resolver', $propuesta), [
                'estado' => 'aprobada',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $comunidad = Comunidad::where('nombre', 'Comunidad aprobada')->firstOrFail();
        $this->assertSame('aprobada', $propuesta->fresh()->estado);
        $this->assertSame($comunidad->id, $propuesta->fresh()->comunidad_id);
        $this->assertSame($administrador->id, $propuesta->fresh()->revisado_por);
        $this->assertTrue($comunidad->activo);
        $this->assertSame('Cusco', $comunidad->provincia);
    }

    public function test_propuestas_pendientes_aparecen_en_gestionar_comunidades(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador', 'activo' => true]);
        PropuestaComunidad::create([
            'nombre' => 'Comunidad para revisar',
            'provincia' => 'Cusco',
            'estado' => 'pendiente',
        ]);

        $this->actingAs($administrador)
            ->get(route('administracion.comunidades.indice'))
            ->assertOk()
            ->assertSee('Propuestas pendientes')
            ->assertSee('Comunidad para revisar');
    }

    public function test_administracion_puede_rechazar_sin_crear_comunidad(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador', 'activo' => true]);
        $propuesta = PropuestaComunidad::create([
            'nombre' => 'Comunidad no aprobada',
            'provincia' => 'Cusco',
            'estado' => 'pendiente',
        ]);

        $this->actingAs($administrador)
            ->patch(route('administracion.propuestas-comunidades.resolver', $propuesta), [
                'estado' => 'rechazada',
                'observacion_administrativa' => 'Confirma primero el nombre con la comunidad.',
            ])
            ->assertRedirect();

        $this->assertSame('rechazada', $propuesta->fresh()->estado);
        $this->assertDatabaseMissing('comunidades', ['nombre' => 'Comunidad no aprobada']);
    }

    public function test_una_cuenta_no_administradora_no_puede_revisar_propuestas(): void
    {
        $comprador = Usuario::factory()->create([
            'rol' => 'comprador',
            'activo' => true,
            'aprobado_en' => now(),
        ]);
        $propuesta = PropuestaComunidad::create([
            'nombre' => 'Comunidad privada',
            'provincia' => 'Cusco',
            'estado' => 'pendiente',
        ]);

        $this->actingAs($comprador)
            ->get(route('administracion.comunidades.indice'))
            ->assertForbidden();
        $this->actingAs($comprador)
            ->patch(route('administracion.propuestas-comunidades.resolver', $propuesta), [
                'estado' => 'aprobada',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('comunidades', 0);
        $this->assertSame('pendiente', $propuesta->fresh()->estado);
    }
}
