<?php

namespace Tests\Feature;

use App\Models\ChamCong;
use App\Models\NhanVien;
use App\Models\PhanCongCa;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected TaiKhoan $managerAccount;
    protected TaiKhoan $staffAccount;
    protected NhanVien $managerNv;
    protected NhanVien $staffNv;

    protected function setUp(): void
    {
        parent::setUp();

        $roleManager = RoleTag::create(['ten_role' => 'Quản lý', 'trang_thai' => 'ACTIVE']);
        $roleStaff = RoleTag::create(['ten_role' => 'Phục vụ', 'trang_thai' => 'ACTIVE']);

        $this->managerAccount = TaiKhoan::create([
            'email'                => 'manager_attendance_test@example.com',
            'mat_khau'             => bcrypt('password123'),
            'vai_tro'              => 'MANAGER',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => 0,
        ]);
        $this->managerNv = NhanVien::create([
            'tai_khoan_id'  => $this->managerAccount->tai_khoan_id,
            'role_tag_id'   => $roleManager->role_tag_id,
            'ho_ten'        => 'Manager Test',
            'so_dien_thoai' => '0901000000',
            'muc_luong_gio' => 50000,
            'loai_hop_dong' => 'FULL_TIME',
            'trang_thai'    => 'ACTIVE',
        ]);

        $this->staffAccount = TaiKhoan::create([
            'email'                => 'staff_attendance_test@example.com',
            'mat_khau'             => bcrypt('password123'),
            'vai_tro'              => 'STAFF',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => 0,
        ]);
        $this->staffNv = NhanVien::create([
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'role_tag_id'   => $roleStaff->role_tag_id,
            'ho_ten'        => 'Staff Test',
            'so_dien_thoai' => '0901000001',
            'muc_luong_gio' => 30000,
            'loai_hop_dong' => 'PART_TIME',
            'trang_thai'    => 'ACTIVE',
        ]);
    }

    /**
     * Kiểm tra endpoint công khai không thể truy cập nếu chưa đăng nhập.
     */
    public function test_attendance_endpoints_require_authentication(): void
    {
        $response = $this->getJson('/api/attendance/today');
        $response->assertStatus(401);

        $responseMgr = $this->getJson('/api/manager/attendance');
        $responseMgr->assertStatus(401);
    }

    /**
     * Kiểm tra nhân viên không có quyền truy cập endpoint quản lý.
     */
    public function test_staff_cannot_access_manager_attendance_endpoints(): void
    {
        Sanctum::actingAs($this->staffAccount);

        $response = $this->getJson('/api/manager/attendance');
        $response->assertStatus(403);
    }

    /**
     * Kiểm tra Manager có thể xem danh sách đối soát chấm công.
     */
    public function test_manager_can_access_attendance_index(): void
    {
        Sanctum::actingAs($this->managerAccount);

        $response = $this->getJson('/api/manager/attendance');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'from',
                'to',
                'periodLabel',
                'counts',
                'rows',
                'employees',
                'roles',
            ]);
    }

    /**
     * Kiểm tra Staff có thể gọi API xem ca làm việc hôm nay.
     */
    public function test_staff_can_view_today_attendance(): void
    {
        Sanctum::actingAs($this->staffAccount);

        $response = $this->getJson('/api/attendance/today');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'message',
                'server_time',
                'shifts',
                'store_config',
            ]);
    }
}
