<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bổ sung chỉ mục UNIQUE cho (phan_cong_ca_id) trong bảng cham_congs để chống duplicate race condition.
     * Idempotent: Kiểm tra sự tồn tại trước khi tạo.
     */
    public function up(): void
    {
        Schema::table('cham_congs', function (Blueprint $table) {
            $table->unique('phan_cong_ca_id', 'cham_congs_phan_cong_ca_id_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cham_congs', function (Blueprint $table) {
            $table->dropUnique('cham_congs_phan_cong_ca_id_unique');
        });
    }
};
