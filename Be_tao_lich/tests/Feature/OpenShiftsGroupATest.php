<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\TaiKhoan;
use App\Models\NhanVien;
use App\Models\RoleTag;
use App\Models\CaMau;
use App\Models\LichLamViec;
use App\Models\CaTrong;
use App\Models\DangKyCaTrong;
use App\Models\PhanCongCa;
use App\Models\NhuCauCa;
use Carbon\Carbon;

class OpenShiftsGroupATest extends TestCase
{
    use RefreshDatabase;

    protected TaiKhoan $managerUser;
    protected NhanVien $managerEmployee;
    protected TaiKhoan $staffUser1;
    protected NhanVien $staffEmployee1;
    protected TaiKhoan $staffUser2;
    protected NhanVien $staffEmployee2;
    protected RoleTag $rolePhucVu;
    protected RoleTag $rolePhaChe;
    protected CaMau $caSang;
    protected CaMau $caChieu;
    protected CaMau $caToi;
    protected CaMau $caTrung;
    protected LichLamViec $lich;

    protected function setUp(): void
    {
        parent::setUp();

        // Cố định "hôm nay" trước các ngày ca trong dữ liệu test (tránh test hỏng theo thời gian)
        \Carbon\Carbon::setTestNow('2026-11-02 06:00:00');

        // 1. Tạo vai trò
        $this->rolePhucVu = RoleTag::create([
            'role_tag_id' => 4,
            'ten_role'    => 'Phục vụ',
            'trang_thai'  => 'ACTIVE',
        ]);
        $this->rolePhaChe = RoleTag::create([
            'role_tag_id' => 5,
            'ten_role'    => 'Pha chế',
            'trang_thai'  => 'ACTIVE',
        ]);

        // 2. Tạo ca mẫu
        $this->caSang = CaMau::create([
            'ca_mau_id'   => 1,
            'ten_ca'      => 'Ca Sáng',
            'gio_bat_dau' => '07:00:00',
            'gio_ket_thuc'=> '12:00:00',
            'trang_thai'  => 'ACTIVE',
        ]);
        $this->caChieu = CaMau::create([
            'ca_mau_id'   => 2,
            'ten_ca'      => 'Ca Chiều',
            'gio_bat_dau' => '12:00:00',
            'gio_ket_thuc'=> '17:00:00',
            'trang_thai'  => 'ACTIVE',
        ]);
        $this->caToi = CaMau::create([
            'ca_mau_id'   => 3,
            'ten_ca'      => 'Ca Tối',
            'gio_bat_dau' => '17:00:00',
            'gio_ket_thuc'=> '22:00:00',
            'trang_thai'  => 'ACTIVE',
        ]);
        $this->caTrung = CaMau::create([
            'ca_mau_id'   => 6,
            'ten_ca'      => 'Ca Trưa Lỡ',
            'gio_bat_dau' => '10:00:00',
            'gio_ket_thuc'=> '14:00:00',
            'trang_thai'  => 'ACTIVE',
        ]);

        // 3. Tạo tài khoản & nhân viên Manager
        $this->managerUser = TaiKhoan::create([
            'email'              => 'manager1@test.com',
            'mat_khau'           => bcrypt('123456'),
            'vai_tro'            => 'MANAGER',
            'trang_thai'         => 'ACTIVE',
            'must_change_password' => false,
        ]);
        $this->managerEmployee = NhanVien::create([
            'tai_khoan_id'  => $this->managerUser->tai_khoan_id,
            'ho_ten'        => 'Quản Lý Nguyễn',
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'loai_hop_dong' => 'FULL_TIME',
            'muc_luong_gio' => 35000,
            'trang_thai'    => 'ACTIVE',
        ]);

        // 4. Tạo tài khoản & nhân viên Staff 1 (Phục vụ)
        $this->staffUser1 = TaiKhoan::create([
            'email'              => 'staff1@test.com',
            'mat_khau'           => bcrypt('123456'),
            'vai_tro'            => 'STAFF',
            'trang_thai'         => 'ACTIVE',
            'must_change_password' => false,
        ]);
        $this->staffEmployee1 = NhanVien::create([
            'tai_khoan_id'  => $this->staffUser1->tai_khoan_id,
            'ho_ten'        => 'Nhân Viên Trần A',
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 25000,
            'trang_thai'    => 'ACTIVE',
        ]);

        // 5. Tạo tài khoản & nhân viên Staff 2 (Pha chế)
        $this->staffUser2 = TaiKhoan::create([
            'email'              => 'staff2@test.com',
            'mat_khau'           => bcrypt('123456'),
            'vai_tro'            => 'STAFF',
            'trang_thai'         => 'ACTIVE',
            'must_change_password' => false,
        ]);
        $this->staffEmployee2 = NhanVien::create([
            'tai_khoan_id'  => $this->staffUser2->tai_khoan_id,
            'ho_ten'        => 'Nhân Viên Lê B',
            'role_tag_id'   => $this->rolePhaChe->role_tag_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 25000,
            'trang_thai'    => 'ACTIVE',
        ]);

        // 6. Tạo lịch làm việc tuần
        $this->lich = LichLamViec::create([
            'lich_id'    => 4,
            'ten_lich'   => 'Lịch Tuần 45 - 2026',
            'tu_ngay'    => '2026-11-02',
            'den_ngay'   => '2026-11-08',
            'trang_thai' => 'PUBLISHED',
            'phien_ban'  => 1,
            'tao_boi'    => 10,
        ]);

        // 7. Tạo nhu cầu ca mẫu
        NhuCauCa::create([
            'nhu_cau_ca_id' => 1,
            'lich_id'       => 4,
            'ca_mau_id'     => 1,
            'ngay_lam'      => '2026-11-04',
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'so_luong_can'  => 2,
        ]);
        NhuCauCa::create([
            'nhu_cau_ca_id' => 2,
            'lich_id'       => 4,
            'ca_mau_id'     => 2,
            'ngay_lam'      => '2026-11-04',
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'so_luong_can'  => 2,
        ]);
        NhuCauCa::create([
            'nhu_cau_ca_id' => 3,
            'lich_id'       => 4,
            'ca_mau_id'     => 3,
            'ngay_lam'      => '2026-11-04',
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'so_luong_can'  => 2,
        ]);
    }

