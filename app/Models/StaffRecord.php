<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffRecord extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'technician_id',
        'created_by_user_id',
        'record_type',
        'title',
        'description',
        'file_path',
        'file_name',
        'severity_or_rating',
        'is_confidential_admin_only',
    ];

    protected $casts = [
        'is_confidential_admin_only' => 'boolean',
    ];

    public function getSeverityAttribute(): ?string
    {
        return $this->attributes['severity_or_rating'] ?? 'info';
    }

    public function getRatingAttribute(): ?string
    {
        return $this->attributes['severity_or_rating'] ?? null;
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
