<?php

namespace Tests\Feature;

use App\Models\Comunidad;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PronosticoComunitarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_compradores_y_productores_pueden_abrir_la_consulta(): void
    {
        foreach (['comprador', 'productor'] as $rol) {
            $usuario = Usuario::factory()->create([
                'rol' => $rol,
                'activo' => true,
                'aprobado_en' => now(),
            ]);

            $this->actingAs($usuario)
                ->get(route('clima.indice'))
                ->assertOk()
                ->assertSee('Consulta el clima de tu zona')
                ->assertSee('Clima local');
        }
    }

    public function test_administrador_no_usa_la_pagina_de_consulta_de_roles_comunitarios(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador', 'activo' => true]);

        $this->actingAs($administrador)->get(route('clima.indice'))->assertForbidden();
    }

    public function test_comprador_consulta_pronostico_de_comunidad_sin_publicar_alerta(): void
    {
        $usuario = Usuario::factory()->create([
            'rol' => 'comprador',
            'activo' => true,
            'aprobado_en' => now(),
        ]);
        $comunidad = Comunidad::create([
            'nombre' => 'Comunidad de prueba',
            'distrito' => 'San Sebastián',
            'provincia' => 'Cusco',
            'altitud_msnm' => 3400,
            'latitud' => -13.53,
            'longitud' => -71.96,
            'activo' => true,
        ]);
        $this->simularRespuestaClimatica();

        $this->actingAs($usuario)
            ->getJson(route('clima.comunidad', $comunidad))
            ->assertOk()
            ->assertJsonPath('ubicacion', 'Comunidad de prueba, San Sebastián, Cusco')
            ->assertJsonPath('temperatura_actual', 8.5)
            ->assertJsonStructure(['minima_24h', 'horario']);

        $this->assertDatabaseCount('alertas_heladas', 0);
    }

    public function test_consulta_por_punto_exige_coordenadas_validas(): void
    {
        $usuario = Usuario::factory()->create([
            'rol' => 'productor',
            'activo' => true,
            'aprobado_en' => now(),
        ]);

        $this->actingAs($usuario)
            ->getJson(route('clima.ubicacion', ['latitud' => 200, 'longitud' => -72]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('latitud');
    }

    public function test_solo_compradores_y_productores_consultan_el_clima(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador', 'activo' => true]);
        $comunidad = Comunidad::create([
            'nombre' => 'Comunidad de prueba',
            'latitud' => -13.53,
            'longitud' => -71.96,
            'activo' => true,
        ]);

        $this->actingAs($administrador)
            ->getJson(route('clima.comunidad', $comunidad))
            ->assertForbidden();
    }

    private function simularRespuestaClimatica(): void
    {
        $inicio = Carbon::now('America/Lima')->startOfHour();
        $horas = [];
        $temperaturas = [];
        for ($i = 0; $i < 30; $i++) {
            $horas[] = $inicio->copy()->addHours($i)->format('Y-m-d\\TH:i');
            $temperaturas[] = $i === 8 ? -2.5 : 5 + $i / 10;
        }

        Http::fake([
            'api.open-meteo.com/*' => Http::response([
                'timezone' => 'America/Lima',
                'current' => [
                    'time' => $inicio->format('Y-m-d\\TH:i'),
                    'temperature_2m' => 8.5,
                    'apparent_temperature' => 7.2,
                    'relative_humidity_2m' => 62,
                    'wind_speed_10m' => 4.1,
                    'weather_code' => 2,
                ],
                'hourly' => [
                    'time' => $horas,
                    'temperature_2m' => $temperaturas,
                    'weather_code' => array_fill(0, count($horas), 2),
                    'precipitation_probability' => array_fill(0, count($horas), 10),
                ],
                'daily' => [
                    'temperature_2m_max' => [14.0, 12.0],
                    'temperature_2m_min' => [2.0, -2.5],
                ],
            ]),
        ]);
    }
}
