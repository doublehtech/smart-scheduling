<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Danh sách loại thông báo mà tài khoản đã tắt gửi email (JSON array)
        if (!Schema::hasColumn('tai_khoans', 'tat_email_loai')) {
            Schema::table('tai_khoans', function (Blueprint $table) {
                $table->json('tat_email_loai')->nullable();
            });
        }
        // Khóa chống gửi trùng cho thông báo nhắc việc định kỳ
        if (!Schema::hasColumn('thong_baos', 'khoa_nhac')) {
            Schema::table('thong_baos', function (Blueprint $table) {
                $table->string('khoa_nhac', 100)->nullable();
                $table->index(['tai_khoan_id', 'khoa_nhac']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('thong_baos', 'khoa_nhac')) {
            Schema::table('thong_baos', function (Blueprint $table) {
                $table->dropIndex(['tai_khoan_id', 'khoa_nhac']);
                $table->dropColumn('khoa_nhac');
            });
        }
        if (Schema::hasColumn('tai_khoans', 'tat_email_loai')) {
            Schema::table('tai_khoans', function (Blueprint $table) {
                $table->dropColumn('tat_email_loai');
            });
        }
    }
};
