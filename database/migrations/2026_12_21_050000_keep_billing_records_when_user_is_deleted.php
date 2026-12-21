<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Payments and subscriptions are kept for accounting after a user deletes
     * their account, so they must no longer cascade-delete with the user.
     */
    public function up(): void
    {
        foreach (['payments', 'subscriptions'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
            });

            Schema::table($table, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->change();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['payments', 'subscriptions'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }
};
