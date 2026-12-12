<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\TaiKhoan;
use App\Models\NhanVien;
use App\Models\RoleTag;
use App\Models\CaMau;
use App\Models\PhanCongCa;
use App\Models\LichLamViec;
use App\Models\NhuCauCa;
use App\Models\ChamCong;
use App\Models\CaTrong;
use App\Models\DangKyCaTrong;
use App\Models\RangBuoc;
use App\Models\BangLuong;
use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;

class ManagerPayrollTest extends TestCase
{
    use RefreshDatabase;

    protected $managerAccount;
    protected $staffAccount;
    protected $roleTag;
    protected $caSang;
    protected $caDem;
    protected $lich;
    protected $nhuCau;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Tạo Cấu hình chung với ngày lễ 1.5
        RangBuoc::create([
            'ma_rang_buoc' => 'GENERAL_SETTINGS',
            'ten_rang_buoc' => 'Cấu hình chung hệ thống',
            'loai_rang_buoc' => 'SOFT',
            'gia_tri' => json_encode([
                'holidayMultiplier' => 1.5,
                'holidays' => [
                    ['id' => 'h1', 'date' => '2026-05-01', 'name' => 'Ngày Quốc tế Lao động', 'multiplier' => 1.5],
                    ['id' => 'h2', 'date' => '2026-09-02', 'name' => 'Quốc khánh', 'multiplier' => 1.5],
                ],
            ]),
        ]);

        $this->roleTag = RoleTag::create([
            'ten_role'   => 'Phục vụ',
            'mo_ta'      => 'Phục vụ bàn',
            'trang_thai' => 'ACTIVE',
        ]);

        $this->caSang = CaMau::create([
            'ten_ca'       => 'Ca Sáng',
            'gio_bat_dau'  => '06:00:00',
            'gio_ket_thuc' => '11:00:00',
            'he_so_luong'  => 1.0,
            'trang_thai'   => 'ACTIVE',
        ]);

        // Ca đêm có hệ số lương 1.3 nhưng nghiệp vụ mới quy định BỎ PHỤ TRỘI CA ĐÊM
        $this->caDem = CaMau::create([
            'ten_ca'       => 'Ca Đêm',
            'gio_bat_dau'  => '22:00:00',
            'gio_ket_thuc' => '03:00:00',
            'is_overnight' => true,
            'he_so_luong'  => 1.3,
            'trang_thai'   => 'ACTIVE',
        ]);

        $this->managerAccount = TaiKhoan::create([
            'email'                => 'manager_payroll@test.com',
            'mat_khau'             => bcrypt('password'),
            'vai_tro'              => 'MANAGER',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => false,
        ]);

        $this->staffAccount = TaiKhoan::create([
            'email'                => 'staff_payroll@test.com',
            'mat_khau'             => bcrypt('password'),
            'vai_tro'              => 'STAFF',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => false,
        ]);

        $this->lich = LichLamViec::create([
            'tuan_so'    => 43,
            'nam'        => 2026,
            'tu_ngay'    => '2026-10-19',
            'den_ngay'   => '2026-10-25',
            'trang_thai' => 'CONFIRMED',
            'tao_boi'    => $this->managerAccount->tai_khoan_id,
        ]);

