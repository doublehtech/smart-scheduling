<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\TaiKhoan;
use App\Models\NhanVien;
use App\Models\RoleTag;
use App\Models\CaMau;
use App\Models\LichLamViec;
use App\Models\NhuCauCa;
use App\Models\PhanCongCa;
use App\Models\CaTrong;
use App\Models\DangKyCaTrong;
use Carbon\Carbon;

class OpenShiftScheduleSyncTest extends TestCase
{
    use RefreshDatabase;

    protected $managerAccount;
    protected $managerEmployee;
    protected $staffAccount;
    protected $staffEmployee;
    protected $rolePhucVu;
    protected $caSang;
    protected $caToi;
    protected $lich;

    protected function setUp(): void
    {
        parent::setUp();

        // Cố định "hôm nay" trước các ngày ca trong dữ liệu test (tránh test hỏng theo thời gian)
        \Carbon\Carbon::setTestNow('2026-11-02 06:00:00');

        $this->rolePhucVu = RoleTag::create([
            'ten_role'   => 'Phục vụ',
            'mo_ta'      => 'Nhân viên phục vụ',
            'trang_thai' => 'ACTIVE',
        ]);

        $this->caSang = CaMau::create([
            'ten_ca'      => 'Ca Sáng',
            'gio_bat_dau' => '06:00:00',
            'gio_ket_thuc'=> '12:00:00',
            'trang_thai'  => 'ACTIVE',
        ]);

        $this->caToi = CaMau::create([
            'ten_ca'      => 'Ca Tối',
            'gio_bat_dau' => '17:00:00',
            'gio_ket_thuc'=> '21:00:00',
            'trang_thai'  => 'ACTIVE',
        ]);

        $this->managerAccount = TaiKhoan::create([
            'ten_dang_nhap' => 'manager_sync',
            'email'         => 'manager_sync@test.com',
            'mat_khau'      => bcrypt('password'),
            'vai_tro'       => 'MANAGER',
            'trang_thai'    => 'ACTIVE',
        ]);
        $this->managerEmployee = NhanVien::create([
            'tai_khoan_id'  => $this->managerAccount->tai_khoan_id,
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'ho_ten'        => 'Quản Lý Đồng Bộ',
            'loai_hop_dong' => 'FULL_TIME',
            'muc_luong_gio' => 35000,
            'trang_thai'    => 'ACTIVE',
        ]);

        $this->staffAccount = TaiKhoan::create([
            'ten_dang_nhap' => 'staff_sync',
            'email'         => 'staff_sync@test.com',
            'mat_khau'      => bcrypt('password'),
            'vai_tro'       => 'STAFF',
            'trang_thai'    => 'ACTIVE',
        ]);
        $this->staffEmployee = NhanVien::create([
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'ho_ten'        => 'Nhân Viên Tôi Là Ai',
            'loai_hop_dong' => 'FULL_TIME',
            'muc_luong_gio' => 25000,
            'trang_thai'    => 'ACTIVE',
        ]);

        $this->lich = LichLamViec::create([
            'tu_ngay'    => '2026-11-16',
            'den_ngay'   => '2026-11-22',
            'phien_ban'  => 1,
            'trang_thai' => 'CONFIRMED',
            'tao_boi'    => $this->managerAccount->tai_khoan_id,
        ]);
    }

