<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class DatosUbicacionMapa
{
    /** Obtiene nombres aproximados y elevación del punto seleccionado. */
    public function buscar(float $latitud, float $longitud): array
    {
        $latitud = number_format($latitud, 5, '.', '');
        $longitud = number_format($longitud, 5, '.', '');
        $claveCache = 'datos-mapa:'.sha1($latitud.','.$longitud);

        return Cache::remember($claveCache, now()->addHours(6), function () use ($latitud, $longitud): array {
            $propiedades = [];
            try {
                $respuesta = Http::acceptJson()
                    ->withHeaders(['User-Agent' => config('app.name').' (ubicación de comunidades y refugios)', 'Accept-Language' => 'es'])
                    ->timeout(5)
                    ->get(config('services.photon.url'), ['lat' => $latitud, 'lon' => $longitud, 'lang' => 'es', 'countrycode' => 'PE']);
                if ($respuesta->successful()) {
                    $propiedades = $respuesta->json('features.0.properties', []);
                }
            } catch (Throwable) {
                // La altitud aún puede obtenerse si falla la búsqueda de nombres.
            }

            $altitud = null;
            try {
                $respuesta = Http::acceptJson()->timeout(5)->get('https://api.open-meteo.com/v1/elevation', [
                    'latitude' => $latitud,
                    'longitude' => $longitud,
                ]);
                $valor = $respuesta->json('elevation.0');
                if ($respuesta->successful() && is_numeric($valor)) {
                    $altitud = (int) round((float) $valor);
                }
            } catch (Throwable) {
                // Se conservan vacíos los valores que el proveedor no pudo determinar.
            }

            return [
                'ciudad' => $propiedades['city'] ?? $propiedades['locality'] ?? $propiedades['town'] ?? $propiedades['village'] ?? null,
                'distrito' => $propiedades['district'] ?? null,
                'provincia' => $propiedades['county'] ?? null,
                'altitud_msnm' => $altitud,
            ];
        });
    }
}
