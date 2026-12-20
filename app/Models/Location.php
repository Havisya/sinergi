<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    protected $fillable = [
        'name',
        'address',
        'latitude',
        'longitude',
        'radius_meters',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'radius_meters' => 'integer',
    ];

    /** Lokasi yang membatasi absen: hanya yang punya koordinat. */
    public function scopeWorkAreas(Builder $query): void
    {
        $query->whereNotNull('latitude')->whereNotNull('longitude');
    }

    /** Jarak dalam meter (rumus haversine). */
    public function distanceTo(float $latitude, float $longitude): float
    {
        $lat1 = deg2rad($this->latitude);
        $lat2 = deg2rad($latitude);
        $a = sin(($lat2 - $lat1) / 2) ** 2
            + cos($lat1) * cos($lat2) * sin(deg2rad($longitude - $this->longitude) / 2) ** 2;

        return 2 * 6371000 * asin(min(1, sqrt($a)));
    }
}
