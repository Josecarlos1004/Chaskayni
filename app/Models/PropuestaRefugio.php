<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropuestaRefugio extends Model
{
    protected $table = 'propuestas_refugios';

    protected $fillable = [
        'usuario_id',
        'nombre',
        'direccion',
        'ciudad',
        'distrito',
        'provincia',
        'altitud_msnm',
        'descripcion',
        'capacidad',
        'comunidad_id',
        'latitud',
        'longitud',
        'estado',
        'revisado_por',
        'revisado_en',
        'refugio_id',
        'observacion_administrativa',
    ];

    protected function casts(): array
    {
        return [
            'capacidad' => 'integer',
            'latitud' => 'decimal:7',
            'longitud' => 'decimal:7',
            'revisado_en' => 'datetime',
        ];
    }

    public function proponente(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function comunidad(): BelongsTo
    {
        return $this->belongsTo(Comunidad::class, 'comunidad_id');
    }

    public function refugio(): BelongsTo
    {
        return $this->belongsTo(Refugio::class, 'refugio_id');
    }
}