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
        Schema::table('phan_cong_cas', function (Blueprint $table) {
            $table->index(['nhan_vien_id', 'ngay_lam'], 'idx_pcc_nhanvien_ngaylam');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('phan_cong_cas', function (Blueprint $table) {
            $table->dropIndex('idx_pcc_nhanvien_ngaylam');
        });
    }
};

