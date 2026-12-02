<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Older personal notifications were left with a null user_id and are
        // therefore showing to everyone as "global". Give each one back to its
        // owner when the pivot points to a single user.
        $nullIds = DB::table('notifications')->whereNull('user_id')->pluck('id');

        foreach ($nullIds as $id) {
            $userIds = DB::table('notification_user')
                ->where('notification_id', $id)
                ->pluck('user_id');

            if ($userIds->count() === 1) {
                DB::table('notifications')->where('id', $id)->update(['user_id' => $userIds->first()]);
            }
        }
    }

    public function down(): void
    {
        // Not reversible — we don't restore the null owners.
    }
};
