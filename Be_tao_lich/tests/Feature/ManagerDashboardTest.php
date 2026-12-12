<?php

namespace Tests\Feature;

use App\Models\CaMau;
use App\Models\ChamCong;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\NhuCauCa;
use App\Models\PhanCongCa;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use App\Models\YeuCauDoiCa;
use App\Models\YeuCauNghi;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManagerDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected TaiKhoan $managerAccount;
    protected TaiKhoan $staffAccount;
    protected NhanVien $managerNv;
    protected NhanVien $staffA;
    protected NhanVien $staffB;
    protected RoleTag $rolePhaChe;
    protected RoleTag $rolePhucVu;
    protected CaMau $caSang;
    protected CaMau $caChieu;
    protected LichLamViec $lich;
    protected NhuCauCa $nhuCau;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolePhaChe = RoleTag::create(['ten_role' => 'Pha chế', 'trang_thai' => 'ACTIVE']);
        $this->rolePhucVu = RoleTag::create(['ten_role' => 'Phục vụ', 'trang_thai' => 'ACTIVE']);
        $roleManager = RoleTag::create(['ten_role' => 'Quản lý', 'trang_thai' => 'ACTIVE']);

        // Manager
        $this->managerAccount = TaiKhoan::create([
            'email'                => 'manager_dash@example.com',
            'mat_khau'             => bcrypt('password123'),
            'vai_tro'              => 'MANAGER',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => 0,
        ]);

        $this->managerNv = NhanVien::create([
            'tai_khoan_id'  => $this->managerAccount->tai_khoan_id,
            'role_tag_id'   => $roleManager->role_tag_id,
            'ho_ten'        => 'Nguyễn Quản Lý',
            'so_dien_thoai' => '0901000000',
            'muc_luong_gio' => 50000,
            'loai_hop_dong' => 'FULL_TIME',
            'trang_thai'    => 'ACTIVE',
        ]);

        // Staff A
        $this->staffAccount = TaiKhoan::create([
            'email'                => 'staff_a_dash@example.com',
            'mat_khau'             => bcrypt('password123'),
            'vai_tro'              => 'STAFF',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => 0,
        ]);

        $this->staffA = NhanVien::create([
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'role_tag_id'   => $this->rolePhaChe->role_tag_id,
            'ho_ten'        => 'Nguyễn Văn An',
            'so_dien_thoai' => '0901000001',
            'muc_luong_gio' => 30000,
            'loai_hop_dong' => 'PART_TIME',
            'trang_thai'    => 'ACTIVE',
        ]);

        // Staff B
        $staffAccountB = TaiKhoan::create([
            'email'                => 'staff_b_dash@example.com',
            'mat_khau'             => bcrypt('password123'),
            'vai_tro'              => 'STAFF',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => 0,
        ]);

        $this->staffB = NhanVien::create([
            'tai_khoan_id'  => $staffAccountB->tai_khoan_id,
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'ho_ten'        => 'Trần Thị Bích',
            'so_dien_thoai' => '0901000002',
            'muc_luong_gio' => 28000,
            'loai_hop_dong' => 'PART_TIME',
            'trang_thai'    => 'ACTIVE',
        ]);

        $this->caSang = CaMau::create([
            'ten_ca'       => 'Ca sáng',
            'gio_bat_dau'  => '06:00:00',
            'gio_ket_thuc' => '11:00:00',
            'he_so_luong'  => 1.0,
            'trang_thai'   => 'ACTIVE',
        ]);

        $this->caChieu = CaMau::create([
            'ten_ca'       => 'Ca chiều',
            'gio_bat_dau'  => '12:00:00',
            'gio_ket_thuc' => '17:00:00',
            'he_so_luong'  => 1.0,
            'trang_thai'   => 'ACTIVE',
        ]);

        $now = Carbon::now();
        $this->lich = LichLamViec::create([
            'tuan_so'    => $now->weekOfYear,
            'nam'        => $now->year,
            'tu_ngay'    => $now->copy()->startOfWeek()->toDateString(),
            'den_ngay'   => $now->copy()->endOfWeek()->toDateString(),
            'trang_thai' => 'CONFIRMED',
            'tao_boi'    => $this->managerAccount->tai_khoan_id,
        ]);

        $this->nhuCau = NhuCauCa::create([
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => $now->copy()->startOfWeek()->toDateString(),
            'role_tag_id'  => $this->rolePhaChe->role_tag_id,
            'so_luong_can' => 2,
        ]);
    }

    /**
     * 1. Test danh mục tùy chọn (Options)
     */
    public function test_get_dashboard_options(): void
    {
        Sanctum::actingAs($this->managerAccount);

        $res = $this->getJson('/api/manager/dashboard/options');
        $res->assertStatus(200)
            ->assertJson(['status' => true]);

        $data = $res->json();
        $this->assertContains('Ca sáng', $data['shifts']);
        $this->assertContains('Ca chiều', $data['shifts']);
        $this->assertContains('Pha chế', $data['roleTags']);
        $this->assertContains('Phục vụ', $data['roleTags']);
        $this->assertNotContains('Quản lý', $data['roleTags']);
    }

    /**
     * 2. Test lấy tổng quan Dashboard (5 KPI cards, 4 charts, Todo)
     */
    public function test_get_dashboard_overview(): void
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $monday = $now->startOfWeek()->toDateString();

        // 1 ca làm cho Staff A
        $pc = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->staffA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $monday,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => "$monday 06:00:00",
            'gio_ra'          => "$monday 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        $res = $this->getJson('/api/manager/dashboard/overview?period=week');
        $res->assertStatus(200)
            ->assertJson(['status' => true]);

        $d = $res->json('data');
        $this->assertArrayHasKey('cards', $d);
        $this->assertArrayHasKey('hoursPerEmployee', $d);
        $this->assertArrayHasKey('costPerBucket', $d);
        $this->assertArrayHasKey('attendance', $d);
        $this->assertArrayHasKey('fillByShift', $d);
        $this->assertArrayHasKey('todo', $d);

        // KPI checks
        $this->assertEquals(5.0, $d['cards']['actualHours']);
        $this->assertEquals(5.0, $d['cards']['scheduledHours']);
        $this->assertEquals(100.0, $d['cards']['hoursPct']);
        $this->assertEquals(1, $d['cards']['completedShifts']);
        $this->assertEquals(1, $d['cards']['totalShifts']);
        $this->assertEquals(2, $d['cards']['totalEmployees']); // Chỉ tính Staff (2 nhân viên)

        // Attendance chart 8 items
        $this->assertCount(8, $d['attendance']);

        // Fill rate check: NhuCau = 2, Da xep = 1 => 50%
        $this->assertEquals(2, $d['cards']['fillRequired']);
        $this->assertEquals(1, $d['cards']['fillFilled']);
        $this->assertEquals(50.0, $d['cards']['fillRate']);
    }

    /**
     * 3. Test lịch tuần có phân trang nhân viên (Weekly Schedule Pagination)
     */
    public function test_weekly_schedule_with_pagination(): void
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $monday = $now->startOfWeek()->toDateString();

        // Tạo 1 ca làm cho Staff A
        PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->staffA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $monday,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        // Yêu cầu per_page = 1
        $res = $this->getJson('/api/manager/dashboard/weekly-schedule?per_page=7&page=1');
        $res->assertStatus(200)
            ->assertJson(['status' => true]);

        $pag = $res->json('pagination');
        $this->assertEquals(1, $pag['current_page']);
        $this->assertEquals(7, $pag['per_page']);
        $this->assertEquals(2, $pag['total']); // 2 nhân viên
        $this->assertEquals(1, $pag['last_page']);

        $sched = $res->json('schedule');
        $this->assertCount(2, $sched);

        // Staff A có ca sáng vào Thứ 2 (index 0)
        $staffARow = collect($sched)->firstWhere('employee', 'Nguyễn Văn An');
        $this->assertNotNull($staffARow);
        $this->assertEquals('Sáng', $staffARow['shifts'][0]);
        $this->assertNull($staffARow['shifts'][1]); // Thứ 3 không có ca
    }

    /**
     * 4. Test ca còn thiếu người trong 14 ngày tới
     */
    public function test_understaffed_shifts(): void
    {
        Sanctum::actingAs($this->managerAccount);

        $today = Carbon::today()->toDateString();

        // Tạo nhu cầu ca cho ngày hôm nay (trong 14 ngày tới)
        NhuCauCa::create([
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => $today,
            'role_tag_id'  => $this->rolePhaChe->role_tag_id,
            'so_luong_can' => 2,
        ]);

        // NhuCau = 2, chưa xếp ca nào => Thiếu 2
        $res = $this->getJson('/api/manager/dashboard/understaffed-shifts?days=14');
        $res->assertStatus(200)
            ->assertJson(['status' => true]);

        $rows = $res->json('rows');
        $this->assertNotEmpty($rows);

        $item = $rows[0];
        $this->assertEquals(2, $item['required']);
        $this->assertEquals(0, $item['assigned']);
        $this->assertEquals(2, $item['missing']);
        $this->assertEquals('Ca sáng', $item['shift']);
        $this->assertEquals('Pha chế', $item['roleTag']);
    }

    /**
     * 5. Test bảo mật: Staff không thể truy cập Dashboard của Manager (403)
     */
    public function test_staff_cannot_access_manager_dashboard(): void
    {
        Sanctum::actingAs($this->staffAccount);

        $resOverview = $this->getJson('/api/manager/dashboard/overview');
        $resOverview->assertStatus(403);

        $resSchedule = $this->getJson('/api/manager/dashboard/weekly-schedule');
        $resSchedule->assertStatus(403);

        $resUnderstaffed = $this->getJson('/api/manager/dashboard/understaffed-shifts');
        $resUnderstaffed->assertStatus(403);
    }
}
