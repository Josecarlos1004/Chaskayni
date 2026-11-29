<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginasYAccesosTest extends TestCase
{
    use RefreshDatabase;

    public function test_las_paginas_publicas_principales_se_muestran(): void
    {
        foreach ([
            route('inicio'), route('mercado.indice'), route('alertas.indice'), route('mapa.indice'),
            route('riesgos.crear'), route('contacto.formulario'), route('login'), route('register'),
            route('password.request'), route('privacidad'), route('acerca'), route('seguridad'),
            route('password.reset', ['token' => 'token-de-prueba', 'email' => 'persona@example.test']),
        ] as $ruta) {
            $this->get($ruta)->assertOk();
        }
    }

    public function test_las_pantallas_administrativas_principales_se_muestran(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador', 'activo' => true]);

        foreach ([
            route('administracion.panel'), route('administracion.estadisticas'),
            route('administracion.productos.indice'), route('administracion.alertas.indice'),
            route('administracion.usuarios.indice'), route('administracion.comunidades.indice'),
            route('administracion.alertas.crear'), route('administracion.consultas.indice'),
            route('administracion.reportes.indice'), route('administracion.refugios.indice'),
        ] as $ruta) {
            $nivelBuffer = ob_get_level();
            $this->actingAs($administrador)->get($ruta)->assertOk();
            while (ob_get_level() > $nivelBuffer) {
                ob_end_clean();
            }
        }
    }

    public function test_las_rutas_privadas_redirigen_a_visitantes_al_ingreso(): void
    {
        foreach ([route('panel'), route('pedidos.indice'), route('pedidos.recibidos'), route('administracion.panel')] as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
    }

    public function test_solo_administracion_puede_abrir_listas_administrativas(): void
    {
        $comprador = Usuario::factory()->create(['rol' => 'comprador', 'activo' => true, 'aprobado_en' => now()]);

        foreach ([
            route('administracion.panel'), route('administracion.usuarios.indice'),
            route('administracion.reportes.indice'), route('administracion.refugios.indice'),
        ] as $ruta) {
            $this->actingAs($comprador)->get($ruta)->assertForbidden();
        }
    }

    public function test_solo_una_cuenta_activa_y_aprobada_puede_ingresar(): void
    {
        $aprobado = Usuario::factory()->create([
            'email' => 'aprobado@example.test', 'password' => bcrypt('clave-de-prueba'),
            'rol' => 'comprador', 'activo' => true, 'aprobado_en' => now(),
        ]);
        Usuario::factory()->create([
            'email' => 'pendiente@example.test', 'password' => bcrypt('clave-de-prueba'),
            'rol' => 'comprador', 'activo' => true, 'aprobado_en' => null,
        ]);

        $this->post(route('acceso.guardar'), ['email' => $aprobado->email, 'password' => 'clave-de-prueba'])
            ->assertRedirect(route('panel'));
        $this->assertAuthenticatedAs($aprobado);

        auth()->logout();
        $this->from(route('login'));
        $this->post(route('acceso.guardar'), ['email' => 'pendiente@example.test', 'password' => 'clave-de-prueba'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