    /**
     * TEST 1: Manager tạo ca trực mở thành công
     */
    public function test_manager_can_create_open_shift(): void
    {
        $payload = [
            'date'      => '2026-11-05',
            'ca_mau_id' => $this->caSang->ca_mau_id,
            'role_tag_id' => $this->rolePhucVu->role_tag_id,
            'needed'    => 2,
            'bonus'     => 50000,
            'note'      => 'Cần gấp nhân viên phục vụ sáng thứ 5',
        ];

        $response = $this->actingAs($this->managerUser)
            ->postJson('/api/manager/open-shifts', $payload);

        $response->assertStatus(201);
        $response->assertJson([
            'status'  => true,
            'message' => 'Tạo ca trực mở thành công.',
        ]);

        $this->assertDatabaseHas('ca_trongs', [
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 2,
            'so_luong_da_nhan' => 0,
            'tien_thuong'      => 50000,
            'trang_thai'       => 'OPEN',
        ]);
    }

    /**
     * TEST 2: Staff chỉ nhìn thấy ca trực mở phù hợp vai trò (hoặc ca mở chung role_tag_id NULL)
     */
    public function test_staff_sees_matching_open_shifts_only(): void
    {
        $caPhucVu = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $caPhaChe = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhaChe->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // Staff 1 (Phục vụ) chỉ thấy ca Phục vụ
        $response1 = $this->actingAs($this->staffUser1)->getJson('/api/staff/open-shifts');
        $response1->assertStatus(200);
        $data1 = $response1->json('data');
        $this->assertCount(1, $data1);
        $this->assertEquals($caPhucVu->ca_trong_id, $data1[0]['raw_id']);

        // Staff 2 (Pha chế) chỉ thấy ca Pha chế
        $response2 = $this->actingAs($this->staffUser2)->getJson('/api/staff/open-shifts');
        $response2->assertStatus(200);
        $data2 = $response2->json('data');
        $this->assertCount(1, $data2);
        $this->assertEquals($caPhaChe->ca_trong_id, $data2[0]['raw_id']);
    }

