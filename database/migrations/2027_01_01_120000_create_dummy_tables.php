<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// test data only, kept apart from the real users and deposits
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dummy_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('country')->nullable();
            $table->foreignId('referrer_id')->nullable()->constrained('dummy_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('dummy_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dummy_user_id')->constrained('dummy_users')->cascadeOnDelete();
            $table->string('reference')->unique();
            $table->string('currency');
            $table->decimal('amount', 15, 4)->default(0);
            $table->decimal('actually_paid', 15, 4)->default(0);
            $table->string('status')->default('pending');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dummy_deposits');
        Schema::dropIfExists('dummy_users');
    }
};
