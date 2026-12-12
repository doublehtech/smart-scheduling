<?php

namespace Tests\Feature;

use App\Models\BangLuong;
use App\Models\CaMau;
use App\Models\ChamCong;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\NhuCauCa;
use App\Models\PhanCongCa;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ManagerReportExcelTest extends TestCase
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
    protected LichLamViec $lich;
    protected NhuCauCa $nhuCau;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolePhaChe = RoleTag::create(['ten_role' => 'Pha chế', 'trang_thai' => 'ACTIVE']);
        $this->rolePhucVu = RoleTag::create(['ten_role' => 'Phục vụ', 'trang_thai' => 'ACTIVE']);

        // Manager
        $this->managerAccount = TaiKhoan::create([
            'email'                => 'manager_report@example.com',
            'mat_khau'             => bcrypt('password123'),
            'vai_tro'              => 'MANAGER',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => false,
        ]);
        $this->managerNv = NhanVien::create([
            'tai_khoan_id'  => $this->managerAccount->tai_khoan_id,
            'role_tag_id'   => $this->rolePhaChe->role_tag_id,
            'ho_ten'        => 'Quản lý Hệ Thống',
            'so_dien_thoai' => '0901000000',
            'muc_luong_gio' => 50000,
            'loai_hop_dong' => 'FULL_TIME',
            'trang_thai'    => 'ACTIVE',
        ]);

        // Staff A (Pha chế)
        $this->staffAccount = TaiKhoan::create([
            'email'                => 'staff_a@example.com',
            'mat_khau'             => bcrypt('password123'),
            'vai_tro'              => 'STAFF',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => false,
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

        // Staff B (Phục vụ)
        $accountB = TaiKhoan::create([
            'email'                => 'staff_b@example.com',
            'mat_khau'             => bcrypt('password123'),
            'vai_tro'              => 'STAFF',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => false,
        ]);
        $this->staffB = NhanVien::create([
            'tai_khoan_id'  => $accountB->tai_khoan_id,
            'role_tag_id'   => $this->rolePhucVu->role_tag_id,
            'ho_ten'        => 'Trần Thị Bích',
            'so_dien_thoai' => '0901000002',
            'muc_luong_gio' => 28000,
            'loai_hop_dong' => 'PART_TIME',
            'trang_thai'    => 'ACTIVE',
        ]);

        $this->caSang = CaMau::create([
            'ten_ca'       => 'Ca Sáng',
            'gio_bat_dau'  => '06:00:00',
            'gio_ket_thuc' => '11:00:00',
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
            'so_luong_can' => 1,
        ]);
    }

    /**
     * 1. Test danh mục vị trí công việc (RoleTags) lấy từ MySQL
     */
    public function test_get_role_tags_options_from_mysql()
    {
        Sanctum::actingAs($this->managerAccount);

        $res = $this->getJson('/api/manager/reports/options');
        $res->assertStatus(200)
            ->assertJson(['status' => true]);

        $roleTags = $res->json('roleTags');
        $this->assertContains('Pha chế', $roleTags);
        $this->assertContains('Phục vụ', $roleTags);
        $this->assertNotContains('Quản lý', $roleTags);
    }

    /**
     * 2. Test tổng quan báo cáo (Overview KPIs và 3 biểu đồ)
     */
    public function test_get_report_overview_with_kpis_and_charts()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $monday = $now->startOfWeek()->toDateString();

        // Tạo 1 ca làm cho Staff A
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

        $res = $this->getJson('/api/manager/reports/overview?period=week');
        $res->assertStatus(200)
            ->assertJson(['status' => true]);

        $data = $res->json('data');
        $this->assertArrayHasKey('cards', $data);
        $this->assertArrayHasKey('charts', $data);

        // Kiểm tra KPI
        $this->assertEquals(5.0, $data['cards']['scheduledHours']);
        $this->assertEquals(5.0, $data['cards']['actualHours']);
        $this->assertEquals(1, $data['cards']['totalShifts']);

        // Kiểm tra cấu trúc 3 biểu đồ
        $this->assertArrayHasKey('payrollPerEmployee', $data['charts']);
        $this->assertArrayHasKey('hoursPerEmployee', $data['charts']);
        $this->assertArrayHasKey('attendance', $data['charts']);
        $this->assertCount(3, $data['charts']['attendance']); // Đúng giờ, Đi trễ, Vắng mặt
    }

    /**
     * 3. Test lọc theo vị trí công việc cụ thể
     */
    public function test_report_filtered_by_role_tag()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $monday = $now->startOfWeek()->toDateString();

        // Ca cho Staff A (Pha chế)
        PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->staffA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $monday,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        // Lọc Pha chế -> có dữ liệu
        $resPhaChe = $this->getJson('/api/manager/reports/overview?period=week&roleTag=' . urlencode('Pha chế'));
        $resPhaChe->assertStatus(200);
        $this->assertEquals(5.0, $resPhaChe->json('data.cards.scheduledHours'));

        // Lọc Phục vụ -> không có ca của Phục vụ trong tuần
        $resPhucVu = $this->getJson('/api/manager/reports/overview?period=week&roleTag=' . urlencode('Phục vụ'));
        $resPhucVu->assertStatus(200);
        $this->assertEquals(0.0, $resPhucVu->json('data.cards.scheduledHours'));
    }

    /**
     * 4. Test xuất file Excel thực tế bằng PhpSpreadsheet (4 Sheets + 3 Biểu đồ Native)
     */
    public function test_export_excel_with_4_sheets_and_3_native_charts()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $monday = $now->startOfWeek()->toDateString();

        // Tạo 1 ca làm cho Staff A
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
            'gio_vao'         => "$monday 06:10:00", // Đi trễ 10 phút
            'gio_ra'          => "$monday 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        $res = $this->get('/api/manager/reports/export-excel?period=week');
        $res->assertStatus(200);
        $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Lưu content ra file tạm để kiểm tra cấu trúc PhpSpreadsheet
        $content = $res->streamedContent();
        $this->assertNotEmpty($content);

        $tmpFile = storage_path('framework/testing/test_rep_' . uniqid() . '.xlsx');
        @mkdir(dirname($tmpFile), 0777, true);
        file_put_contents($tmpFile, $content);

        $reader = IOFactory::createReader('Xlsx');
        $reader->setIncludeCharts(true);
        $spreadsheet = $reader->load($tmpFile);

        // 1. Kiểm tra 4 Sheets
        $sheetNames = $spreadsheet->getSheetNames();
        $this->assertContains('Tong quan bao cao', $sheetNames);
        $this->assertContains('Chi tiet gio lam', $sheetNames);
        $this->assertContains('Chi tiet chi phi luong', $sheetNames);
        $this->assertContains('Chi tiet cham cong', $sheetNames);

        // 2. Kiểm tra 3 biểu đồ trên Sheet 1
        $s1 = $spreadsheet->getSheetByName('Tong quan bao cao');
        $charts = $s1->getChartCollection();
        $this->assertCount(3, $charts, 'Sheet 1 phải có đúng 3 biểu đồ Excel thực tế');

        // 3. Kiểm tra công thức và dữ liệu Sheet 2 (Giờ làm)
        $s2 = $spreadsheet->getSheetByName('Chi tiet gio lam');
        $this->assertEquals('CHI TIẾT GIỜ LÀM VIỆC THEO NHÂN VIÊN (TUẦN NÀY (' . Carbon::parse($monday)->format('d/m') . ' - ' . Carbon::parse($now->endOfWeek()->toDateString())->format('d/m/Y') . '))', $s2->getCell('A1')->getValue());
        $this->assertEquals('Mã NV', $s2->getCell('A3')->getValue());
        $this->assertEquals('Nguyễn Văn An', $s2->getCell('B4')->getValue());

        // 4. Kiểm tra Sheet 3 (Lương)
        $s3 = $spreadsheet->getSheetByName('Chi tiet chi phi luong');
        $this->assertEquals('Mã NV', $s3->getCell('A3')->getValue());
        $this->assertEquals('Tổng chi phí lương', $s3->getCell('H3')->getValue());

        // 5. Kiểm tra Sheet 4 (Chấm công)
        $s4 = $spreadsheet->getSheetByName('Chi tiet cham cong');
        $this->assertEquals('Đi trễ', $s4->getCell('G4')->getValue());
        $this->assertEquals(10, $s4->getCell('H4')->getValue());

        @unlink($tmpFile);
    }

    /**
     * 5. Test chặn Staff truy cập API Báo cáo (403)
     */
    public function test_staff_cannot_access_reports_api()
    {
        Sanctum::actingAs($this->staffAccount);

        $resOverview = $this->getJson('/api/manager/reports/overview');
        $resOverview->assertStatus(403);

        $resExport = $this->get('/api/manager/reports/export-excel');
        $resExport->assertStatus(403);
    }
}
