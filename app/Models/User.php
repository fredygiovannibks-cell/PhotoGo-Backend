<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'avatar_url',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the photographer profile owned by this user.
     */
    public function photographerProfile(): HasOne
    {
        return $this->hasOne(PhotographerProfile::class, 'user_id');
    }

    /**
     * Get the bookings made by this user as a client.
     */
    public function clientBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'client_id');
    }

    /**
     * Get the conversations where this user is the client.
     */
    public function clientConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'client_id');
    }

    /**
     * Get the conversations where this user is the photographer.
     */
    public function photographerConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'photographer_id');
    }

    /**
     * Get the messages sent by this user.
     */
    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /**
     * Get the photo deliveries uploaded by this user.
     */
    public function uploadedPhotoDeliveries(): HasMany
    {
        return $this->hasMany(PhotoDelivery::class, 'uploaded_by');
    }

    /**
     * Get the reviews written by this user as a client.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'client_id');
    }
}
