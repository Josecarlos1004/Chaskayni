<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RestablecimientoContrasenaTest extends TestCase
{
    use RefreshDatabase;

    public function test_persona_puede_restablecer_su_contrasena_con_un_token_enviado(): void
    {
        Notification::fake();
        $usuario = Usuario::factory()->create([
            'email' => 'persona-restablece@example.test',
            'password' => Hash::make('contrasena-anterior'),
        ]);

        $this->from(route('password.request'))->post(route('password.email'), ['email' => $usuario->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('success');
        Notification::assertSentTo($usuario, ResetPassword::class);

        $aviso = Notification::sent($usuario, ResetPassword::class)->first();
        $this->post(route('password.update'), [
            'token' => $aviso->token,
            'email' => $usuario->email,
            'password' => 'contrasena-nueva-segura',
            'password_confirmation' => 'contrasena-nueva-segura',
        ])->assertRedirect(route('login'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('contrasena-nueva-segura', $usuario->fresh()->password));
    }

    public function test_solicitud_de_restablecimiento_no_revela_si_el_correo_existe(): void
    {
        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'no-existe@example.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }
}
