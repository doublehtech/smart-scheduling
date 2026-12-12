<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tạo bảng lưu lịch sử các lần Quản lý điều chỉnh giờ chấm công.
     */
    public function up(): void
    {
        if (Schema::hasTable('cham_cong_dieu_chinhs')) {
            return;
        }

        Schema::create('cham_cong_dieu_chinhs', function (Blueprint $table) {
                $table->id('dieu_chinh_id');
                $table->unsignedBigInteger('cham_cong_id')->nullable()->index();
                $table->unsignedBigInteger('phan_cong_ca_id')->index();
                $table->unsignedBigInteger('nguoi_chinh_id')->index();
                $table->dateTime('gio_vao_cu')->nullable();
                $table->dateTime('gio_ra_cu')->nullable();
                $table->dateTime('gio_vao_moi')->nullable();
                $table->dateTime('gio_ra_moi')->nullable();
                $table->text('ly_do');
                $table->dateTime('thoi_diem_chinh');
                $table->timestamps();
        });
    }

    /**
     * Xóa bảng lịch sử điều chỉnh chấm công khi rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('cham_cong_dieu_chinhs');
    }
};
