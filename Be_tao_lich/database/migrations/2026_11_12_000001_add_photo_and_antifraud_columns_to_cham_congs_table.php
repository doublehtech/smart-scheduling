<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bổ sung các cột lưu ảnh check-in, khoảng cách, sai số GPS và mã thiết bị cho bảng cham_congs.
     */
    public function up(): void
    {
        Schema::table('cham_congs', function (Blueprint $table) {
            if (!Schema::hasColumn('cham_congs', 'anh_vao')) {
                $table->string('anh_vao')->nullable()->after('vi_tri_ra');
            }
            if (!Schema::hasColumn('cham_congs', 'khoang_cach_vao')) {
                $table->unsignedInteger('khoang_cach_vao')->nullable()->after('anh_vao');
            }
            if (!Schema::hasColumn('cham_congs', 'khoang_cach_ra')) {
                $table->unsignedInteger('khoang_cach_ra')->nullable()->after('khoang_cach_vao');
            }
            if (!Schema::hasColumn('cham_congs', 'do_chinh_xac_vao')) {
                $table->float('do_chinh_xac_vao')->nullable()->after('khoang_cach_ra');
            }
            if (!Schema::hasColumn('cham_congs', 'do_chinh_xac_ra')) {
                $table->float('do_chinh_xac_ra')->nullable()->after('do_chinh_xac_vao');
            }
            if (!Schema::hasColumn('cham_congs', 'device_id_vao')) {
                $table->string('device_id_vao', 100)->nullable()->after('do_chinh_xac_ra');
            }
            if (!Schema::hasColumn('cham_congs', 'device_id_ra')) {
                $table->string('device_id_ra', 100)->nullable()->after('device_id_vao');
            }
        });
    }

    /**
     * Gỡ các cột bổ sung nếu rollback migration.
     */
    public function down(): void
    {
        Schema::table('cham_congs', function (Blueprint $table) {
            $table->dropColumn([
                'anh_vao',
                'khoang_cach_vao',
                'khoang_cach_ra',
                'do_chinh_xac_vao',
                'do_chinh_xac_ra',
                'device_id_vao',
                'device_id_ra',
            ]);
        });
    }
};
