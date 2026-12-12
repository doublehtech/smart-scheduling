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
        Schema::table('yeu_cau_nghis', function (Blueprint $table) {
            $table->index(['nhan_vien_id', 'trang_thai'], 'idx_ycn_nhanvien_status');
            $table->index(['tu_ngay', 'den_ngay'], 'idx_ycn_dates');
            $table->index('trang_thai', 'idx_ycn_trangthai');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('yeu_cau_nghis', function (Blueprint $table) {
            $table->dropIndex('idx_ycn_nhanvien_status');
            $table->dropIndex('idx_ycn_dates');
            $table->dropIndex('idx_ycn_trangthai');
        });
    }
};

