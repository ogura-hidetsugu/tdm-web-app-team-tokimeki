<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->string('invite_code', 32)->nullable()->unique();
        });

        DB::table('groups')->orderBy('id')->each(function ($group) {
            do {
                $code = bin2hex(random_bytes(16));
            } while (DB::table('groups')->where('invite_code', $code)->exists());

            DB::table('groups')->where('id', $group->id)->update(['invite_code' => $code]);
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropUnique(['invite_code']);
            $table->dropColumn('invite_code');
        });
    }
};
