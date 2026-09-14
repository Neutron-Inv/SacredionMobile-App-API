<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cors extends Model
{
    protected $table = 'cors';

    protected $fillable = [
        'name',
        'location',
        'username',
        'password',
        'url',
        'station_list',
    ];

    protected $hidden = [
        'username',
        'password',
        'url',
        'station_list',
    ];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'cors_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'cors_id');
    }

    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'admin_cors', 'cors_id', 'user_id')
            ->withTimestamps();
    }
}
