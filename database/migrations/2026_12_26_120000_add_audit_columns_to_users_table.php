<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->tinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted')->change();

            if (!Schema::hasColumn('users', 'added_by')) {
                $table->unsignedBigInteger('added_by')->nullable()->after('status')->comment('User ID who created this member');
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
            }

            if (!Schema::hasColumn('users', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable()->after('added_by')->comment('User ID who last updated this member');
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'added_by')) {
                $table->dropForeign(['added_by']);
                $table->dropColumn('added_by');
            }

            if (Schema::hasColumn('users', 'updated_by')) {
                $table->dropForeign(['updated_by']);
                $table->dropColumn('updated_by');
            }

            $table->tinyInteger('status')->default(1)->comment('1: Active, 2: Inactive')->change();
        });
    }
};
