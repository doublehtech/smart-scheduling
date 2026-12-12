<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optimistic Locking cho ca trực mở: mỗi lần ca (hoặc số chỗ đang giữ) thay đổi thì version tăng 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ca_trongs', 'version')) {
            Schema::table('ca_trongs', function (Blueprint $table) {
                $table->unsignedInteger('version')->default(1)->after('trang_thai');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ca_trongs', 'version')) {
            Schema::table('ca_trongs', function (Blueprint $table) {
                $table->dropColumn('version');
            });
        }
    }
};