        $this->nhuCau = NhuCauCa::create([
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => '2026-10-20',
            'role_tag_id'  => $this->roleTag->role_tag_id,
            'so_luong_can' => 1,
        ]);
    }

    /**
     * Test 1 & 2 & 3:
     * - 10 giờ × 28.000 = 280.000 đồng (lương thường)
     * - Ca đêm 5 giờ hệ số 1.3 → phụ trội hệ số ca 5 × 28.000 × 0.3 = 42.000 đồng
     * - Có thưởng 50.000 (ca trực mở đã chấm công) → tổng 372.000 đồng
     */
    public function test_ten_hours_wage_bonus_and_night_shift_coefficient()
    {
        Sanctum::actingAs($this->managerAccount);

        $nv = NhanVien::create([
            'ho_ten'        => 'Nguyễn Văn Test',
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 28000,
            'trang_thai'    => 'ACTIVE',
        ]);

        // Ca 1: Ca sáng 5 giờ (06:00 - 11:00 ngày 2026-10-20)
        $pc1 = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id' => $nv->nhan_vien_id,
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => '2026-10-20',
            'trang_thai'   => 'CONFIRMED',
        ]);
        ChamCong::create([
            'phan_cong_ca_id' => $pc1->phan_cong_ca_id,
            'gio_vao'         => '2026-10-20 06:00:00',
            'gio_ra'          => '2026-10-20 11:00:00',
            'trang_thai'      => 'COMPLETED',
        ]);

        // Ca 2: Ca đêm 5 giờ (22:00 - 03:00 ngày 2026-10-21) - Có he_so_luong = 1.3
        $pc2 = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id' => $nv->nhan_vien_id,
            'ca_mau_id'    => $this->caDem->ca_mau_id,
            'ngay_lam'     => '2026-10-21',
            'trang_thai'   => 'CONFIRMED',
        ]);
        ChamCong::create([
            'phan_cong_ca_id' => $pc2->phan_cong_ca_id,
            'gio_vao'         => '2026-10-21 22:00:00',
            'gio_ra'          => '2026-10-22 03:00:00',
            'trang_thai'      => 'COMPLETED',
        ]);

        // Thưởng ca trực mở 50.000 đồng
        $caTrong = CaTrong::create([
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => '2026-10-20',
            'role_tag_id'  => $this->roleTag->role_tag_id,
            'so_luong_can' => 1,
            'tien_thuong'  => 50000,
            'trang_thai'   => 'FILLED',
        ]);
        DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $nv->nhan_vien_id,
            'thoi_gian_dang_ky' => '2026-10-19 10:00:00',
            'trang_thai'        => 'APPROVED',
        ]);

        $response = $this->getJson('/api/manager/payroll/summary?from=2026-10-19&to=2026-10-25');
        $response->assertStatus(200);

        $row = collect($response->json('rows'))->firstWhere('nhanVienId', $nv->nhan_vien_id);
        $this->assertNotNull($row);

        // 1. Kiểm tra tổng giờ thực tế = 10 giờ
        $this->assertEquals(10, $row['actualHours']);

        // 2. Kiểm tra lương thường = 10 × 28.000 = 280.000 đồng
        $this->assertEquals(280000, $row['basePay']);

        // 3. Không phải ngày lễ → holidayPay = 0; ca đêm hệ số 1.3 → phụ trội 5h × 28.000 × 0.3 = 42.000
        $this->assertEquals(0, $row['holidayPay']);
        $this->assertEquals(42000, $row['shiftCoefPay']);

        // 4. Thưởng 50.000 → Tổng lương = 280.000 + 42.000 + 0 + 50.000 = 372.000 đồng
        $this->assertEquals(50000, $row['openShiftBonus']);
        $this->assertEquals(372000, $row['total']);
    }

    /**
     * Ca đêm (hệ số 1.3) rơi vào ngày lễ (1.5): tiền ca = giờ × lương × hệ số ca × hệ số lễ
     */
    public function test_shift_coefficient_multiplies_with_holiday()
    {
        Sanctum::actingAs($this->managerAccount);

        $nv = NhanVien::create([
            'ho_ten'        => 'Phạm Đêm Lễ',
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 20000,
            'trang_thai'    => 'ACTIVE',
        ]);

        // Ca đêm 4 giờ ngày 2026-05-01 (lễ, hệ số 1.5)
        $pc = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $nv->nhan_vien_id,
            'ca_mau_id'     => $this->caDem->ca_mau_id,
            'ngay_lam'      => '2026-05-01',
            'trang_thai'    => 'CONFIRMED',
        ]);
        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => '2026-05-01 22:00:00',
            'gio_ra'          => '2026-05-02 02:00:00',
            'trang_thai'      => 'COMPLETED',
        ]);

        $response = $this->getJson('/api/manager/payroll/summary?from=2026-05-01&to=2026-05-01');
        $response->assertStatus(200);
        $row = collect($response->json('rows'))->firstWhere('nhanVienId', $nv->nhan_vien_id);

        // Lương thường 4 × 20.000 = 80.000; phụ trội ca 80.000 × 0.3 = 24.000;
        // tiền lễ 80.000 × 1.3 × 0.5 = 52.000; tổng = 156.000 = 4 × 20.000 × 1.3 × 1.5
        $this->assertEquals(80000, $row['basePay']);
        $this->assertEquals(24000, $row['shiftCoefPay']);
        $this->assertEquals(52000, $row['holidayPay']);
        $this->assertEquals(156000, $row['total']);
    }

    /**
     * Thưởng ca trực mở chỉ được tính khi nhân viên có chấm công đủ giờ vào + giờ ra cho ca đó
     */
    public function test_open_shift_bonus_requires_attendance()
    {
        Sanctum::actingAs($this->managerAccount);

        $nv = NhanVien::create([
            'ho_ten'        => 'Võ Vắng Ca',
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 30000,
            'trang_thai'    => 'ACTIVE',
        ]);

        // Được duyệt nhận ca trực mở (thưởng 60.000) và có phân công, nhưng KHÔNG chấm công
        PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $nv->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => '2026-10-22',
            'trang_thai'    => 'CONFIRMED',
        ]);
        $ct = CaTrong::create([
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => '2026-10-22',
            'role_tag_id'  => $this->roleTag->role_tag_id,
            'so_luong_can' => 1,
            'tien_thuong'  => 60000,
            'trang_thai'   => 'FILLED',
        ]);
        DangKyCaTrong::create([
            'ca_trong_id'       => $ct->ca_trong_id,
            'nhan_vien_id'      => $nv->nhan_vien_id,
            'thoi_gian_dang_ky' => '2026-10-21 10:00:00',
            'trang_thai'        => 'APPROVED',
        ]);

        $response = $this->getJson('/api/manager/payroll/summary?from=2026-10-19&to=2026-10-25');
        $row = collect($response->json('rows'))->firstWhere('nhanVienId', $nv->nhan_vien_id);

        $this->assertEquals(0, $row['openShiftBonus']);
        $this->assertEquals(0, $row['total']);
    }

    /**
     * Test 4: Ngày lễ tính đúng cấu hình chung (1.5x)
     */
    public function test_holiday_multiplier_calculation()
    {
        Sanctum::actingAs($this->managerAccount);

        $nv = NhanVien::create([
            'ho_ten'        => 'Lê Thị Lễ',
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 20000,
            'trang_thai'    => 'ACTIVE',
        ]);

        // Làm 4 giờ vào ngày lễ 2026-05-01 (Ngày Quốc tế Lao động, multiplier = 1.5)
        $pc = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id' => $nv->nhan_vien_id,
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => '2026-05-01',
            'trang_thai'   => 'CONFIRMED',
        ]);
        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => '2026-05-01 06:00:00',
            'gio_ra'          => '2026-05-01 10:00:00', // 4 giờ
            'trang_thai'      => 'COMPLETED',
        ]);

        $response = $this->getJson('/api/manager/payroll/summary?from=2026-05-01&to=2026-05-01');
        $response->assertStatus(200);

        $row = collect($response->json('rows'))->firstWhere('nhanVienId', $nv->nhan_vien_id);
        $this->assertEquals(4, $row['actualHours']);
        $this->assertEquals(4, $row['holidayHours']);

        // Lương thường: 4h × 20.000 = 80.000đ
        $this->assertEquals(80000, $row['basePay']);
        // Tiền ngày lễ (phụ trội 0.5): 4h × 20.000 × 0.5 = 40.000đ
        $this->assertEquals(40000, $row['holidayPay']);
        // Tổng lương: 80.000 + 40.000 = 120.000đ (đúng bằng 4h × 20.000 × 1.5)
        $this->assertEquals(120000, $row['total']);
    }

    /**
     * Test 5: Thưởng ca mở đúng trạng thái, không cộng trùng
     */
    public function test_open_shift_bonus_approved_only_and_no_duplicate()
    {
        Sanctum::actingAs($this->managerAccount);

        $nv = NhanVien::create([
            'ho_ten'        => 'Trần Thưởng',
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 30000,
            'trang_thai'    => 'ACTIVE',
        ]);

        $pc = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id' => $nv->nhan_vien_id,
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => '2026-10-20',
            'trang_thai'   => 'CONFIRMED',
        ]);
        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => '2026-10-20 06:00:00',
            'gio_ra'          => '2026-10-20 11:00:00', // 5h
            'trang_thai'      => 'COMPLETED',
        ]);

        // Ca mở 1: APPROVED, tiền thưởng 40.000đ -> ĐƯỢC TÍNH
        $ct1 = CaTrong::create([
            'ca_mau_id' => $this->caSang->ca_mau_id,
            'ngay_lam' => '2026-10-20',
            'role_tag_id' => $this->roleTag->role_tag_id,
            'so_luong_can' => 1,
            'tien_thuong' => 40000,
            'trang_thai' => 'FILLED',
        ]);
        DangKyCaTrong::create([
            'ca_trong_id' => $ct1->ca_trong_id,
            'nhan_vien_id' => $nv->nhan_vien_id,
            'thoi_gian_dang_ky' => '2026-10-19',
            'trang_thai' => 'APPROVED',
        ]);

        // Ca mở 2: PENDING (chưa duyệt), tiền thưởng 50.000đ -> KHÔNG ĐƯỢC TÍNH
        $ct2 = CaTrong::create([
            'ca_mau_id' => $this->caSang->ca_mau_id,
            'ngay_lam' => '2026-10-21',
            'role_tag_id' => $this->roleTag->role_tag_id,
            'so_luong_can' => 1,
            'tien_thuong' => 50000,
            'trang_thai' => 'OPEN',
        ]);
        DangKyCaTrong::create([
            'ca_trong_id' => $ct2->ca_trong_id,
            'nhan_vien_id' => $nv->nhan_vien_id,
            'thoi_gian_dang_ky' => '2026-10-20',
            'trang_thai' => 'PENDING',
        ]);

        $response = $this->getJson('/api/manager/payroll/summary?from=2026-10-19&to=2026-10-25');
        $row = collect($response->json('rows'))->firstWhere('nhanVienId', $nv->nhan_vien_id);

        $this->assertEquals(40000, $row['openShiftBonus']);
    }

    /**
     * Test 7 & 8: Chốt thành công, chốt lần hai bị từ chối; dữ liệu nguồn thay đổi không làm snapshot thay đổi
     */
    public function test_lock_payroll_idempotent_and_snapshot_immutability()
    {
        Sanctum::actingAs($this->managerAccount);

        $nv = NhanVien::create([
            'ho_ten'        => 'Phạm Văn Chốt',
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 25000,
            'trang_thai'    => 'ACTIVE',
        ]);

        $pc = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id' => $nv->nhan_vien_id,
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => '2026-10-20',
            'trang_thai'   => 'CONFIRMED',
        ]);
        $cc = ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => '2026-10-20 06:00:00',
            'gio_ra'          => '2026-10-20 11:00:00', // 5h -> 125.000đ
            'trang_thai'      => 'COMPLETED',
        ]);

        // Chốt lần 1 -> THÀNH CÔNG
        $lockRes = $this->postJson('/api/manager/payroll/lock', [
            'from'      => '2026-10-19',
            'to'        => '2026-10-25',
            'periodKey' => '2026-10-19_2026-10-25',
        ]);
        $lockRes->assertStatus(200);
        $this->assertTrue($lockRes->json('status'));

        // Chốt lần 2 -> BỊ TỪ CHỐI (HTTP 422)
        $lockRes2 = $this->postJson('/api/manager/payroll/lock', [
            'from'      => '2026-10-19',
            'to'        => '2026-10-25',
            'periodKey' => '2026-10-19_2026-10-25',
        ]);
        $lockRes2->assertStatus(422);

        // THAY ĐỔI DỮ LIỆU NGUỒN: Sửa giờ chấm công từ 5h thành 10h sau khi đã chốt
        $cc->update(['gio_ra' => '2026-10-20 16:00:00']);

        // Gọi lại summary kỳ đã chốt -> Dữ liệu PHẢI giữ nguyên snapshot 5h = 125.000đ
        $summaryRes = $this->getJson('/api/manager/payroll/summary?from=2026-10-19&to=2026-10-25');
        $summaryRes->assertStatus(200);
        $this->assertTrue($summaryRes->json('isLocked'));

        $row = collect($summaryRes->json('rows'))->firstWhere('nhanVienId', $nv->nhan_vien_id);
        $this->assertEquals(5, $row['actualHours']);
        $this->assertEquals(125000, $row['total']);
    }

    /**
     * Test 9: Staff không truy cập API lương Manager (HTTP 403)
     */
    public function test_staff_cannot_access_manager_payroll_api()
    {
        Sanctum::actingAs($this->staffAccount);

        $response = $this->getJson('/api/manager/payroll/summary');
        $response->assertStatus(403);

        $lockResponse = $this->postJson('/api/manager/payroll/lock', [
            'from' => '2026-10-19',
            'to'   => '2026-10-25',
        ]);
        $lockResponse->assertStatus(403);
    }
}
