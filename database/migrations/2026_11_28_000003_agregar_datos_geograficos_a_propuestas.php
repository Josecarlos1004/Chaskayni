<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Agrega los datos geográficos estimados sin modificar registros existentes. */
    public function up(): void
    {
        Schema::table('comunidades', function (Blueprint $table): void {
            $table->string('ciudad', 120)->nullable()->after('nombre');
        });
        Schema::table('propuestas_comunidades', function (Blueprint $table): void {
            $table->string('ciudad', 120)->nullable()->after('nombre');
        });
        Schema::table('propuestas_refugios', function (Blueprint $table): void {
            $table->string('ciudad', 120)->nullable()->after('direccion');
            $table->string('distrito', 120)->nullable()->after('ciudad');
            $table->string('provincia', 120)->nullable()->after('distrito');
            $table->unsignedSmallInteger('altitud_msnm')->nullable()->after('provincia');
        });
    }

    /** Retira únicamente las columnas agregadas por esta migración. */
    public function down(): void
    {
        Schema::table('propuestas_refugios', function (Blueprint $table): void {
            $table->dropColumn(['ciudad', 'distrito', 'provincia', 'altitud_msnm']);
        });
        Schema::table('propuestas_comunidades', function (Blueprint $table): void {
            $table->dropColumn('ciudad');
        });
        Schema::table('comunidades', function (Blueprint $table): void {
            $table->dropColumn('ciudad');
        });
    }
};
