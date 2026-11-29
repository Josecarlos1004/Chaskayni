<?php

namespace Tests\Feature;

use App\Models\ConsultaContacto;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContactoYUbicacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_puede_enviar_una_consulta_con_correo(): void
    {
        $this->post(route('contacto.guardar'), [
            'nombre' => 'Persona de prueba', 'correo' => 'persona@example.test',
            'asunto' => 'Consulta de prueba',
            'mensaje' => 'Mensaje creado únicamente para verificar el formulario.',
        ])->assertRedirect(route('contacto.formulario'))->assertSessionHas('success');

        $this->assertDatabaseHas('consultas_contacto', [
            'nombre' => 'Persona de prueba', 'correo' => 'persona@example.test', 'asunto' => 'Consulta de prueba',
        ]);
    }

    public function test_consulta_exige_un_medio_de_contacto_y_campos_necesarios(): void
    {
        $this->from(route('contacto.formulario'))->post(route('contacto.guardar'), [
            'nombre' => '', 'asunto' => '', 'mensaje' => '',
        ])->assertRedirect(route('contacto.formulario'))
            ->assertSessionHasErrors(['nombre', 'correo', 'telefono', 'asunto', 'mensaje']);

        $this->assertDatabaseCount('consultas_contacto', 0);
    }

    public function test_administracion_puede_marcar_una_consulta_como_leida(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador']);
        $consulta = ConsultaContacto::create([
            'nombre' => 'Persona de prueba', 'correo' => 'persona@example.test',
            'asunto' => 'Consulta creada para prueba', 'mensaje' => 'Contenido de prueba.',
        ]);

        $this->actingAs($administrador)->patch(route('administracion.consultas.leida', $consulta))->assertRedirect();
        $this->assertNotNull($consulta->fresh()->leido_en);
    }

    public function test_busqueda_de_ubicacion_devuelve_nombre_sin_consultar_datos_personales(): void
    {
        Cache::flush();
        config(['services.photon.url' => 'https://photon.example.test/reverse']);
        Http::fake(['photon.example.test/*' => Http::response(['features' => [[
            'properties' => ['name' => 'Plaza de prueba', 'city' => 'Cusco', 'country' => 'Perú'],
        ]]])]);

        $this->getJson(route('riesgos.ubicacion', ['latitud' => '-13.53200', 'longitud' => '-71.96700']))
            ->assertOk()->assertExactJson(['ubicacion' => ['nombre' => 'Plaza de prueba, Cusco, Perú']]);

        Http::assertSent(fn ($solicitud) => str_starts_with($solicitud->url(), 'https://photon.example.test/reverse')
            && $solicitud['lat'] === '-13.53200' && $solicitud['lon'] === '-71.96700');
    }

    public function test_busqueda_de_ubicacion_rechaza_coordenadas_fuera_de_rango(): void
    {
        $this->getJson(route('riesgos.ubicacion', ['latitud' => '120', 'longitud' => '-71.9']))
            ->assertUnprocessable()->assertJsonValidationErrors('latitud');
    }
}
