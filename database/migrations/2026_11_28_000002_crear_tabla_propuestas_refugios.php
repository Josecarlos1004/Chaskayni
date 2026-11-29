<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registra refugios sugeridos sin publicarlos antes de su revisión. */
    public function up(): void
    {
        Schema::create('propuestas_refugios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nombre', 160);
            $table->string('direccion', 255);
            $table->text('descripcion')->nullable();
            $table->unsignedInteger('capacidad')->default(0);
            $table->foreignId('comunidad_id')->nullable()->constrained('comunidades')->nullOnDelete();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revisado_en')->nullable();
            $table->foreignId('refugio_id')->nullable()->constrained('refugios')->nullOnDelete();
            $table->string('observacion_administrativa', 500)->nullable();
            $table->timestamps();
            $table->index(['estado', 'created_at']);
            $table->index(['usuario_id', 'created_at']);
        });
    }

    /** Elimina únicamente la tabla nueva de propuestas. */
    public function down(): void
    {
        Schema::dropIfExists('propuestas_refugios');
    }
};