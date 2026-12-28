<?php

use App\Support\PersonName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Names registered before proper-case normalisation existed may be stored in
 * ALL CAPS or all lower case. Fix them once, so the API returns the same name
 * the website shows. Mixed-case names are left exactly as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->select(['id', 'name'])->orderBy('id')->chunkById(500, function ($users) {
            foreach ($users as $user) {
                $normalized = PersonName::normalize((string) $user->name);

                if ($normalized !== $user->name) {
                    DB::table('users')->where('id', $user->id)->update(['name' => $normalized]);
                }
            }
        });
    }

    public function down(): void
    {
        // The original capitalisation is not kept; nothing to undo.
    }
};
