<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto dan lokasi satu absen masuk ('in') atau pulang ('out'). */
class AttendanceEvidence extends Model
{
    protected $table = 'attendance_evidences';

    protected $fillable = [
        'absensi_id',
        'type',
        'latitude',
        'longitude',
        'accuracy',
        'photo_path',
        'location_recorded_at',
        'photo_taken_at',
    ];

    protected $hidden = ['photo_path'];

    protected $casts = [
        'location_recorded_at' => 'datetime',
        'photo_taken_at' => 'datetime',
    ];

    public function absensi(): BelongsTo
    {
        return $this->belongsTo(Absensi::class);
    }
}
