<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'technician_id',
        'site_id',
        'work_date',
        'clock_in_at',
        'clock_out_at',
        'hours_worked',
        'status',
        'work_mode',
        'check_in_location',
        'notes',
        'correction_requested',
        'requested_clock_in_at',
        'requested_clock_out_at',
        'correction_reason',
        'correction_status',
        'approved_by_user_id',
        'approved_at',
        'supervisor_comments',
    ];

    protected $casts = [
        'work_date' => 'date',
        'clock_in_at' => 'datetime',
        'clock_out_at' => 'datetime',
        'requested_clock_in_at' => 'datetime',
        'requested_clock_out_at' => 'datetime',
        'approved_at' => 'datetime',
        'hours_worked' => 'decimal:2',
        'correction_requested' => 'boolean',
    ];

    public function getAttendanceDateAttribute()
    {
        return $this->work_date;
    }

    public function getLocationNoteAttribute(): ?string
    {
        return $this->attributes['check_in_location'] ?? null;
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
