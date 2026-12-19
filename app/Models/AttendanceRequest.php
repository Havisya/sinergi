<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AttendanceRequest extends Model
{
    use HasFactory;

    protected $table = 'attendance_requests';

    // Model ini diasumsikan menggunakan kunci utama default (id auto-increment)

    protected $fillable = [
        'nopek',
        'employee_name',
        'date_from',
        'date_to',
        'type',
        'reason',
        'details',
        'status',
        'reviewer_notes',
        'reviewer_id',
        'reviewed_at',
        'attachment_path',
        'attachment_name',
        'quota_deducted'
    ];

    protected $hidden = ['attachment_path'];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'date_from' => 'date',
        'date_to' => 'date',
        'quota_deducted' => 'boolean',
    ];

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
