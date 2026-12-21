<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PhotographerProfile extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'bio',
        'city',
        'category',
        'experience_years',
        'is_available',
        'verification_status',
        'rejection_reason',
        'avg_rating',
        'review_count',
        'held_balance',
        'available_balance',
        'pending_payout',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'experience_years' => 'integer',
            'is_available' => 'boolean',
            'avg_rating' => 'decimal:2',
            'review_count' => 'integer',
            'held_balance' => 'integer',
            'available_balance' => 'integer',
            'pending_payout' => 'integer',
        ];
    }

    /**
     * Get the user account associated with this photographer profile.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the service packages offered by this photographer.
     */
    public function packages(): HasMany
    {
        return $this->hasMany(Package::class, 'photographer_profile_id');
    }

    /**
     * Get the portfolio items belonging to this photographer.
     */
    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class, 'photographer_profile_id');
    }

    /**
     * Get the bookings assigned to this photographer profile.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'photographer_profile_id');
    }

    /**
     * Get the schedule blocks for this photographer profile.
     */
    public function scheduleBlocks(): HasMany
    {
        return $this->hasMany(ScheduleBlock::class, 'photographer_profile_id');
    }

    /**
     * Get the reviews received by this photographer profile.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'photographer_profile_id');
    }

    /**
     * Get the payout requests made by this photographer profile.
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'photographer_profile_id');
    }
}
