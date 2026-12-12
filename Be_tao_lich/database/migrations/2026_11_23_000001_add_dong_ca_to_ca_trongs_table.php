<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lưu lịch sử đóng ca trực mở: thời điểm đóng và lý do (tự đóng khi quá hạn, hoặc đóng thủ công). */
    public function up(): void
    {
        Schema::table('ca_trongs', function (Blueprint $table) {
            if (!Schema::hasColumn('ca_trongs', 'dong_luc')) {
                $table->dateTime('dong_luc')->nullable()->after('trang_thai');
            }
            if (!Schema::hasColumn('ca_trongs', 'ly_do_dong')) {
                $table->string('ly_do_dong', 255)->nullable()->after('dong_luc');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ca_trongs', function (Blueprint $table) {
            foreach (['ly_do_dong', 'dong_luc'] as $col) {
                if (Schema::hasColumn('ca_trongs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
