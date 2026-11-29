<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registra solicitudes de comunidades sin publicarlas antes de su revisión. */
    public function up(): void
    {
        Schema::create('propuestas_comunidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nombre', 120);
            $table->string('distrito', 120)->nullable();
            $table->string('provincia', 120);
            $table->unsignedSmallInteger('altitud_msnm')->nullable();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revisado_en')->nullable();
            $table->foreignId('comunidad_id')->nullable()->constrained('comunidades')->nullOnDelete();
            $table->string('observacion_administrativa', 500)->nullable();
            $table->timestamps();
            $table->index(['estado', 'created_at']);
            $table->index(['usuario_id', 'created_at']);
        });
    }

    /** Elimina únicamente la tabla nueva de solicitudes. */
    public function down(): void
    {
        Schema::dropIfExists('propuestas_comunidades');
    }
};
