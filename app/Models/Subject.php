<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    protected $fillable = [
        'code', 'name', 'units', 'department',
        'description', 'required_expertise',
        'prerequisites', 'status'
    ];

    protected $casts = [
        'required_expertise' => 'array',
        'prerequisites' => 'array',
    ];

    // Single approved assignment (original — kept for backward compatibility)
    public function assignment(): HasOne
    {
        return $this->hasOne(Assignment::class)->where('status', 'approved');
    }

    // Latest assignment regardless of status
    public function latestAssignment(): HasOne
    {
        return $this->hasOne(Assignment::class)->latest();
    }

    // ALL active assignments — supports multiple professors per subject
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class)
            ->whereIn('status', ['approved', 'flagged', 'pending']);
    }
}