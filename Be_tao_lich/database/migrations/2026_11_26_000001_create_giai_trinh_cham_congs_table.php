<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('giai_trinh_cham_congs', function (Blueprint $table) {
            $table->id('giai_trinh_id');
            $table->unsignedBigInteger('phan_cong_ca_id')->index();
            $table->unsignedBigInteger('nhan_vien_id')->index();
            $table->string('loai', 30)->default('missing_checkout');
            $table->string('gio_vao_de_xuat', 5)->nullable();
            $table->string('gio_ra_de_xuat', 5)->nullable();
            $table->text('ly_do');
            $table->string('trang_thai', 20)->default('PENDING'); // PENDING|APPROVED|REJECTED|CANCELLED
            $table->text('ly_do_tu_choi')->nullable();
            $table->text('ghi_chu_quan_ly')->nullable();
            $table->unsignedBigInteger('nguoi_duyet_id')->nullable();
            $table->dateTime('thoi_gian_duyet')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('giai_trinh_cham_congs');
    }
};
