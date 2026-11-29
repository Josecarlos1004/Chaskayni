<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropuestaComunidad extends Model
{
    protected $table = 'propuestas_comunidades';

    protected $fillable = [
        'usuario_id',
        'nombre',
        'ciudad',
        'distrito',
        'provincia',
        'altitud_msnm',
        'latitud',
        'longitud',
        'estado',
        'revisado_por',
        'revisado_en',
        'comunidad_id',
        'observacion_administrativa',
    ];

    protected function casts(): array
    {
        return [
            'altitud_msnm' => 'integer',
            'latitud' => 'decimal:7',
            'longitud' => 'decimal:7',
            'revisado_en' => 'datetime',
        ];
    }

    public function proponente(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revisado_por');
    }

    public function comunidad(): BelongsTo
    {
        return $this->belongsTo(Comunidad::class, 'comunidad_id');
    }
}
