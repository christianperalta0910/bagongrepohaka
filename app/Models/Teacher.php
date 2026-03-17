<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Teacher extends Model
{
    protected $fillable = [
        'employee_id', 'name', 'email', 'department',
        'expertise', 'max_units', 'current_units',
        'availability', 'status', 'employment_type', 'notes',
    ];

    protected $casts = [
        'expertise'    => 'array',
        'availability' => 'array',
    ];

    // ── Relationships ───────────────────────────────────────

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function activeAssignments(): HasMany
    {
        return $this->hasMany(Assignment::class)
                    ->whereIn('status', ['approved', 'flagged', 'pending']);
    }

    // ── Computed attributes ─────────────────────────────────

    public function getTotalAssignedUnitsAttribute(): int
    {
        // Use loaded relation if available (avoids N+1)
        if ($this->relationLoaded('activeAssignments')) {
            return (int) $this->activeAssignments->sum('units');
        }
        return (int) $this->activeAssignments()->sum('units');
    }

    public function getLoadPercentageAttribute(): int
    {
        if ($this->max_units == 0) return 0;
        return (int) min(100, round(($this->total_assigned_units / $this->max_units) * 100));
    }

    public function getIsOverloadedAttribute(): bool
    {
        return $this->total_assigned_units > $this->max_units;
    }

    // ── Employment type helpers ─────────────────────────────

    public function getEmploymentPriorityAttribute(): int
    {
        return match($this->employment_type ?? 'full_time') {
            'full_time'      => 1,
            'part_time_load' => 2,
            'part_time'      => 3,
            default          => 2,
        };
    }

    public function getEmploymentLabelAttribute(): string
    {
        return match($this->employment_type ?? 'full_time') {
            'full_time'      => 'Full Time',
            'part_time_load' => 'Part Time Load',
            'part_time'      => 'Part Time',
            default          => 'Full Time',
        };
    }

    public function getEmploymentColorAttribute(): array
    {
        return match($this->employment_type ?? 'full_time') {
            'full_time'      => ['bg' => 'bg-blue-100',   'text' => 'text-blue-700',   'border' => 'border-blue-200'],
            'part_time_load' => ['bg' => 'bg-violet-100', 'text' => 'text-violet-700', 'border' => 'border-violet-200'],
            'part_time'      => ['bg' => 'bg-gray-100',   'text' => 'text-gray-600',   'border' => 'border-gray-200'],
            default          => ['bg' => 'bg-blue-100',   'text' => 'text-blue-700',   'border' => 'border-blue-200'],
        };
    }
}