<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roi_promos', function (Blueprint $table) {
            $table->boolean('all_bots')->default(false)->after('boost_days');
        });
    }

    public function down(): void
    {
        Schema::table('roi_promos', function (Blueprint $table) {
            $table->dropColumn('all_bots');
        });
    }
};
