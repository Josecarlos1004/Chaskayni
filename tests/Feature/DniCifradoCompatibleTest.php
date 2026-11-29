<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DniCifradoCompatibleTest extends TestCase
{
    use RefreshDatabase;

    public function test_lista_de_cuentas_sigue_cargando_si_el_dni_usa_otra_clave(): void
    {
        $administrador = Usuario::factory()->create(['rol' => 'administrador']);
        $cuentaImportada = Usuario::factory()->create([
            'name' => 'Cuenta importada de prueba',
            'email' => 'cuenta-importada@example.test',
            'rol' => 'comprador',
        ]);

        DB::table('users')->where('id', $cuentaImportada->id)->update([
            'dni' => 'cifrado-incompatible-de-prueba',
        ]);

        $this->actingAs($administrador)
            ->get(route('administracion.usuarios.indice'))
            ->assertOk()
            ->assertSee('Cuenta importada de prueba')
            ->assertSee('DNI: No disponible')
            ->assertDontSee('cifrado-incompatible-de-prueba');
    }
}
