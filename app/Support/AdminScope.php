<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class AdminScope
{
    public static function user(): ?User
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user;
    }

    public static function isSuperAdmin(): bool
    {
        return (bool) static::user()?->is_super_admin;
    }

    /**
     * Null means unrestricted (super admin). Empty array means no CORS access.
     *
     * @return array<int>|null
     */
    public static function corsIds(): ?array
    {
        $user = static::user();

        if (! $user || $user->is_super_admin) {
            return null;
        }

        return $user->managedCors()->pluck('cors.id')->map(fn ($id) => (int) $id)->all();
    }

    public static function applyCorsFilter(Builder $query, string $column = 'cors_id'): Builder
    {
        $corsIds = static::corsIds();

        if ($corsIds === null) {
            return $query;
        }

        if ($corsIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn($column, $corsIds);
    }

    public static function applyStationFilter(Builder $query): Builder
    {
        $corsIds = static::corsIds();

        if ($corsIds === null) {
            return $query;
        }

        if ($corsIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('id', $corsIds);
    }

    /**
     * Limit users to those with subscriptions or payments on assigned CORS stations.
     */
    public static function applyUserFilter(Builder $query): Builder
    {
        $corsIds = static::corsIds();

        if ($corsIds === null) {
            return $query;
        }

        if ($corsIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($corsIds) {
            $q->whereHas('subscriptions', fn (Builder $sub) => $sub->whereIn('cors_id', $corsIds))
                ->orWhereHas('payments', fn (Builder $pay) => $pay->whereIn('cors_id', $corsIds));
        });
    }
}
