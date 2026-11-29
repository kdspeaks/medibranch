<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Manufacturer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'logo',
        'contact_name',
        'phone',
        'email',
        'address',
        'website',
        'country',
        'is_active',
    ];

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo ? Storage::disk('public')->url($this->logo) : null;
    }

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $dates = ['deleted_at'];  // Indicates 'deleted_at' is a date column

    public function medicines()
    {
        return $this->hasMany(Medicine::class);
    }
}
