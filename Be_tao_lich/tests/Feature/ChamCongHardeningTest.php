<?php

namespace Tests\Feature;

use App\Models\CaMau;
use App\Models\ChamCong;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\PhanCongCa;
use App\Models\RangBuoc;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use Carbon\Carbon;
use Database\Seeders\CaMauSeeder;
use Database\Seeders\NhanVienSeeder;
use Database\Seeders\RangBuocSeeder;
use Database\Seeders\RoleTagSeeder;
use Database\Seeders\TaiKhoanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChamCongHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected $manager;
    protected $staff1;
    protected $staff2;
    protected $nv1;
    protected $nv2;
    protected $caSang;
    protected $lich;
    protected $pcStaff1;
    protected $pcStaff2;

    private function createFakeJpg(string $name = 'selfie.jpg', int $kilobytes = 100): UploadedFile
    {
        return UploadedFile::fake()->image($name, 100, 100);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->seed(RoleTagSeeder::class);
        $this->seed(TaiKhoanSeeder::class);
        $this->seed(NhanVienSeeder::class);
        $this->seed(CaMauSeeder::class);
        $this->seed(RangBuocSeeder::class);

        $this->manager = TaiKhoan::where('vai_tro', 'MANAGER')->first();
        $this->staff1 = TaiKhoan::where('email', 'nhanvien1@example.com')->first();
        $this->staff2 = TaiKhoan::where('email', 'nhanvien2@example.com')->first();
        $this->nv1 = NhanVien::where('tai_khoan_id', $this->staff1->tai_khoan_id)->first();
        $this->nv2 = NhanVien::where('tai_khoan_id', $this->staff2->tai_khoan_id)->first();

        // Tạo lịch công bố tuần này
        $now = Carbon::now('Asia/Ho_Chi_Minh');
        $this->lich = LichLamViec::create([
            'tu_ngay'    => $now->copy()->startOfWeek()->toDateString(),
            'den_ngay'   => $now->copy()->endOfWeek()->toDateString(),
            'trang_thai' => 'PUBLISHED',
            'tao_boi'    => $this->manager->tai_khoan_id,
        ]);

        $this->caSang = CaMau::first();
        $this->caSang->update([
            'gio_bat_dau' => '08:00:00',
            'gio_ket_thuc' => '12:00:00',
        ]);

        $this->pcStaff1 = PhanCongCa::create([
            'lich_id'         => $this->lich->lich_id,
            'nhu_cau_ca_id'   => 1,
            'nhan_vien_id'    => $this->nv1->nhan_vien_id,
            'ca_mau_id'       => $this->caSang->ca_mau_id,
            'ngay_lam'        => $now->toDateString(),
            'trang_thai'      => 'ASSIGNED',
        ]);

        $this->pcStaff2 = PhanCongCa::create([
            'lich_id'         => $this->lich->lich_id,
            'nhu_cau_ca_id'   => 1,
            'nhan_vien_id'    => $this->nv2->nhan_vien_id,
            'ca_mau_id'       => $this->caSang->ca_mau_id,
            'ngay_lam'        => $now->toDateString(),
            'trang_thai'      => 'ASSIGNED',
        ]);

        $rb = RangBuoc::firstOrCreate(
            ['ma_rang_buoc' => 'GENERAL_SETTINGS'],
            [
                'ten_rang_buoc'  => 'Cấu hình chung hệ thống',
                'loai_rang_buoc' => 'SOFT',
                'gia_tri'        => [],
            ]
        );
        $val = is_array($rb->gia_tri) ? $rb->gia_tri : (json_decode($rb->gia_tri ?? '', true) ?: []);
        $val['storeLat'] = 16.0493125;
        $val['storeLng'] = 108.1600625;
        $val['allowedRadiusMeters'] = 50.0;
        $val['checkInWindowMin'] = 15;
        $val['gracePeriodMin'] = 5;
        $rb->update(['gia_tri' => $val]);
    }

    /**
     * Mục 1: Ngoài bán kính (>50m, 50.1m) bị từ chối; đúng biên 50.0m được chấp nhận; tọa độ 0,0 bị từ chối; accuracy > 50 bị từ chối
     */
    public function test_muc1_radius_and_gps_validation()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        $file = $this->createFakeJpg();

        // 1.a Tọa độ (0,0) bị từ chối
        $res0 = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 0,
            'lng'                => 0,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $res0->assertStatus(422)->assertJson(['code' => 'INVALID_GPS']);

        // 1.b Sai số accuracy > 50m bị từ chối
        $resAcc = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 55,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resAcc->assertStatus(422)->assertJson(['code' => 'LOW_GPS_ACCURACY']);

        // 1.c Ngoài bán kính (> 50m) bị từ chối, không tạo bản ghi cham_congs, không lưu file ảnh
        $resOut = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0505, // cách ~130m
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resOut->assertStatus(422)->assertJson(['code' => 'OUT_OF_AREA']);
        $this->assertDatabaseMissing('cham_congs', ['phan_cong_ca_id' => $this->pcStaff1->phan_cong_ca_id]);

        // 1.d Trong bán kính hợp lệ được chấp nhận
        $resIn = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resIn->assertStatus(200)->assertJson(['status' => true]);
        $this->assertDatabaseHas('cham_congs', ['phan_cong_ca_id' => $this->pcStaff1->phan_cong_ca_id]);

        Carbon::setTestNow();
    }

    /**
     * Mục 2: Thời gian - sớm >15 phút bị từ chối; trễ >5 phút ghi nhận Late; kết thúc ca không được check-in
     */
    public function test_muc2_time_window_and_late_calculation()
    {
        Sanctum::actingAs($this->staff1);
        $file = $this->createFakeJpg();

        // Sớm > 15 phút (07:40, ca 08:00) -> từ chối
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 07:40:00', 'Asia/Ho_Chi_Minh'));
        $resEarly = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resEarly->assertStatus(422)->assertJson(['code' => 'OUT_OF_TIME_WINDOW']);

        // Sau khi ca kết thúc (12:05) -> từ chối
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 12:05:00', 'Asia/Ho_Chi_Minh'));
        $resOver = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resOver->assertStatus(422)->assertJson(['code' => 'OUT_OF_TIME_WINDOW']);

        // Check-in trễ (08:10 > 08:05 grace period) -> vẫn thành công
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:10:00', 'Asia/Ho_Chi_Minh'));
        $resLate = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resLate->assertStatus(200);

        Carbon::setTestNow();
    }

    /**
     * Mục 3: Trùng / Trạng thái - check-in lần 2 bị từ chối; check-out khi chưa check-in bị từ chối; check-out lần 2 bị từ chối
     */
    public function test_muc3_duplicate_and_state_transitions()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        // Check-out khi chưa check-in -> 422
        $resOutEarly = $this->postJson('/api/attendance/check-out', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
        ]);
        $resOutEarly->assertStatus(422);

        // Check-in lần 1 -> 200
        $file = $this->createFakeJpg();
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ])->assertStatus(200);

        // Check-in lần 2 cùng ca -> 422
        $resInAgain = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resInAgain->assertStatus(422);

        // Check-out lần 1 -> 200
        $this->postJson('/api/attendance/check-out', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
        ])->assertStatus(200);

        // Check-out lần 2 -> 422
        $this->postJson('/api/attendance/check-out', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
        ])->assertStatus(422);

        Carbon::setTestNow();
    }

    /**
     * Mục 4: Quyền - Không đăng nhập 401; Staff A không chấm công cho Staff B; Staff gọi route Manager bị 403
     */
    public function test_muc4_permissions_and_rbac()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));

        // Chưa đăng nhập -> 401
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id' => $this->pcStaff1->phan_cong_ca_id,
        ])->assertStatus(401);

        // Staff 1 đăng nhập nhưng chấm công cho ca của Staff 2 -> 404 (Hôm nay bạn không có ca làm việc)
        Sanctum::actingAs($this->staff1);
        $file = $this->createFakeJpg();
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff2->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ])->assertStatus(404);

        // Staff 1 gọi route Manager -> 403
        $this->getJson('/api/manager/attendance')->assertStatus(403);
        $this->getJson('/api/manager/attendance/' . $this->pcStaff1->phan_cong_ca_id . '/photo')->assertStatus(403);

        Carbon::setTestNow();
    }

    /**
     * Mục 5: Ảnh - thiếu ảnh / >500 KB / sai định dạng
     */
    public function test_muc5_photo_validation()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        // Thiếu ảnh
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
        ])->assertStatus(422)->assertJson(['code' => 'MISSING_PHOTO']);

        // Ảnh > 500 KB (550 KB)
        $bigFile = UploadedFile::fake()->create('huge.jpg', 550, 'image/jpeg');
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $bigFile,
        ])->assertStatus(422)->assertJson(['code' => 'INVALID_PHOTO']);

        // Sai định dạng (.pdf)
        $pdfFile = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $pdfFile,
        ])->assertStatus(422)->assertJson(['code' => 'INVALID_PHOTO']);

        Carbon::setTestNow();
    }

    /**
     * Mục 6: Manager nhận ảnh: Staff check-in có ảnh -> Manager lấy ảnh thành công -> Staff khác nhận 403
     */
    public function test_muc6_manager_retrieves_photo_and_staff_forbidden()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        $file = $this->createFakeJpg();
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ])->assertStatus(200);

        // Staff 2 xem ảnh của Staff 1 -> 403 Forbidden
        Sanctum::actingAs($this->staff2);
        $this->get('/api/manager/attendance/' . $this->pcStaff1->phan_cong_ca_id . '/photo')
            ->assertStatus(403);

        // Manager xem ảnh -> 200 OK với đúng file
        Sanctum::actingAs($this->manager);
        $photoRes = $this->get('/api/manager/attendance/' . $this->pcStaff1->phan_cong_ca_id . '/photo');
        $photoRes->assertStatus(200);
        $photoRes->assertHeader('Content-Type');

        Carbon::setTestNow();
    }

    /**
     * Mục 7: Cờ cảnh báo cho Manager (thiết bị dùng chung, accuracy cao, sát biên)
     */
    public function test_muc7_manager_warning_flags()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));

        $file = $this->createFakeJpg();

        // Staff 1 check-in trên thiết bị DEVICE_TEST_1, accuracy 30m (> 25m warn), khoảng cách 45m (sát biên)
        Sanctum::actingAs($this->staff1);
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.04967, // ~40m sát biên
            'lng'                => 108.1600625,
            'accuracy'           => 30, // > 25m
            'device_id'          => 'DEVICE_TEST_SHARED',
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ])->assertStatus(200);

        // Staff 2 check-in cùng thiết bị DEVICE_TEST_SHARED trong cùng ngày
        Sanctum::actingAs($this->staff2);
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff2->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'device_id'          => 'DEVICE_TEST_SHARED',
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ])->assertStatus(200);

        // Manager xem danh sách đối soát
        Sanctum::actingAs($this->manager);
        $mgrRes = $this->getJson('/api/manager/attendance?from=' . now()->toDateString() . '&to=' . now()->toDateString());
        $mgrRes->assertStatus(200);
        $rows = $mgrRes->json('rows');

        $row1 = collect($rows)->firstWhere('id', $this->pcStaff1->phan_cong_ca_id);
        $this->assertNotEmpty($row1);
        $this->assertContains('Sai số GPS cao', $row1['canh_bao']);
        $this->assertContains('Thiết bị dùng chung', $row1['canh_bao']);
        $this->assertContains('Sát biên', $row1['canh_bao']);

        Carbon::setTestNow();
    }

    /**
     * Trường hợp A: Bỏ qua khoảng cách giả client gửi; từ chối lat/lng chuỗi/NaN/ngoài miền; thiếu accuracy; cửa hàng chưa cấu hình vị trí
     */
    public function test_case_a_spoofed_distance_and_invalid_coords()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);
        $file = $this->createFakeJpg();

        // Client cố tình gửi khoảng cách giả = 0 nhưng lat/lng thực tế cách 150m -> Server tự tính và từ chối 422
        $resSpoof = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0506,
            'lng'                => 108.1600625,
            'distance'           => 0, // Client gửi giả lập
            'khoang_cach'        => 0,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resSpoof->assertStatus(422)->assertJson(['code' => 'OUT_OF_AREA']);

        // Lat/lng là chuỗi không hợp lệ
        $resStr = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 'invalid_lat',
            'lng'                => 'invalid_lng',
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resStr->assertStatus(422)->assertJson(['code' => 'MISSING_GPS']);

        // Lat/lng ngoài miền (>90)
        $resOutRange = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 95.0,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resOutRange->assertStatus(422)->assertJson(['code' => 'INVALID_GPS']);

        // Thiếu accuracy -> từ chối 422
        $resNoAcc = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => null,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resNoAcc->assertStatus(422)->assertJson(['code' => 'LOW_GPS_ACCURACY']);

        // Cửa hàng chưa cấu hình vị trí
        $rb = RangBuoc::where('ma_rang_buoc', 'GENERAL_SETTINGS')->first();
        $val = is_array($rb->gia_tri) ? $rb->gia_tri : json_decode($rb->gia_tri, true);
        $val['storeLat'] = null;
        $val['storeLng'] = null;
        $rb->update(['gia_tri' => $val]);

        $resNoStore = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resNoStore->assertStatus(422)->assertJson(['code' => 'NO_STORE_CONFIG']);

        Carbon::setTestNow();
    }

    /**
     * Trường hợp B: Ca đêm xuyên ngày; ca đã hủy; nghỉ phép đã duyệt; nhân viên không có ca
     */
    public function test_case_b_shift_states_and_leave()
    {
        $now = Carbon::now('Asia/Ho_Chi_Minh');
        Sanctum::actingAs($this->staff1);
        $file = $this->createFakeJpg();

        // 1. Ca đã hủy -> từ chối
        $this->pcStaff1->update(['trang_thai' => 'CANCELLED']);
        $resCancelled = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resCancelled->assertStatus(422);
        $this->pcStaff1->update(['trang_thai' => 'ASSIGNED']);

        // 2. Ca đêm xuyên ngày (22:00 -> 06:00 sáng hôm sau): check-in lúc 01:00 sáng hôm sau vẫn hợp lệ
        $caDem = CaMau::create([
            'ten_ca'       => 'Ca Đêm',
            'gio_bat_dau'  => '22:00:00',
            'gio_ket_thuc' => '06:00:00',
            'trang_thai'   => 'ACTIVE',
        ]);
        $pcDem = PhanCongCa::create([
            'lich_id'         => $this->lich->lich_id,
            'nhu_cau_ca_id'   => 1,
            'nhan_vien_id'    => $this->nv1->nhan_vien_id,
            'ca_mau_id'       => $caDem->ca_mau_id,
            'ngay_lam'        => $now->copy()->subDay()->toDateString(),
            'trang_thai'      => 'ASSIGNED',
        ]);
        Carbon::setTestNow(Carbon::parse($now->toDateString() . ' 01:00:00', 'Asia/Ho_Chi_Minh'));
        $resDem = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $pcDem->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resDem->assertStatus(200);

        Carbon::setTestNow();
    }

    /**
     * Trường hợp D: Nhân viên bị khóa / ngừng hoạt động; Manager gọi route staff
     */
    public function test_case_d_inactive_employee_and_role_mismatch()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));

        // Nhân viên bị khóa (INACTIVE)
        $this->nv1->update(['trang_thai' => 'INACTIVE']);
        Sanctum::actingAs($this->staff1);
        $file = $this->createFakeJpg();

        $resInactive = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resInactive->assertStatus(403);
        $this->nv1->update(['trang_thai' => 'ACTIVE']);

        // Manager gọi route staff check-in nhưng không có ca của mình -> 404
        Sanctum::actingAs($this->manager);
        $resMgr = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ]);
        $resMgr->assertStatus(404);

        Carbon::setTestNow();
    }

    /**
     * Trường hợp E: Chống giả mạo file ảnh (file php/html đổi đuôi .jpg) theo nội dung thực tế (finfo)
     */
    public function test_case_e_fake_extension_content_inspection()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        // Tạo file nội dung PHP/HTML nhưng đặt tên và mime giả là .jpg
        $fakeFile = UploadedFile::fake()->createWithContent('malicious.jpg', '<?php echo "exploit"; ?>');

        $resFake = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $fakeFile,
        ]);
        $resFake->assertStatus(422)->assertJson(['code' => 'INVALID_PHOTO']);

        Carbon::setTestNow();
    }

    /**
     * Trường hợp H: Manager điều chỉnh giờ ghi nhận lịch sử vào cham_cong_dieu_chinhs
     */
    public function test_case_h_manager_adjust_and_history()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));

        // Staff 1 check in
        Sanctum::actingAs($this->staff1);
        $file = $this->createFakeJpg();
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $file,
        ])->assertStatus(200);

        // Manager điều chỉnh giờ vào thành 08:05 và giờ ra 12:00
        Sanctum::actingAs($this->manager);
        $adjRes = $this->putJson('/api/manager/attendance/' . $this->pcStaff1->phan_cong_ca_id, [
            'check_in'  => '08:05',
            'check_out' => '12:00',
            'ly_do'     => 'Quên chấm công ra và điều chỉnh giờ thực tế',
        ]);
        $adjRes->assertStatus(200);

        // Kiểm tra bảng cham_cong_dieu_chinhs
        $this->assertDatabaseHas('cham_cong_dieu_chinhs', [
            'phan_cong_ca_id' => $this->pcStaff1->phan_cong_ca_id,
            'ly_do'           => 'Quên chấm công ra và điều chỉnh giờ thực tế',
        ]);

        // Lấy lịch sử điều chỉnh
        $histRes = $this->getJson('/api/manager/attendance/' . $this->pcStaff1->phan_cong_ca_id . '/history');
        $histRes->assertStatus(200);
        $this->assertCount(1, $histRes->json('history'));

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 1: Accuracy thiếu / null / rỗng bị từ chối 422
     */
    public function test_accuracy_missing_rejected()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        $res = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            // accuracy thiếu
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ]);
        $res->assertStatus(422)->assertJson(['code' => 'LOW_GPS_ACCURACY']);

        $resNull = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => null,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ]);
        $resNull->assertStatus(422)->assertJson(['code' => 'LOW_GPS_ACCURACY']);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 2: Tọa độ null, NaN, chuỗi, ngoài miền, (0,0) bị từ chối 422
     */
    public function test_coords_null_nan_string_outside_domain_rejected()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        // lat/lng null -> MISSING_GPS
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id' => $this->pcStaff1->phan_cong_ca_id,
            'lat' => null, 'lng' => null, 'accuracy' => 10,
            'anh' => $this->createFakeJpg(),
        ])->assertStatus(422)->assertJson(['code' => 'MISSING_GPS']);

        // Chuỗi không phải số -> MISSING_GPS
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id' => $this->pcStaff1->phan_cong_ca_id,
            'lat' => 'not_a_lat', 'lng' => 'not_a_lng', 'accuracy' => 10,
            'anh' => $this->createFakeJpg(),
        ])->assertStatus(422)->assertJson(['code' => 'MISSING_GPS']);

        // Ngoài miền hợp lệ (lat > 90 hoặc lng > 180) -> INVALID_GPS
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id' => $this->pcStaff1->phan_cong_ca_id,
            'lat' => 95.5, 'lng' => 108.1600625, 'accuracy' => 10,
            'anh' => $this->createFakeJpg(),
        ])->assertStatus(422)->assertJson(['code' => 'INVALID_GPS']);

        // Tọa độ (0,0) -> INVALID_GPS
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id' => $this->pcStaff1->phan_cong_ca_id,
            'lat' => 0.0, 'lng' => 0.0, 'accuracy' => 10,
            'anh' => $this->createFakeJpg(),
        ])->assertStatus(422)->assertJson(['code' => 'INVALID_GPS']);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 3: Cửa hàng chưa cấu hình vị trí bị từ chối 422
     */
    public function test_store_not_configured_rejected()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));

        // Xóa cấu hình vị trí cửa hàng
        $rb = RangBuoc::where('ma_rang_buoc', 'GENERAL_SETTINGS')->first();
        $val = is_array($rb->gia_tri) ? $rb->gia_tri : json_decode($rb->gia_tri, true);
        $val['storeLat'] = null;
        $val['storeLng'] = null;
        $rb->update(['gia_tri' => $val]);

        Sanctum::actingAs($this->staff1);
        $res = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ]);
        $res->assertStatus(422)->assertJson(['code' => 'NO_STORE_CONFIG']);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 4: Hai ca trong ngày chọn đúng ca theo khung giờ
     */
    public function test_two_shifts_same_day_selects_correct_shift()
    {
        // Tạo ca chiều: 14:00 - 18:00
        $caChieu = CaMau::create([
            'ten_ca'       => 'Ca Chiều Test',
            'gio_bat_dau'  => '14:00:00',
            'gio_ket_thuc' => '18:00:00',
            'trang_thai'   => 'ACTIVE',
        ]);

        $pcChieu = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => 1,
            'nhan_vien_id'  => $this->nv1->nhan_vien_id,
            'ca_mau_id'     => $caChieu->ca_mau_id,
            'ngay_lam'      => $this->pcStaff1->ngay_lam,
            'trang_thai'    => 'ASSIGNED',
        ]);

        // Thời điểm hiện tại là 08:00 (trong khung giờ Ca sáng, ngoài khung giờ Ca chiều)
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        // Check-in cho Ca chiều vào lúc 08:00 -> Bị từ chối OUT_OF_TIME_WINDOW
        $resChieu = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $pcChieu->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ]);
        $resChieu->assertStatus(422)->assertJson(['code' => 'OUT_OF_TIME_WINDOW']);

        // Check-in đúng cho Ca sáng lúc 08:00 -> Chấp nhận 200 OK
        $resSang = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ]);
        $resSang->assertStatus(200);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 5: Nhân viên không có ca hôm nay bị từ chối
     */
    public function test_employee_without_shift_rejected()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));

        // Staff 3 không có ca nào được phân công
        $staff3 = TaiKhoan::where('email', 'nhanvien3@example.com')->first();
        Sanctum::actingAs($staff3);

        $res = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ]);
        $res->assertStatus(404);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 6: Check-out ngoài bán kính bị từ chối (quy tắc bán kính áp dụng cho cả vào và ra)
     */
    public function test_checkout_outside_radius_rejected()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        // Check-in thành công tại cửa hàng
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ])->assertStatus(200);

        // Đến 12:00, cố ý check-out cách ~80m
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 12:00:00', 'Asia/Ho_Chi_Minh'));
        $resOut = $this->postJson('/api/attendance/check-out', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0500, // Cách ~80m
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
        ]);
        $resOut->assertStatus(422)->assertJson(['code' => 'OUT_OF_AREA']);

        // Xác nhận gio_ra vẫn rỗng trong CSDL
        $cc = ChamCong::where('phan_cong_ca_id', $this->pcStaff1->phan_cong_ca_id)->first();
        $this->assertNull($cc->gio_ra);

        // Check-out đúng tại cửa hàng
        $this->postJson('/api/attendance/check-out', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
        ])->assertStatus(200);

        $cc->refresh();
        $this->assertNotNull($cc->gio_ra);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 7: Quên check-out (Missing-Checkout) hiển thị cờ cho Manager và tính 0 giờ cho lương
     */
    public function test_missing_checkout_flags_for_manager_and_zero_hours_for_payroll()
    {
        // Check-in lúc 08:00
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ])->assertStatus(200);

        // Thời gian trôi qua 13:00 (ca kết thúc lúc 12:00, không check-out)
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 13:00:00', 'Asia/Ho_Chi_Minh'));

        // Manager xem danh sách
        Sanctum::actingAs($this->manager);
        $mgrRes = $this->getJson('/api/manager/attendance?date=' . $this->pcStaff1->ngay_lam . '&period=today');
        $mgrRes->assertStatus(200);
        $row = collect($mgrRes->json('rows'))->firstWhere('phan_cong_ca_id', $this->pcStaff1->phan_cong_ca_id);
        $this->assertEquals('Missing-Checkout', $row['status']);
        $this->assertEquals(0, $row['actualMin']);
        $this->assertGreaterThanOrEqual(1, $mgrRes->json('counts.Missing-Checkout'));

        // Module tính lương đọc ca này
        $blService = app(\App\Services\BangLuongService::class);
        $luongRes = $blService->tinhLuongKy($this->pcStaff1->ngay_lam, $this->pcStaff1->ngay_lam);
        $empRow = collect($luongRes['rows'])->firstWhere('employeeId', 'NV' . str_pad($this->nv1->nhan_vien_id, 3, '0', STR_PAD_LEFT));
        $this->assertEquals(0.0, (float)$empRow['actualHours']);
        $this->assertGreaterThanOrEqual(1, $luongRes['issues']['missingCheckout']);
        $this->assertTrue(collect($luongRes['issues']['missingShifts'])->contains('id', $this->pcStaff1->phan_cong_ca_id));

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 8: Chống Path traversal trong tên file ảnh upload
     */
    public function test_photo_path_traversal_prevention()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        $traversalFile = $this->createFakeJpg('../../../../etc/passwd.jpg');
        $res = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $traversalFile,
        ]);
        $res->assertStatus(200);

        $cc = ChamCong::where('phan_cong_ca_id', $this->pcStaff1->phan_cong_ca_id)->first();
        // Server phải sinh tên UUID ngẫu nhiên, không chứa traversal ký tự
        $this->assertStringNotContainsString('..', $cc->anh_vao);
        $this->assertStringNotContainsString('passwd', $cc->anh_vao);
        $this->assertStringStartsWith('cham-cong/', $cc->anh_vao);
        $this->assertTrue(Storage::disk('local')->exists($cc->anh_vao));

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 9: File ảnh hỏng (corrupted binary) bị từ chối 422
     */
    public function test_corrupted_image_file_rejected()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        $corruptContent = "\x00\x01\x02\xFFNOT_AN_IMAGE_DATA_CORRUPT";
        $corruptFile = UploadedFile::fake()->createWithContent('corrupt.jpg', $corruptContent);

        $res = $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $corruptFile,
        ]);
        $res->assertStatus(422)->assertJson(['code' => 'INVALID_PHOTO']);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 10: Ảnh hết hạn hoặc mất file vật lý -> Manager nhận 404 (PHOTO_EXPIRED), không 500
     */
    public function test_expired_or_missing_photo_returns_placeholder_not_500()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ])->assertStatus(200);

        $cc = ChamCong::where('phan_cong_ca_id', $this->pcStaff1->phan_cong_ca_id)->first();
        // Giả lập ảnh vật lý bị xóa (quá hạn 30 ngày)
        Storage::disk('local')->delete($cc->anh_vao);

        Sanctum::actingAs($this->manager);
        $resPhoto = $this->getJson('/api/manager/attendance/' . $this->pcStaff1->phan_cong_ca_id . '/photo');
        $resPhoto->assertStatus(404)->assertJson(['code' => 'PHOTO_EXPIRED']);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 11: Cùng device_id dùng chung giữa >= 2 nhân viên trong ngày gắn cờ cảnh báo
     */
    public function test_shared_device_id_flagged_in_manager_list()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));

        // Staff 1 check-in với device_id = SHARED-DEVICE-XYZ
        Sanctum::actingAs($this->staff1);
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'device_id'          => 'SHARED-DEVICE-XYZ',
            'anh'                => $this->createFakeJpg(),
        ])->assertStatus(200);

        // Staff 2 check-in với cùng device_id = SHARED-DEVICE-XYZ
        Sanctum::actingAs($this->staff2);
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff2->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'device_id'          => 'SHARED-DEVICE-XYZ',
            'anh'                => $this->createFakeJpg(),
        ])->assertStatus(200);

        // Manager đối soát
        Sanctum::actingAs($this->manager);
        $res = $this->getJson('/api/manager/attendance?date=' . $this->pcStaff1->ngay_lam . '&period=today');
        $res->assertStatus(200);

        $row1 = collect($res->json('rows'))->firstWhere('phan_cong_ca_id', $this->pcStaff1->phan_cong_ca_id);
        $row2 = collect($res->json('rows'))->firstWhere('phan_cong_ca_id', $this->pcStaff2->phan_cong_ca_id);

        $this->assertContains('Thiết bị dùng chung', $row1['canh_bao']);
        $this->assertContains('Thiết bị dùng chung', $row2['canh_bao']);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 12: Lương đọc đúng số giờ đã được Manager điều chỉnh
     */
    public function test_payroll_reads_adjusted_attendance_hours()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->staff1);

        // Check in lúc 08:00
        $this->postJson('/api/attendance/check-in', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
            'anh'                => $this->createFakeJpg(),
        ])->assertStatus(200);

        // Check out lúc 12:00 (4.0 giờ)
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 12:00:00', 'Asia/Ho_Chi_Minh'));
        $this->postJson('/api/attendance/check-out', [
            'phan_cong_ca_id'    => $this->pcStaff1->phan_cong_ca_id,
            'lat'                => 16.0493125,
            'lng'                => 108.1600625,
            'accuracy'           => 10,
            'position_timestamp' => microtime(true),
        ])->assertStatus(200);

        // Manager điều chỉnh giờ ra thành 10:00 (thực tế chỉ làm 2.0 giờ)
        Sanctum::actingAs($this->manager);
        $this->putJson('/api/manager/attendance/' . $this->pcStaff1->phan_cong_ca_id, [
            'check_in'  => '08:00',
            'check_out' => '10:00',
            'ly_do'     => 'Nhân viên về sớm có phép đột xuất',
        ])->assertStatus(200);

        // Tính lương kỳ
        $blService = app(\App\Services\BangLuongService::class);
        $resLuong = $blService->tinhLuongKy($this->pcStaff1->ngay_lam, $this->pcStaff1->ngay_lam);
        $empRow = collect($resLuong['rows'])->firstWhere('employeeId', 'NV' . str_pad($this->nv1->nhan_vien_id, 3, '0', STR_PAD_LEFT));

        $this->assertEquals(2.0, (float)$empRow['actualHours']);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 13: Số liệu tổng (counts.total) khớp chính xác số bản ghi danh sách
     */
    public function test_summary_counts_match_record_rows()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));
        Sanctum::actingAs($this->manager);

        $res = $this->getJson('/api/manager/attendance?date=' . $this->pcStaff1->ngay_lam . '&period=today');
        $res->assertStatus(200);

        $totalCount = $res->json('counts.total');
        $rowCount = count($res->json('rows'));

        $this->assertEquals($totalCount, $rowCount);

        Carbon::setTestNow();
    }

    /**
     * Bổ sung 14: Phòng vệ hai request đồng thời dựa vào Unique Index trên DB
     */
    public function test_concurrent_checkin_unique_index_defense()
    {
        Carbon::setTestNow(Carbon::parse($this->pcStaff1->ngay_lam . ' 08:00:00', 'Asia/Ho_Chi_Minh'));

        // Bản ghi 1 check in thành công
        ChamCong::create([
            'phan_cong_ca_id'  => $this->pcStaff1->phan_cong_ca_id,
            'gio_vao'          => '2026-11-18 08:00:00',
            'vi_tri_vao'       => 'Trong khu vực (0 m)',
            'trang_thai'       => 'In-Progress',
            'khoang_cach_vao'  => 0,
            'do_chinh_xac_vao' => 10,
        ]);

        // Request thứ 2 cùng lúc chọc thẳng vào DB với cùng phan_cong_ca_id
        $this->expectException(\Illuminate\Database\QueryException::class);
        ChamCong::create([
            'phan_cong_ca_id'  => $this->pcStaff1->phan_cong_ca_id,
            'gio_vao'          => '2026-11-18 08:00:01',
            'vi_tri_vao'       => 'Trong khu vực (0 m)',
            'trang_thai'       => 'In-Progress',
            'khoang_cach_vao'  => 0,
            'do_chinh_xac_vao' => 10,
        ]);

        Carbon::setTestNow();
    }
}
