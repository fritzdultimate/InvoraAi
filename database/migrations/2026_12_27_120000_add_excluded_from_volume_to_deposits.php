<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->boolean('excluded_from_volume')->default(false)->index();
            $table->string('volume_note')->nullable();
            $table->timestamp('excluded_at')->nullable();
            $table->foreignId('excluded_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('excluded_by');
            $table->dropColumn(['excluded_from_volume', 'volume_note', 'excluded_at']);
        });
    }
};
