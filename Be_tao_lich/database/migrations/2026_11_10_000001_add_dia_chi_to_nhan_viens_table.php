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
        Schema::table('nhan_viens', function (Blueprint $table) {
            if (!Schema::hasColumn('nhan_viens', 'dia_chi')) {
                $table->string('dia_chi', 255)->nullable()->after('so_dien_thoai');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nhan_viens', function (Blueprint $table) {
            if (Schema::hasColumn('nhan_viens', 'dia_chi')) {
                $table->dropColumn('dia_chi');
            }
        });
    }
};

