<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveApplication extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = [
        'annual' => 'Annual Leave',
        'sick' => 'Sick Leave',
        'emergency' => 'Emergency Leave',
        'compassionate' => 'Compassionate Leave',
        'maternity' => 'Maternity Leave',
        'paternity' => 'Paternity Leave',
        'unpaid' => 'Unpaid Leave',
        'other' => 'Other Leave (Specify)',
    ];

    protected $fillable = [
        'tenant_id',
        'technician_id',
        'user_id',
        'reference_number',
        'leave_category',
        'other_category_specify',
        'start_date',
        'return_date',
        'requested_working_days',
        'reason',
        'handover_notes',
        'supporting_document_path',
        'supporting_document_name',
        'status',
        'reviewed_by_user_id',
        'reviewed_at',
        'admin_comments',
    ];

    protected $casts = [
        'start_date' => 'date',
        'return_date' => 'date',
        'reviewed_at' => 'datetime',
        'requested_working_days' => 'integer',
    ];

    public function getWorkingDaysAttribute(): int
    {
        return (int) ($this->attributes['requested_working_days'] ?? 1);
    }

    public function getEndDateAttribute()
    {
        if (!$this->return_date) {
            return $this->start_date;
        }
        $end = $this->return_date->copy()->subDay();
        return $end->lt($this->start_date) ? $this->start_date : $end;
    }

    public function getAttachmentPathAttribute(): ?string
    {
        return $this->attributes['supporting_document_path'] ?? null;
    }

    public function getAttachmentNameAttribute(): ?string
    {
        return $this->attributes['supporting_document_name'] ?? null;
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function categoryLabel(): string
    {
        if ($this->leave_category === 'other' && $this->other_category_specify) {
            return 'Other (' . $this->other_category_specify . ')';
        }
        return self::CATEGORIES[$this->leave_category] ?? ucfirst($this->leave_category);
    }
}
