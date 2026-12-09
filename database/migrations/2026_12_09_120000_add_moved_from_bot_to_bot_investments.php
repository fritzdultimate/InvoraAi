<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // set when a license upgrade carries a running investment over to the new bot
        Schema::table('bot_investments', function (Blueprint $table) {
            $table->foreignId('moved_from_bot_id')->nullable()->after('bot_id')->constrained('bots')->nullOnDelete();
            $table->timestamp('moved_at')->nullable()->after('matures_at');
        });
    }

    public function down(): void
    {
        Schema::table('bot_investments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moved_from_bot_id');
            $table->dropColumn('moved_at');
        });
    }
};
