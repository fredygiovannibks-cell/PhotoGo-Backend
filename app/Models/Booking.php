<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasFactory;

    /**
     * Booking statuses that occupy a photographer's schedule slot.
     *
     * @var list<string>
     */
    public const ACTIVE_STATUSES = [
        'pending_payment',
        'confirmed',
        'in_progress',
        'delivered',
    ];

    /**
     * Booking statuses that can still be cancelled.
     *
     * @var list<string>
     */
    public const CANCELLABLE_STATUSES = [
        'pending_payment',
        'confirmed',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'booking_code',
        'client_id',
        'photographer_profile_id',
        'package_id',
        'scheduled_at',
        'end_at',
        'location_address',
        'total_amount',
        'status',
        'rejection_reason',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'photographer_profile_id' => 'integer',
            'package_id' => 'integer',
            'scheduled_at' => 'datetime',
            'end_at' => 'datetime',
            'total_amount' => 'integer',
        ];
    }

    /**
     * Get the client user who placed this booking.
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /**
     * Get the photographer profile assigned to this booking.
     */
    public function photographerProfile(): BelongsTo
    {
        return $this->belongsTo(PhotographerProfile::class, 'photographer_profile_id');
    }

    /**
     * Get the package booked for this session.
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'package_id');
    }

    /**
     * Get the payment records for this booking.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'booking_id');
    }

    /**
     * Get the conversations linked to this booking.
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'booking_id');
    }

    /**
     * Get the photo deliveries uploaded for this booking.
     */
    public function photoDeliveries(): HasMany
    {
        return $this->hasMany(PhotoDelivery::class, 'booking_id');
    }

    /**
     * Get the review submitted for this booking.
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'booking_id');
    }

    /**
     * Determine whether the given user owns, is assigned to, or administers this booking.
     */
    public function isAccessibleBy(User $user): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        if ($user->role === 'client') {
            return $this->client_id === $user->id;
        }

        if ($user->role === 'photographer') {
            return $this->photographer_profile_id === $user->photographerProfile?->id;
        }

        return false;
    }
}