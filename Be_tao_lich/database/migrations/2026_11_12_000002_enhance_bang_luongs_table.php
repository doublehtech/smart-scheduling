<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bang_luongs', function (Blueprint $table) {
            if (!Schema::hasColumn('bang_luongs', 'luong_thuong')) {
                $table->decimal('luong_thuong', 14, 2)->default(0)->after('muc_luong_gio');
            }
            if (!Schema::hasColumn('bang_luongs', 'gio_le')) {
                $table->decimal('gio_le', 8, 2)->default(0)->after('luong_thuong');
            }
            if (!Schema::hasColumn('bang_luongs', 'tien_le')) {
                $table->decimal('tien_le', 14, 2)->default(0)->after('gio_le');
            }
            if (!Schema::hasColumn('bang_luongs', 'thuong_ca_mo')) {
                $table->decimal('thuong_ca_mo', 14, 2)->default(0)->after('tien_le');
            }
            if (!Schema::hasColumn('bang_luongs', 'nguoi_chot_id')) {
                $table->unsignedBigInteger('nguoi_chot_id')->nullable()->after('trang_thai');
            }
            if (!Schema::hasColumn('bang_luongs', 'thoi_gian_chot')) {
                $table->dateTime('thoi_gian_chot')->nullable()->after('nguoi_chot_id');
            }
            if (!Schema::hasColumn('bang_luongs', 'ky_luong')) {
                $table->string('ky_luong', 50)->nullable()->index()->after('thoi_gian_chot');
            }
            if (!Schema::hasColumn('bang_luongs', 'snapshot_data')) {
                $table->longText('snapshot_data')->nullable()->after('ky_luong');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bang_luongs', function (Blueprint $table) {
            $cols = ['luong_thuong', 'gio_le', 'tien_le', 'thuong_ca_mo', 'nguoi_chot_id', 'thoi_gian_chot', 'ky_luong', 'snapshot_data'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('bang_luongs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

