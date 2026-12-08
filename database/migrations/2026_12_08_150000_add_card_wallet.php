<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_orders', function (Blueprint $table) {
            // number and cvv are stored encrypted, the hash is only for the uniqueness check
            $table->text('card_number')->nullable()->after('name_on_card');
            $table->string('card_number_hash', 64)->nullable()->unique()->after('card_number');
            $table->text('cvv')->nullable()->after('card_number_hash');
            $table->decimal('balance', 16, 2)->default(0)->after('cvv');
            $table->timestamp('frozen_at')->nullable()->after('balance');
            $table->string('frozen_reason')->nullable()->after('frozen_at');
        });

        Schema::create('card_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->decimal('amount', 16, 2);
            $table->decimal('fee', 16, 2)->default(0);
            $table->decimal('balance_after', 16, 2);
            $table->string('description')->nullable();
            $table->string('wallet', 30)->nullable();
            $table->unsignedBigInteger('ledger_id')->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['card_order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_transactions');

        Schema::table('card_orders', function (Blueprint $table) {
            $table->dropUnique(['card_number_hash']);
            $table->dropColumn(['card_number', 'card_number_hash', 'cvv', 'balance', 'frozen_at', 'frozen_reason']);
        });
    }
};