    /**
     * TEST 3: Staff claim ca -> Tạo PENDING registration, KHÔNG cập nhật phan_cong_cas
     */
    public function test_staff_claim_creates_pending_and_does_not_modify_assignments(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-06',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $initialAssignmentsCount = PhanCongCa::count();

        // Staff 1 claim
        $response = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim", [
                'note' => 'Tôi muốn nhận ca này',
            ]);

        $response->assertStatus(201);
        $response->assertJson([
            'status'  => true,
            'message' => 'Đăng ký nhận ca thành công. Vui lòng chờ Quản lý xác nhận.',
        ]);

        // Kiểm tra dang_ky_ca_trongs phải là PENDING
        $this->assertDatabaseHas('dang_ky_ca_trongs', [
            'ca_trong_id'  => $caTrong->ca_trong_id,
            'nhan_vien_id' => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'   => 'PENDING',
        ]);

        // Ca mở so_luong_da_nhan vẫn bằng 0 (chưa ai được duyệt)
        $caTrong->refresh();
        $this->assertEquals(0, $caTrong->so_luong_da_nhan);
        $this->assertEquals('OPEN', $caTrong->trang_thai);

        // BẢO TOÀN TUYỆT ĐỐI: phan_cong_cas KHÔNG ĐƯỢC TẠO Ở BƯỚC NÀY
        $this->assertEquals($initialAssignmentsCount, PhanCongCa::count());
        $this->assertDatabaseMissing('phan_cong_cas', [
            'nhan_vien_id' => $this->staffEmployee1->nhan_vien_id,
            'ngay_lam'     => '2026-11-06',
        ]);
    }

    /**
     * TEST 4: Manager Approve -> Cập nhật APPROVED, phân công ca chính thức được tạo/update
     */
    public function test_manager_approve_assigns_shift_and_updates_schedule(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-07',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $dangKy = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        // Manager duyệt
        $response = $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $dangKy->dang_ky_ca_trong_id,
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => true,
        ]);

        // dang_ky_ca_trongs chuyển sang APPROVED
        $dangKy->refresh();
        $this->assertEquals('APPROVED', $dangKy->trang_thai);

        // ca_trongs tăng số lượng đã nhận và chuyển sang FILLED vì cần 1 đã nhận 1
        $caTrong->refresh();
        $this->assertEquals(1, $caTrong->so_luong_da_nhan);
        $this->assertEquals('FILLED', $caTrong->trang_thai);

        // BẢNG PHÂN CÔNG CHÍNH THỨC ĐƯỢC TẠO
        $this->assertDatabaseHas('phan_cong_cas', [
            'nhan_vien_id' => $this->staffEmployee1->nhan_vien_id,
            'ngay_lam'     => '2026-11-07',
            'ca_mau_id'    => 1,
            'trang_thai'   => 'ASSIGNED',
            'xac_nhan'     => 1,
        ]);
    }

    /**
     * TEST 5: Manager Reject -> Chuyển REJECTED, phan_cong_cas không thay đổi
     */
    public function test_manager_reject_claim(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-07',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $dangKy = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        $response = $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/reject", [
                'registration_id' => $dangKy->dang_ky_ca_trong_id,
                'reason'          => 'Ưu tiên nhân viên khác',
            ]);

        $response->assertStatus(200);

        $dangKy->refresh();
        $this->assertEquals('REJECTED', $dangKy->trang_thai);
        $this->assertEquals('Ưu tiên nhân viên khác', $dangKy->ly_do_tu_choi);

        $caTrong->refresh();
        $this->assertEquals(0, $caTrong->so_luong_da_nhan);
        $this->assertEquals('OPEN', $caTrong->trang_thai);

        $this->assertDatabaseMissing('phan_cong_cas', [
            'nhan_vien_id' => $this->staffEmployee1->nhan_vien_id,
            'ngay_lam'     => '2026-11-07',
        ]);
    }

    /**
     * TEST 6: Nhân viên có ca khác trong ngày KHÔNG bị chặn nếu không trùng giờ (Thay thế quy tắc trống cả ngày)
     */
    public function test_staff_can_claim_different_shift_in_same_day_if_no_time_overlap(): void
    {
        // Gán sẵn Ca Chiều (12:00 - 17:00) cho Staff 1 vào ngày 2026-11-04
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 1,
            'ca_mau_id'     => $this->caChieu->ca_mau_id,
            'ngay_lam'      => '2026-11-04',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);

        // Mở Ca Sáng (07:00 - 12:00) ngày 2026-11-04 (tiếp giáp, KHÔNG TRÙNG GIỜ)
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-04',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // Staff 1 xem danh sách: ca mở phải eligible = true
        $resList = $this->actingAs($this->staffUser1)->getJson('/api/staff/open-shifts');
        $resList->assertStatus(200);
        $item = collect($resList->json('data'))->firstWhere('raw_id', $caTrong->ca_trong_id);
        $this->assertNotNull($item);
        $this->assertTrue($item['eligible']);

        // Staff 1 claim thành công (PENDING)
        $response = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");

        $response->assertStatus(201);
        $response->assertJson([
            'status' => true,
        ]);
    }

    /**
     * TEST 7: Phân quyền - Staff gọi API Manager bị 403 Forbidden
     */
    public function test_staff_cannot_access_manager_routes(): void
    {
        $response = $this->actingAs($this->staffUser1)
            ->getJson('/api/manager/open-shifts');

        $response->assertStatus(403);
    }

    /**
     * TEST 8: Phân quyền - Người chưa đăng nhập bị 401 Unauthorized (Không bao giờ fallback về User ID 1)
     */
    public function test_unauthenticated_user_cannot_access_routes(): void
    {
        $this->getJson('/api/manager/open-shifts')->assertStatus(401);
        $this->getJson('/api/staff/open-shifts')->assertStatus(401);
        $this->getJson('/api/open-shifts')->assertStatus(401);
        $this->getJson('/api/employees/open-shifts')->assertStatus(401);

        // Thử gọi POST tạo ca trực mở khi chưa đăng nhập
        $initialCount = CaTrong::count();
        $response = $this->postJson('/api/manager/open-shifts', [
            'date'      => '2026-11-09',
            'ca_mau_id' => 1,
            'needed'    => 1,
        ]);
        $response->assertStatus(401);

        $legacyResponse = $this->postJson('/api/open-shifts', [
            'date'      => '2026-11-09',
            'ca_mau_id' => 1,
            'needed'    => 1,
        ]);
        $legacyResponse->assertStatus(401);

        // Không có ca nào được tạo âm thầm với ID = 1
        $this->assertEquals($initialCount, CaTrong::count());
    }

    /**
     * TEST 9: Staff xem danh sách ca đã đăng ký của chính mình (My Claims)
     */
    public function test_staff_can_view_my_claims(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-08',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        $response = $this->actingAs($this->staffUser1)->getJson('/api/staff/open-shifts/my-claims');
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals('pending', $data[0]['my_claim_status']);
    }

    /**
     * TEST 10: Tương thích ngược với các route cũ (/employees/open-shifts, /open-shifts) thông qua CaTrongController Proxy
     */
    public function test_legacy_routes_compatibility(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-08',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // 1. Staff gọi route cũ /employees/open-shifts
        $resStaff = $this->actingAs($this->staffUser1)->getJson('/api/employees/open-shifts');
        $resStaff->assertStatus(200);

        // 2. Manager gọi route cũ /open-shifts
        $resManager = $this->actingAs($this->managerUser)->getJson('/api/open-shifts');
        $resManager->assertStatus(200);

        // 3. Manager gọi route cũ /open-shifts/sources
        $resSources = $this->actingAs($this->managerUser)->getJson('/api/open-shifts/sources?week=2026-11-02');
        $resSources->assertStatus(200);

        // 4. Staff claim ca thông qua route cũ /api/open-shifts/{id}/claim
        $resClaim = $this->actingAs($this->staffUser1)->postJson("/api/open-shifts/{$caTrong->ca_trong_id}/claim", [
            'note' => 'Đăng ký qua legacy route',
        ]);
        $resClaim->assertStatus(201);
        $dangKyId = $resClaim->json('data.dang_ky_ca_trong_id');

        // 5. Manager duyệt qua route cũ /api/open-shifts/{id}/approve
        $resApprove = $this->actingAs($this->managerUser)->postJson("/api/open-shifts/{$caTrong->ca_trong_id}/approve", [
            'registration_id' => $dangKyId,
        ]);
        $resApprove->assertStatus(200);

        // Xác nhận ca đã FILLED và phân công đã được tạo thành công
        $caTrong->refresh();
        $this->assertEquals('FILLED', $caTrong->trang_thai);
    }

    /**
     * TEST 11: Manager cập nhật ca trực mở thành công
     */
    public function test_manager_can_update_open_shift(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $response = $this->actingAs($this->managerUser)
            ->putJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}", [
                'needed' => 2,
                'bonus'  => 80000,
                'note'   => 'Cần tăng thêm 1 người',
            ]);

        $response->assertStatus(200);
        $caTrong->refresh();
        $this->assertEquals(2, $caTrong->so_luong_can);
        $this->assertEquals(80000, $caTrong->tien_thuong);
        $this->assertEquals('Cần tăng thêm 1 người', $caTrong->mo_ta);
    }

    /**
     * TEST 12: Manager hủy ca trực mở -> Tất cả claim PENDING tự động thành REJECTED
     */
    public function test_manager_cancel_open_shift_rejects_pending_claims(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-06',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $dangKy = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        $response = $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/cancel");

        $response->assertStatus(200);
        $caTrong->refresh();
        $this->assertEquals('CANCELLED', $caTrong->trang_thai);

        $dangKy->refresh();
        $this->assertEquals('REJECTED', $dangKy->trang_thai);
        $this->assertStringContainsString('bị Quản lý hủy', $dangKy->ly_do_tu_choi);
    }

    /**
     * TEST 13: Staff hủy yêu cầu đăng ký của chính mình khi còn PENDING
     */
    public function test_staff_can_cancel_own_pending_claim(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-06',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $dangKy = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        $response = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/cancel-claim");

        $response->assertStatus(200);
        $dangKy->refresh();
        $this->assertEquals('REJECTED', $dangKy->trang_thai);
        $this->assertStringContainsString('tự hủy', $dangKy->ly_do_tu_choi);
    }

    /**
     * TEST 14: Ngăn chặn Staff đăng ký nhận ca 2 lần
     */
    public function test_staff_cannot_claim_same_shift_twice(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-07',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 2,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // Lần 1: Thành công
        $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim")
            ->assertStatus(201);

        // Lần 2: Bị chặn 422
        $response = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");

        $response->assertStatus(422);
        $response->assertJson([
            'status'  => false,
            'message' => 'Bạn đã đăng ký nhận ca này rồi, vui lòng chờ Quản lý xét duyệt.',
        ]);
    }

    /**
     * TEST 15: Nhân viên không đúng Role_Tag bị chặn không được claim ca có role_tag cụ thể
     */
    public function test_staff_with_wrong_role_tag_cannot_claim(): void
    {
        // Ca cần Phục vụ
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-08',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // Staff 2 là Pha chế cố claim ca Phục vụ -> BỊ CHẶN 422
        $response = $this->actingAs($this->staffUser2)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");

        $response->assertStatus(422);
        $this->assertStringContainsString('Bạn không thể nhận ca này: Ca này yêu cầu vị trí', $response->json('message'));
    }

    /**
     * TEST 16: Khi ca đủ người (needed=1), Manager duyệt 1 người thì claim của người còn lại tự động REJECTED
     */
    public function test_auto_reject_remaining_claims_when_shift_filled(): void
    {
        $staffUser3 = TaiKhoan::create([
            'email'              => 'staff3@test.com',
            'mat_khau'           => bcrypt('123456'),
            'vai_tro'            => 'STAFF',
            'trang_thai'         => 'ACTIVE',
            'must_change_password' => false,
        ]);
        $staffEmployee3 = NhanVien::create([
            'tai_khoan_id'  => $staffUser3->tai_khoan_id,
            'ho_ten'        => 'Nhân Viên C',
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 25000,
            'trang_thai'    => 'ACTIVE',
        ]);

        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => 1,
            'ngay_lam'         => '2026-11-08',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $claim1 = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        $claim2 = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $staffEmployee3->nhan_vien_id,
            'thoi_gian_dang_ky' => now()->addMinute(),
            'trang_thai'        => 'PENDING',
        ]);

        // Manager duyệt Staff 1
        $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $claim1->dang_ky_ca_trong_id,
            ])
            ->assertStatus(200);

        $claim1->refresh();
        $this->assertEquals('APPROVED', $claim1->trang_thai);

        $caTrong->refresh();
        $this->assertEquals('FILLED', $caTrong->trang_thai);

        $claim2->refresh();
        $this->assertEquals('REJECTED', $claim2->trang_thai);
        $this->assertStringContainsString('đã đủ số lượng người nhận', $claim2->ly_do_tu_choi);
    }

    // =========================================================================
    // CÁC BÀI KIỂM TRA CHUYÊN BIỆT CHO 13 TÌNH HUỐNG YÊU CẦU
    // =========================================================================

    /**
     * TÌNH HUỐNG 1: Nhân viên chưa có ca trong ngày -> nhìn thấy và đăng ký được
     */
    public function test_case_1_staff_with_no_shifts_sees_and_claims_open_shift(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $res = $this->actingAs($this->staffUser1)->getJson('/api/staff/open-shifts');
        $res->assertStatus(200);
        $shift = collect($res->json('data'))->firstWhere('raw_id', $caTrong->ca_trong_id);
        $this->assertNotNull($shift);
        $this->assertTrue($shift['eligible']);

        $resClaim = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");
        $resClaim->assertStatus(201);
    }

    /**
     * TÌNH HUỐNG 2: Nhân viên có ca sáng, ca mở buổi tối -> nhìn thấy và đăng ký được
     */
    public function test_case_2_staff_with_morning_shift_can_claim_evening_shift(): void
    {
        // Staff 1 có ca sáng (07:00 - 12:00) ngày 2026-11-05
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 1,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => '2026-11-05',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);

        // Ca mở là Ca Tối (17:00 - 22:00) ngày 2026-11-05
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caToi->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $res = $this->actingAs($this->staffUser1)->getJson('/api/staff/open-shifts');
        $res->assertStatus(200);
        $shift = collect($res->json('data'))->firstWhere('raw_id', $caTrong->ca_trong_id);
        $this->assertNotNull($shift);
        $this->assertTrue($shift['eligible']);

        $resClaim = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");
        $resClaim->assertStatus(201);
    }

    /**
     * TÌNH HUỐNG 3: Nhân viên có ca chiều kết thúc đúng lúc ca mở bắt đầu -> đăng ký được
     */
    public function test_case_3_staff_with_afternoon_shift_can_claim_evening_shift_touching_boundary(): void
    {
        // Ca Chiều: 12:00 - 17:00
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 2,
            'ca_mau_id'     => $this->caChieu->ca_mau_id,
            'ngay_lam'      => '2026-11-05',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);

        // Ca Tối: 17:00 - 22:00 (bắt đầu đúng lúc ca chiều kết thúc)
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caToi->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $resClaim = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");
        $resClaim->assertStatus(201);
    }

    /**
     * TÌNH HUỐNG 4: Nhân viên có ca trùng một phần thời gian -> bị từ chối
     */
    public function test_case_4_staff_with_partially_overlapping_shift_is_rejected(): void
    {
        // Staff 1 có Ca Sáng: 07:00 - 12:00
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 1,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => '2026-11-05',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);

        // Ca mở là Ca Trưa Lỡ: 10:00 - 14:00 (trùng khung giờ 10:00 - 12:00)
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caTrung->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // Xem danh sách: eligible phải false
        $resList = $this->actingAs($this->staffUser1)->getJson('/api/staff/open-shifts');
        $shift = collect($resList->json('data'))->firstWhere('raw_id', $caTrong->ca_trong_id);
        $this->assertFalse($shift['eligible']);
        $this->assertStringContainsString('trùng thời gian', $shift['reason']);

        // Gửi claim -> Bị từ chối 422
        $resClaim = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");
        $resClaim->assertStatus(422);
        $this->assertStringContainsString('trùng thời gian', $resClaim->json('message'));
    }

    /**
     * TÌNH HUỐNG 5: Nhân viên đã có 2 ca trong ngày nhưng không trùng giờ -> không bị chặn chỉ vì số ca
     */
    public function test_case_5_staff_with_two_shifts_in_day_not_blocked_if_no_overlap(): void
    {
        // Gán 2 ca trong ngày: Ca Sáng (07-12) và Ca Chiều (12-17)
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 1,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => '2026-11-05',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 2,
            'ca_mau_id'     => $this->caChieu->ca_mau_id,
            'ngay_lam'      => '2026-11-05',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);

        // Ca mở là Ca Tối (17-22)
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caToi->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // Staff 1 claim thành công (PENDING)
        $resClaim = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");
        $resClaim->assertStatus(201);
        $dangKyId = $resClaim->json('data.dang_ky_ca_trong_id');

        // Manager duyệt thành công (không bị chặn bởi quy tắc 2 ca/ngày)
        $resApprove = $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $dangKyId,
            ]);
        $resApprove->assertStatus(200);
    }

    /**
     * TÌNH HUỐNG 6: Nhân viên đã vượt 9 giờ/ngày nhưng không trùng giờ -> không bị chặn chỉ vì tổng giờ
     */
    public function test_case_6_staff_over_9_hours_not_blocked_from_approval_if_no_overlap(): void
    {
        // 2 ca tổng cộng 10 giờ làm việc: 07-12 (5h) + 12-17 (5h) = 10h (> 9h)
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 1,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => '2026-11-05',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 2,
            'ca_mau_id'     => $this->caChieu->ca_mau_id,
            'ngay_lam'      => '2026-11-05',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);

        // Ca mở là Ca Tối (17-22, thêm 5h, tổng 15h)
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caToi->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $claim = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        // Manager duyệt thành công (không bị từ chối bởi quy tắc 9 giờ/ngày của OR-Tools)
        $res = $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $claim->dang_ky_ca_trong_id,
            ]);
        $res->assertStatus(200);
    }

    /**
     * TÌNH HUỐNG 7: Nhân viên có ca tối hôm trước, ca mở sáng hôm sau -> không bị chặn bởi giới hạn nghỉ 12 giờ
     */
    public function test_case_7_staff_with_previous_night_shift_can_claim_next_morning_shift(): void
    {
        // Ca Tối ngày 2026-11-04 (17:00 - 22:00)
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 3,
            'ca_mau_id'     => $this->caToi->ca_mau_id,
            'ngay_lam'      => '2026-11-04',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);

        // Ca mở là Ca Sáng ngày hôm sau 2026-11-05 (07:00 - 12:00) -> thời gian nghỉ là 9h (< 12h)
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $res = $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");
        $res->assertStatus(201);
    }

    /**
     * TÌNH HUỐNG 8: Ca mở role_tag_id NULL -> nhân viên phù hợp nhìn thấy và nhận được
     */
    public function test_case_8_open_shift_with_null_role_tag_is_visible_and_claimable(): void
    {
        // Ca mở không chỉ định vai trò (role_tag_id = null)
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => null,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // Cả Staff 1 (Phục vụ) và Staff 2 (Pha chế) đều nhìn thấy
        $res1 = $this->actingAs($this->staffUser1)->getJson('/api/staff/open-shifts');
        $res1->assertStatus(200);
        $this->assertNotNull(collect($res1->json('data'))->firstWhere('raw_id', $caTrong->ca_trong_id));

        $res2 = $this->actingAs($this->staffUser2)->getJson('/api/staff/open-shifts');
        $res2->assertStatus(200);
        $this->assertNotNull(collect($res2->json('data'))->firstWhere('raw_id', $caTrong->ca_trong_id));

        // Staff 2 claim thành công
        $resClaim = $this->actingAs($this->staffUser2)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim");
        $resClaim->assertStatus(201);
    }

    /**
     * TÌNH HUỐNG 9: Ca mở có role_tag_id cụ thể -> chỉ nhân viên đúng role nhìn thấy
     */
    public function test_case_9_open_shift_with_specific_role_tag_only_visible_to_that_role(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhaChe->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        // Staff 1 (Phục vụ) KHÔNG nhìn thấy
        $res1 = $this->actingAs($this->staffUser1)->getJson('/api/staff/open-shifts');
        $this->assertNull(collect($res1->json('data'))->firstWhere('raw_id', $caTrong->ca_trong_id));

        // Staff 2 (Pha chế) nhìn thấy
        $res2 = $this->actingAs($this->staffUser2)->getJson('/api/staff/open-shifts');
        $this->assertNotNull(collect($res2->json('data'))->firstWhere('raw_id', $caTrong->ca_trong_id));
    }

    /**
     * TÌNH HUỐNG 10: Staff đăng ký -> trạng thái PENDING, chưa thay đổi phân công
     */
    public function test_case_10_staff_claim_creates_pending_and_does_not_modify_assignments(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $initialAssignments = PhanCongCa::count();

        $this->actingAs($this->staffUser1)
            ->postJson("/api/staff/open-shifts/{$caTrong->ca_trong_id}/claim")
            ->assertStatus(201);

        $this->assertDatabaseHas('dang_ky_ca_trongs', [
            'ca_trong_id'  => $caTrong->ca_trong_id,
            'nhan_vien_id' => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'   => 'PENDING',
        ]);

        $this->assertEquals($initialAssignments, PhanCongCa::count());
    }

    /**
     * TÌNH HUỐNG 11: Manager duyệt -> mới cập nhật phân công
     */
    public function test_case_11_manager_approval_assigns_shift_and_updates_schedule(): void
    {
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $claim = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $claim->dang_ky_ca_trong_id,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('phan_cong_cas', [
            'nhan_vien_id' => $this->staffEmployee1->nhan_vien_id,
            'ngay_lam'     => '2026-11-05',
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'trang_thai'   => 'ASSIGNED',
        ]);
    }

    /**
     * TÌNH HUỐNG 12: Hai nhân viên cùng đăng ký vị trí cuối cùng -> không vượt số lượng cho phép
     */
    public function test_case_12_concurrent_claim_last_slot_does_not_exceed_capacity(): void
    {
        $staffUser3 = TaiKhoan::create([
            'email'              => 'staff3_case12@test.com',
            'mat_khau'           => bcrypt('123456'),
            'vai_tro'            => 'STAFF',
            'trang_thai'         => 'ACTIVE',
            'must_change_password' => false,
        ]);
        $staffEmployee3 = NhanVien::create([
            'tai_khoan_id'  => $staffUser3->tai_khoan_id,
            'ho_ten'        => 'Nhân Viên C',
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'loai_hop_dong' => 'PART_TIME',
            'muc_luong_gio' => 25000,
            'trang_thai'    => 'ACTIVE',
        ]);

        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $c1 = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);
        $c2 = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $staffEmployee3->nhan_vien_id,
            'thoi_gian_dang_ky' => now()->addMinute(),
            'trang_thai'        => 'PENDING',
        ]);

        // Manager duyệt c1
        $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $c1->dang_ky_ca_trong_id,
            ])
            ->assertStatus(200);

        // Ca mở đã đầy (FILLED)
        $caTrong->refresh();
        $this->assertEquals(1, $caTrong->so_luong_da_nhan);
        $this->assertEquals('FILLED', $caTrong->trang_thai);

        // Duyệt tiếp c2 phải bị từ chối 422
        $res2 = $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $c2->dang_ky_ca_trong_id,
            ]);
        $res2->assertStatus(422);
    }

    /**
     * TÌNH HUỐNG 13: Manager không thể duyệt nếu phân công gây trùng giờ
     */
    public function test_case_13_manager_cannot_approve_if_causes_time_overlap(): void
    {
        // Ca mở là Ca Sáng: 07:00 - 12:00
        $caTrong = CaTrong::create([
            'lich_id'          => 4,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => '2026-11-05',
            'role_tag_id'      => $this->rolePhucVu->role_tag_id,
            'so_luong_can'     => 1,
            'so_luong_da_nhan' => 0,
            'trang_thai'       => 'OPEN',
            'nguoi_mo_id'      => 10,
        ]);

        $claim = DangKyCaTrong::create([
            'ca_trong_id'       => $caTrong->ca_trong_id,
            'nhan_vien_id'      => $this->staffEmployee1->nhan_vien_id,
            'thoi_gian_dang_ky' => now(),
            'trang_thai'        => 'PENDING',
        ]);

        // Sau đó nhân viên được phân công 1 ca khác trùng khung giờ (Ca Trưa Lỡ 10:00 - 14:00)
        PhanCongCa::create([
            'lich_id'       => 4,
            'nhu_cau_ca_id' => 1,
            'ca_mau_id'     => $this->caTrung->ca_mau_id,
            'ngay_lam'      => '2026-11-05',
            'nhan_vien_id'  => $this->staffEmployee1->nhan_vien_id,
            'trang_thai'    => 'ASSIGNED',
            'xac_nhan'      => 1,
        ]);

        // Manager cố duyệt -> Bị chặn 422 vì gây trùng thời gian
        $res = $this->actingAs($this->managerUser)
            ->postJson("/api/manager/open-shifts/{$caTrong->ca_trong_id}/approve", [
                'registration_id' => $claim->dang_ky_ca_trong_id,
            ]);

        $res->assertStatus(422);
        $this->assertStringContainsString('trùng thời gian', $res->json('message'));
    }
}
