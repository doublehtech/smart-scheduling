<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm khóa ngoại (FOREIGN KEY) cho các bảng nghiệp vụ.
 *
 * Quy ước ON DELETE:
 *  - RESTRICT : dữ liệu gốc quan trọng (nhân viên, ca mẫu, vai trò, lịch, chấm công) – không cho xóa khi còn được tham chiếu.
 *  - SET NULL : tham chiếu phụ cần giữ lịch sử (đơn nghỉ, yêu cầu đổi ca, ca trực mở, người duyệt/chốt).
 *  - CASCADE  : dữ liệu con vô nghĩa khi cha bị xóa (thông báo, chi tiết lịch rảnh, đăng ký nhận ca, giải trình).
 *
 * Trước khi tạo khóa:
 *  - Cột SET NULL: bản ghi mồ côi và giá trị giả 0 → NULL (giữ dòng).
 *  - Cột RESTRICT/CASCADE (NOT NULL): xóa bản ghi mồ côi (không gắn được cha) để dump seed cũ vẫn migrate được.
 *
 * Chỉ chạy trên MySQL/MariaDB (môi trường thật). Bộ test dùng SQLite in-memory nên bỏ qua.
 */
return new class extends Migration
{
    /** [bảng, cột, bảng cha, cột cha, onDelete] */
    private array $fks = [
        ['nhan_viens', 'role_tag_id', 'role_tags', 'role_tag_id', 'restrict'],
        ['nhan_viens', 'tai_khoan_id', 'tai_khoans', 'tai_khoan_id', 'set null'],

        ['nhu_cau_cas', 'ca_mau_id', 'ca_maus', 'ca_mau_id', 'restrict'],
        ['nhu_cau_cas', 'role_tag_id', 'role_tags', 'role_tag_id', 'restrict'],

        ['phan_cong_cas', 'lich_id', 'lich_lam_viecs', 'lich_id', 'restrict'],
        ['phan_cong_cas', 'nhu_cau_ca_id', 'nhu_cau_cas', 'nhu_cau_ca_id', 'set null'],
        ['phan_cong_cas', 'nhan_vien_id', 'nhan_viens', 'nhan_vien_id', 'restrict'],
        ['phan_cong_cas', 'ca_mau_id', 'ca_maus', 'ca_mau_id', 'restrict'],

        ['tuan_dang_kis', 'nhan_vien_id', 'nhan_viens', 'nhan_vien_id', 'restrict'],
        ['dang_ky_ca_kha_dungs', 'tuan_dang_ky_id', 'tuan_dang_kis', 'tuan_dang_ky_id', 'cascade'],
        ['dang_ky_ca_kha_dungs', 'ca_mau_id', 'ca_maus', 'ca_mau_id', 'cascade'],

        ['cham_congs', 'phan_cong_ca_id', 'phan_cong_cas', 'phan_cong_ca_id', 'restrict'],
        ['cham_congs', 'nguoi_danh_dau_gian_lan_id', 'tai_khoans', 'tai_khoan_id', 'set null'],
        ['cham_cong_dieu_chinhs', 'cham_cong_id', 'cham_congs', 'cham_cong_id', 'restrict'],
        ['cham_cong_dieu_chinhs', 'phan_cong_ca_id', 'phan_cong_cas', 'phan_cong_ca_id', 'restrict'],
        ['cham_cong_dieu_chinhs', 'nguoi_chinh_id', 'tai_khoans', 'tai_khoan_id', 'restrict'],
        ['giai_trinh_cham_congs', 'phan_cong_ca_id', 'phan_cong_cas', 'phan_cong_ca_id', 'cascade'],
        ['giai_trinh_cham_congs', 'nhan_vien_id', 'nhan_viens', 'nhan_vien_id', 'restrict'],
        ['giai_trinh_cham_congs', 'nguoi_duyet_id', 'tai_khoans', 'tai_khoan_id', 'set null'],

        ['ca_trongs', 'phan_cong_ca_id', 'phan_cong_cas', 'phan_cong_ca_id', 'set null'],
        ['ca_trongs', 'lich_id', 'lich_lam_viecs', 'lich_id', 'set null'],
        ['ca_trongs', 'ca_mau_id', 'ca_maus', 'ca_mau_id', 'set null'],
        ['ca_trongs', 'role_tag_id', 'role_tags', 'role_tag_id', 'set null'],
        ['ca_trongs', 'yeu_cau_nghi_id', 'yeu_cau_nghis', 'yeu_cau_nghi_id', 'set null'],
        ['ca_trongs', 'nguoi_mo_id', 'tai_khoans', 'tai_khoan_id', 'set null'],
        ['dang_ky_ca_trongs', 'ca_trong_id', 'ca_trongs', 'ca_trong_id', 'cascade'],
        ['dang_ky_ca_trongs', 'nhan_vien_id', 'nhan_viens', 'nhan_vien_id', 'restrict'],

        ['yeu_cau_nghis', 'nhan_vien_id', 'nhan_viens', 'nhan_vien_id', 'restrict'],
        ['yeu_cau_nghis', 'ca_mau_id', 'ca_maus', 'ca_mau_id', 'set null'],
        ['yeu_cau_nghis', 'nguoi_duyet_id', 'tai_khoans', 'tai_khoan_id', 'set null'],
        ['yeu_cau_nghis', 'phan_cong_ca_id', 'phan_cong_cas', 'phan_cong_ca_id', 'set null'],
        ['yeu_cau_nghis', 'nguoi_thay_id', 'nhan_viens', 'nhan_vien_id', 'set null'],

        ['yeu_cau_doi_cas', 'nguoi_gui_id', 'nhan_viens', 'nhan_vien_id', 'restrict'],
        ['yeu_cau_doi_cas', 'nguoi_nhan_id', 'nhan_viens', 'nhan_vien_id', 'restrict'],
        ['yeu_cau_doi_cas', 'ca_gui_id', 'phan_cong_cas', 'phan_cong_ca_id', 'set null'],
        ['yeu_cau_doi_cas', 'ca_nhan_id', 'phan_cong_cas', 'phan_cong_ca_id', 'set null'],
        ['yeu_cau_doi_cas', 'nguoi_duyet_id', 'tai_khoans', 'tai_khoan_id', 'set null'],

        ['bang_luongs', 'nhan_vien_id', 'nhan_viens', 'nhan_vien_id', 'restrict'],
        ['bang_luongs', 'nguoi_chot_id', 'tai_khoans', 'tai_khoan_id', 'set null'],

        ['thong_baos', 'tai_khoan_id', 'tai_khoans', 'tai_khoan_id', 'cascade'],
    ];

    private function chayDuoc(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * Chỉ xử lý cột thực sự tồn tại. Một số cột của yeu_cau_nghis có ở database phát triển
     * nhưng không migration nào tạo ra, nên khi cài mới phải bỏ qua.
     */
    private function khoaApDung(): array
    {
        return array_values(array_filter($this->fks, fn (array $k) => Schema::hasColumn($k[0], $k[1])));
    }

    private function tenKhoa(string $bang, string $cot): string
    {
        return 'fk_' . $bang . '_' . $cot;
    }

    public function up(): void
    {
        if (!$this->chayDuoc()) {
            return;
        }

        // 1. Cho phép NULL ở các cột cần ON DELETE SET NULL (đang NOT NULL)
        Schema::table('phan_cong_cas', function (Blueprint $t) {
            $t->unsignedBigInteger('nhu_cau_ca_id')->nullable()->change();
        });
        Schema::table('yeu_cau_doi_cas', function (Blueprint $t) {
            $t->unsignedBigInteger('ca_gui_id')->nullable()->change();
            $t->unsignedBigInteger('ca_nhan_id')->nullable()->change();
        });

        // 2. Dọn dữ liệu mồ côi (lặp vì xóa cha có thể tạo mồ côi ở bảng con)
        for ($pass = 0; $pass < 10; $pass++) {
            $changed = false;
            foreach ($this->khoaApDung() as [$bang, $cot, $cha, $cotCha, $onDelete]) {
                if ($onDelete === 'set null') {
                    $n0 = DB::affectingStatement("UPDATE `$bang` SET `$cot` = NULL WHERE `$cot` = 0");
                    $n1 = DB::affectingStatement(
                        "UPDATE `$bang` a LEFT JOIN `$cha` b ON a.`$cot` = b.`$cotCha`
                         SET a.`$cot` = NULL WHERE a.`$cot` IS NOT NULL AND b.`$cotCha` IS NULL"
                    );
                    if ($n0 + $n1 > 0) {
                        $changed = true;
                    }
                    continue;
                }

                // RESTRICT/CASCADE: cột thường NOT NULL → phải xóa dòng mồ côi
                $deleted = DB::affectingStatement(
                    "DELETE a FROM `$bang` a LEFT JOIN `$cha` b ON a.`$cot` = b.`$cotCha`
                     WHERE a.`$cot` IS NOT NULL AND b.`$cotCha` IS NULL"
                );
                if ($deleted > 0) {
                    $changed = true;
                }
            }
            if (!$changed) {
                break;
            }
        }

        // 3. Kiểm tra lần cuối: không còn mồ côi
        foreach ($this->khoaApDung() as [$bang, $cot, $cha, $cotCha, $onDelete]) {
            $soMoCoi = DB::selectOne(
                "SELECT COUNT(*) AS n FROM `$bang` a LEFT JOIN `$cha` b ON a.`$cot` = b.`$cotCha`
                 WHERE a.`$cot` IS NOT NULL AND b.`$cotCha` IS NULL"
            )->n;
            if ($soMoCoi > 0) {
                throw new RuntimeException("Không thể tạo khóa ngoại $bang.$cot: còn $soMoCoi bản ghi trỏ tới $cha không tồn tại.");
            }
        }

        // 4. Tạo khóa ngoại
        foreach ($this->khoaApDung() as [$bang, $cot, $cha, $cotCha, $onDelete]) {
            Schema::table($bang, function (Blueprint $t) use ($bang, $cot, $cha, $cotCha, $onDelete) {
                $t->foreign($cot, $this->tenKhoa($bang, $cot))
                    ->references($cotCha)->on($cha)
                    ->onDelete($onDelete)
                    ->onUpdate('cascade');
            });
        }
    }

    public function down(): void
    {
        if (!$this->chayDuoc()) {
            return;
        }
        foreach (array_reverse($this->khoaApDung()) as [$bang, $cot]) {
            Schema::table($bang, function (Blueprint $t) use ($bang, $cot) {
                $t->dropForeign($this->tenKhoa($bang, $cot));
            });
        }
        // Các cột đã chuyển sang NULL được giữ nguyên NULL (không ép lại NOT NULL vì có thể đã có dữ liệu NULL)
    }
};
