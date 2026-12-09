<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_orders', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('status');
            $table->string('payment_currency', 30)->nullable()->after('paid_from');
        });

        // every order placed before this was paid from a balance at the moment it was placed
        DB::table('card_orders')->whereNull('paid_at')->update(['paid_at' => DB::raw('created_at')]);

        Schema::create('card_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('payment_id', 64)->unique();
            $table->string('status', 30)->default('waiting');
            $table->decimal('price_amount', 16, 2);
            $table->string('pay_currency', 30);
            $table->decimal('pay_amount', 30, 10);
            $table->string('pay_address');
            $table->string('payin_extra_id')->nullable();
            $table->decimal('actually_paid', 30, 10)->default(0);
            $table->decimal('received_usd', 16, 2)->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->unsignedBigInteger('credit_ledger_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['card_order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_payments');

        Schema::table('card_orders', function (Blueprint $table) {
            $table->dropColumn(['paid_at', 'payment_currency']);
        });
    }
};
