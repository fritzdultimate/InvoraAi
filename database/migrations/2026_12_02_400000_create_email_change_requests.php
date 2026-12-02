<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('new_email');

            // Step 1 — code to the current email (proves it's the account owner).
            $table->string('old_code', 10);
            $table->timestamp('old_code_expires_at');
            $table->timestamp('old_confirmed_at')->nullable();

            // Step 2 — code to the new email (proves they own the new address).
            $table->string('new_code', 10)->nullable();
            $table->timestamp('new_code_expires_at')->nullable();
            $table->timestamp('new_confirmed_at')->nullable();

            // awaiting_old | awaiting_new | completed | expired | cancelled
            $table->string('status')->default('awaiting_old');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('sensitive_actions_locked_until')->nullable()->after('email_verified_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_change_requests');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('sensitive_actions_locked_until');
        });
    }
};
