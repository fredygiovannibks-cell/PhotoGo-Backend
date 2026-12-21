<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'photographer_profile_id',
        'title',
        'description',
        'price',
        'duration_minutes',
        'max_photos',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'photographer_profile_id' => 'integer',
            'price' => 'integer',
            'duration_minutes' => 'integer',
            'max_photos' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the photographer profile that owns this package.
     */
    public function photographerProfile(): BelongsTo
    {
        return $this->belongsTo(PhotographerProfile::class, 'photographer_profile_id');
    }

    /**
     * Get the bookings using this package.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'package_id');
    }
}
