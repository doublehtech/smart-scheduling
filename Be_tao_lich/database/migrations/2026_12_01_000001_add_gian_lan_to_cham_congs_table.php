<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quản lý đánh dấu một lần check-in là gian lận (ảnh không hợp lệ) -> ca đó tính là VẮNG.
 * Giờ vào/ra gốc được cất sang *_goc để có thể hoàn tác; ảnh check-in được giữ làm bằng chứng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cham_congs', function (Blueprint $table) {
            $table->boolean('gian_lan')->default(false)->after('trang_thai');
            $table->string('ly_do_gian_lan', 500)->nullable()->after('gian_lan');
            $table->unsignedBigInteger('nguoi_danh_dau_gian_lan_id')->nullable()->after('ly_do_gian_lan');
            $table->dateTime('thoi_gian_danh_dau_gian_lan')->nullable()->after('nguoi_danh_dau_gian_lan_id');
            $table->dateTime('gio_vao_goc')->nullable()->after('thoi_gian_danh_dau_gian_lan');
            $table->dateTime('gio_ra_goc')->nullable()->after('gio_vao_goc');
            $table->string('trang_thai_goc', 50)->nullable()->after('gio_ra_goc');
        });
    }

    public function down(): void
    {
        Schema::table('cham_congs', function (Blueprint $table) {
            $table->dropColumn([
                'gian_lan',
                'ly_do_gian_lan',
                'nguoi_danh_dau_gian_lan_id',
                'thoi_gian_danh_dau_gian_lan',
                'gio_vao_goc',
                'gio_ra_goc',
                'trang_thai_goc',
            ]);
        });
    }
};
