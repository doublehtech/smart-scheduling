<?php

namespace Tests\Feature;

use App\Exceptions\XungDotPhienBanException;
use App\Models\CaMau;
use App\Models\CaTrong;
use App\Models\DangKyCaTrong;
use App\Models\LichLamViec;
use App\Models\NhuCauCa;
use App\Models\NhanVien;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenShiftOptimisticLockTest extends TestCase
{
    use RefreshDatabase;

    private TaiKhoan $quanLy;
    /** @var TaiKhoan[] */
    private array $nhanViens = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-02 06:00:00');

        RoleTag::create(['role_tag_id' => 4, 'ten_role' => 'Phục vụ', 'trang_thai' => 'ACTIVE']);
        CaMau::create(['ca_mau_id' => 1, 'ten_ca' => 'Ca Sáng', 'gio_bat_dau' => '07:00:00', 'gio_ket_thuc' => '12:00:00', 'trang_thai' => 'ACTIVE']);

        $this->quanLy = $this->taoTaiKhoan('ql@test.com', 'MANAGER');
        foreach (['a', 'b'] as $ten) {
            $this->nhanViens[] = $this->taoTaiKhoan("{$ten}@test.com", 'STAFF');
        }
    }

    private function taoTaiKhoan(string $email, string $vaiTro): TaiKhoan
    {
        $tk = TaiKhoan::create([
            'email' => $email, 'mat_khau' => bcrypt('123456'), 'vai_tro' => $vaiTro,
            'trang_thai' => 'ACTIVE', 'must_change_password' => false,
        ]);
        NhanVien::create([
            'tai_khoan_id' => $tk->tai_khoan_id, 'ho_ten' => $email, 'role_tag_id' => 4,
            'loai_hop_dong' => 'PART_TIME', 'muc_luong_gio' => 25000, 'trang_thai' => 'ACTIVE',
        ]);
        return $tk;
    }

    private function taoCaTrong(int $can = 1): CaTrong
    {
        return CaTrong::create([
            'ca_mau_id' => 1, 'ngay_lam' => '2026-11-05', 'role_tag_id' => 4,
            'so_luong_can' => $can, 'so_luong_da_nhan' => 0, 'trang_thai' => 'OPEN',
        ]);
    }

    private function nhanCa(TaiKhoan $tk, CaTrong $ca, ?int $version = null)
    {
        return $this->actingAs($tk)->postJson(
            "/api/staff/open-shifts/{$ca->ca_trong_id}/claim",
            $version === null ? [] : ['version' => $version]
        );
    }

    public function test_second_writer_with_old_copy_is_rejected(): void
    {
        $id = $this->taoCaTrong()->ca_trong_id;
        $banA = CaTrong::find($id);
        $banB = CaTrong::find($id);

        $banA->mo_ta = 'A ghi trước';
        $banA->luuVoiKhoaLacQuan();
        $this->assertSame(2, $banA->version);

        $banB->mo_ta = 'B ghi đè';
        try {
            $banB->luuVoiKhoaLacQuan();
            $this->fail('Bản đọc cũ không được phép ghi đè');
        } catch (XungDotPhienBanException) {
            $this->assertDatabaseHas('ca_trongs', ['ca_trong_id' => $id, 'mo_ta' => 'A ghi trước', 'version' => 2]);
        }
    }

    public function test_claim_with_stale_version_returns_409_and_creates_nothing(): void
    {
        $ca = $this->taoCaTrong(2);

        $this->nhanCa($this->nhanViens[0], $ca, 1)->assertStatus(201);
        $this->assertSame(2, $ca->fresh()->version);

        // Người thứ hai vẫn đang giữ danh sách cũ (version 1)
        $this->nhanCa($this->nhanViens[1], $ca, 1)->assertStatus(409);
        $this->assertSame(1, DangKyCaTrong::where('ca_trong_id', $ca->ca_trong_id)->count());

        // Tải lại, lấy version mới thì nhận được chỗ còn lại
        $this->nhanCa($this->nhanViens[1], $ca, 2)->assertStatus(201);
    }

    public function test_last_slot_cannot_be_held_by_two_staff(): void
    {
        $ca = $this->taoCaTrong(1);

        $this->nhanCa($this->nhanViens[0], $ca)->assertStatus(201);
        $this->nhanCa($this->nhanViens[1], $ca)->assertStatus(409);
        $this->assertSame(1, DangKyCaTrong::where('ca_trong_id', $ca->ca_trong_id)->count());
    }

    public function test_manager_update_with_stale_version_returns_409(): void
    {
        $ca = $this->taoCaTrong(1);
        $this->nhanCa($this->nhanViens[0], $ca)->assertStatus(201); // version 1 -> 2

        $url = "/api/manager/open-shifts/{$ca->ca_trong_id}";
        $this->actingAs($this->quanLy)->putJson($url, ['bonus' => 90000, 'version' => 1])->assertStatus(409);
        $this->assertSame(0.0, (float) $ca->fresh()->tien_thuong);

        $this->actingAs($this->quanLy)->putJson($url, ['bonus' => 90000, 'version' => 2])
            ->assertStatus(200)
            ->assertJsonPath('data.version', 3);
    }

    public function test_approved_registration_cannot_be_rejected(): void
    {
        $ca = $this->taoCaTrong(2);
        NhuCauCa::create(['ca_mau_id' => 1, 'ngay_lam' => '2026-11-05', 'role_tag_id' => 4, 'so_luong_can' => 2]);
        LichLamViec::create(['tu_ngay' => '2026-11-02', 'den_ngay' => '2026-11-08', 'trang_thai' => 'PUBLISHED', 'phien_ban' => 1, 'tao_boi' => $this->quanLy->tai_khoan_id]);
        $daDuyet = $this->nhanCa($this->nhanViens[0], $ca)->json('data.dang_ky_ca_trong_id');
        $dangCho = $this->nhanCa($this->nhanViens[1], $ca)->json('data.dang_ky_ca_trong_id');
        $url = "/api/manager/open-shifts/{$ca->ca_trong_id}";

        $this->actingAs($this->quanLy)->postJson("{$url}/approve", ['registration_id' => $daDuyet])->assertStatus(200);

        $this->actingAs($this->quanLy)->postJson("{$url}/reject", ['registration_id' => $daDuyet])->assertStatus(422);
        $this->assertSame('APPROVED', DangKyCaTrong::find($daDuyet)->trang_thai);
        $this->assertSame(1, $ca->fresh()->so_luong_da_nhan);

        // Đăng ký đang chờ vẫn từ chối được, nhưng chỉ một lần
        $this->actingAs($this->quanLy)->postJson("{$url}/reject", ['registration_id' => $dangCho])->assertStatus(200);
        $this->assertSame('REJECTED', DangKyCaTrong::find($dangCho)->trang_thai);
        $this->actingAs($this->quanLy)->postJson("{$url}/reject", ['registration_id' => $dangCho])->assertStatus(422);
    }

    public function test_rejected_or_withdrawn_registration_cannot_be_approved(): void
    {
        $ca = $this->taoCaTrong(2);
        $biTuChoi = $this->nhanCa($this->nhanViens[0], $ca)->json('data.dang_ky_ca_trong_id');
        $tuHuy = $this->nhanCa($this->nhanViens[1], $ca)->json('data.dang_ky_ca_trong_id');
        $url = "/api/manager/open-shifts/{$ca->ca_trong_id}";

        $this->actingAs($this->quanLy)->postJson("{$url}/reject", ['registration_id' => $biTuChoi])->assertStatus(200);
        $this->actingAs($this->nhanViens[1])->postJson("/api/staff/open-shifts/{$ca->ca_trong_id}/cancel-claim")->assertStatus(200);

        foreach ([$biTuChoi, $tuHuy] as $id) {
            $this->actingAs($this->quanLy)->postJson("{$url}/approve", ['registration_id' => $id])->assertStatus(422);
            $this->assertSame('REJECTED', DangKyCaTrong::find($id)->trang_thai);
        }
        $this->assertSame(0, $ca->fresh()->so_luong_da_nhan);
        $this->assertDatabaseCount('phan_cong_cas', 0);
    }

    public function test_approve_and_cancel_increase_version(): void
    {
        $ca = $this->taoCaTrong(2);
        \App\Models\NhuCauCa::create(['ca_mau_id' => 1, 'ngay_lam' => '2026-11-05', 'role_tag_id' => 4, 'so_luong_can' => 2]);
        $dangKyId = $this->nhanCa($this->nhanViens[0], $ca)->json('data.dang_ky_ca_trong_id');
        \App\Models\LichLamViec::create(['tu_ngay' => '2026-11-02', 'den_ngay' => '2026-11-08', 'trang_thai' => 'PUBLISHED', 'phien_ban' => 1, 'tao_boi' => $this->quanLy->tai_khoan_id]);

        $this->actingAs($this->quanLy)
            ->postJson("/api/manager/open-shifts/{$ca->ca_trong_id}/approve", ['registration_id' => $dangKyId])
            ->assertStatus(200);
        $this->assertSame(3, $ca->fresh()->version);
        $this->assertSame(1, $ca->fresh()->so_luong_da_nhan);

        $this->actingAs($this->quanLy)
            ->postJson("/api/manager/open-shifts/{$ca->ca_trong_id}/cancel")
            ->assertStatus(200);
        $this->assertSame(4, $ca->fresh()->version);
    }
}