    /**
     * Kiểm tra chu trình hoàn chỉnh:
     * 1. Nhu cầu Ca Tối ngày 2026-11-20 cần 1 người, chưa có ai -> deficient_shifts = 1
     * 2. Staff đã có Ca Sáng, claim Ca Tối -> PENDING, ca mở vẫn OPEN, so_luong_da_nhan = 0
     * 3. Manager xem chi tiết ca mở: status vẫn là OPEN, có nút duyệt
     * 4. Manager duyệt claim -> Ca mở FILLED, so_luong_da_nhan = 1, phan_cong_ca được tạo
     * 5. Staff xem lịch cá nhân -> Thấy cả Ca Sáng và Ca Tối ngày 2026-11-20
     * 6. Manager xem lịch tuần (/api/schedule/weekly) -> deficient_shifts giảm về 0, đủ định biên
     */
    public function test_full_open_shift_approval_personal_schedule_and_deficient_alert_flow()
    {
        $shiftDate = '2026-11-20'; // Thứ Sáu trong tuần 16/11 - 22/11

        // Định biên nhu cầu Ca Sáng và Ca Tối
        $nhuCauSang = NhuCauCa::create([
            'ca_mau_id'      => $this->caSang->ca_mau_id,
            'role_tag_id'    => $this->rolePhucVu->role_tag_id,
            'ngay_lam'       => $shiftDate,
            'so_luong_can'   => 1,
        ]);

        $nhuCauToi = NhuCauCa::create([
            'ca_mau_id'      => $this->caToi->ca_mau_id,
            'role_tag_id'    => $this->rolePhucVu->role_tag_id,
            'ngay_lam'       => $shiftDate,
            'so_luong_can'   => 1,
        ]);

        // Tạo phân công Ca Sáng đã có từ trước cho nhân viên (đã đủ người cho Ca Sáng)
        PhanCongCa::create([
            'lich_id'        => $this->lich->lich_id,
            'nhu_cau_ca_id'  => $nhuCauSang->nhu_cau_ca_id,
            'ca_mau_id'      => $this->caSang->ca_mau_id,
            'ngay_lam'       => $shiftDate,
            'nhan_vien_id'   => $this->staffEmployee->nhan_vien_id,
            'trang_thai'     => 'CONFIRMED',
            'xac_nhan'       => 1,
        ]);

        // 1. Kiểm tra trước khi mở ca: API Weekly Schedule báo thiếu 1 ca
        $weeklyBefore = $this->actingAs($this->managerAccount)
            ->getJson('/api/schedule/weekly?weekMonday=2026-11-16')
            ->assertStatus(200)
            ->json();

        $this->assertEquals(1, $weeklyBefore['deficient_shifts']);

        // 2. Manager tạo Ca Trực Mở cho Ca Tối
        $caTrong = CaTrong::create([
            'lich_id'        => $this->lich->lich_id,
            'ca_mau_id'      => $this->caToi->ca_mau_id,
            'role_tag_id'    => $this->rolePhucVu->role_tag_id,
            'ngay_lam'       => $shiftDate,
            'so_luong_can'   => 1,
            'so_luong_da_nhan'=> 0,
            'tien_thuong'    => 20000,
            'trang_thai'     => 'OPEN',
            'nguon_goc'      => 'DEFICIENT_SCHEDULE',
        ]);

        // 3. Nhân viên đăng ký nhận ca -> tạo claim PENDING
        $claimRes = $this->actingAs($this->staffAccount)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim", [
                'note' => 'Tôi đăng ký ca này',
            ])
            ->assertSuccessful();

        $claim = DangKyCaTrong::where('ca_trong_id', $caTrong->ca_trong_id)->first();
        $this->assertNotNull($claim);
        $this->assertEquals('PENDING', $claim->trang_thai);

        // Lúc này ca trực mở vẫn phải là OPEN và so_luong_da_nhan vẫn = 0!
        $caTrong->refresh();
        $this->assertEquals('OPEN', $caTrong->trang_thai);
        $this->assertEquals(0, $caTrong->so_luong_da_nhan);

        // Chi tiết ca mở trả về cho Manager: status là 'open', claimed là 0
        $detailRes = $this->actingAs($this->managerAccount)
            ->getJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}")
            ->assertStatus(200)
            ->json('data');

        $this->assertEquals('open', $detailRes['status']);
        $this->assertEquals(0, $detailRes['claimed']);
        $this->assertEquals(1, $detailRes['needed']);
        $this->assertCount(1, $detailRes['claims']);
        $this->assertEquals('pending', $detailRes['claims'][0]['status']);

        // 4. Manager DUYỆT yêu cầu nhận ca
        $approveRes = $this->actingAs($this->managerAccount)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $claim->dang_ky_ca_trong_id,
            ])
            ->assertStatus(200);

        // Sau khi duyệt: ca chuyển thành FILLED, so_luong_da_nhan = 1
        $caTrong->refresh();
        $this->assertEquals('FILLED', $caTrong->trang_thai);
        $this->assertEquals(1, $caTrong->so_luong_da_nhan);

        // Bản ghi phân công Ca Tối được tạo trong phan_cong_cas
        $this->assertDatabaseHas('phan_cong_cas', [
            'nhan_vien_id' => $this->staffEmployee->nhan_vien_id,
            'ngay_lam'     => $shiftDate,
            'ca_mau_id'    => $this->caToi->ca_mau_id,
            'xac_nhan'     => 1,
        ]);

        // 5. Kiểm tra LỊCH CÁ NHÂN của nhân viên: Thấy cả Ca Sáng và Ca Tối ngày 2026-11-20
        $staffScheduleRes = $this->actingAs($this->staffAccount)
            ->getJson('/api/staff/schedule/my?week_start=2026-11-16')
            ->assertStatus(200)
            ->json();

        $this->assertTrue($staffScheduleRes['published']);
        $myShifts = $staffScheduleRes['myShifts'];
        $datesAndShifts = array_map(fn($s) => $s['date'] . '_' . $s['shiftName'], $myShifts);

        $this->assertContains("{$shiftDate}_Ca Sáng", $datesAndShifts);
        $this->assertContains("{$shiftDate}_Ca Tối", $datesAndShifts);

        // 6. Kiểm tra TRANG LỊCH ĐÃ TẠO (/api/schedule/weekly):
        // Ca Tối ngày 2026-11-20 đã được lấp đầy -> deficient_shifts giảm từ 1 về 0!
        $weeklyAfter = $this->actingAs($this->managerAccount)
            ->getJson('/api/schedule/weekly?weekMonday=2026-11-16')
            ->assertStatus(200)
            ->json();

        $this->assertEquals(0, $weeklyAfter['deficient_shifts'], 'Deficient shifts count must be 0 after approval');
        $eveningCell = $weeklyAfter['schedules']['evening_T6'];
        $this->assertEquals(1, $eveningCell['assigned_count']);
        $this->assertEquals(0, $eveningCell['missing']);
        $this->assertTrue($eveningCell['is_satisfied']);
    }
}
