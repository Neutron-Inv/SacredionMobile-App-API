<?php

namespace App\Services;

use App\Models\AccountDeletion;
use App\Models\CorsPendingRequest;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccountDeletionService
{
    /**
     * Transaction fields from the payment provider that do not identify the person.
     */
    private const RETAINED_PAYMENT_DETAIL_KEYS = [
        'id',
        'reference',
        'amount',
        'currency',
        'status',
        'channel',
        'gateway_response',
        'fees',
        'paid_at',
        'paidAt',
        'created_at',
        'createdAt',
        'transaction_date',
    ];

    /**
     * Permanently delete the user and their personal data. Payments and
     * subscriptions are kept for accounting, detached from the user.
     */
    public function delete(User $user, string $verifiedWith, ?string $reason = null): void
    {
        $email = $user->email;

        DB::transaction(function () use ($user, $verifiedWith, $reason, $email) {
            Payment::where('user_id', $user->id)->get()->each(function (Payment $payment) {
                $payment->forceFill([
                    'user_id' => null,
                    'payment_details' => $this->anonymizePaymentDetails($payment->payment_details),
                ])->save();
            });

            Subscription::where('user_id', $user->id)->update(['user_id' => null]);
            CorsPendingRequest::where('user_id', $user->id)->delete();

            $user->tokens()->delete();
            $user->managedCors()->detach();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            DB::table('password_reset_tokens')->where('email', $email)->delete();

            $user->forceDelete();

            AccountDeletion::create([
                'verified_with' => $verifiedWith,
                'reason' => filled($reason) ? trim($reason) : null,
            ]);
        });

        Cache::forget('verification_code_'.$email);
        Cache::forget('password_reset_code_'.$email);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function anonymizePaymentDetails(mixed $details): ?array
    {
        if (is_string($details)) {
            $details = json_decode($details, true);
        }

        if (! is_array($details)) {
            return null;
        }

        return array_intersect_key($details, array_flip(self::RETAINED_PAYMENT_DETAIL_KEYS));
    }
}
