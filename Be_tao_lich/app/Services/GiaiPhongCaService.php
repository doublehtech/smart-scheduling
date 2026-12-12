<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Giải phóng ca tương lai của nhân viên khi tài khoản bị khóa / nghỉ việc.
 *
 * Người bị khóa không đăng nhập, không chấm công được nên không thể làm các ca đã xếp.
 * Dịch vụ này:
 *  1. Gỡ nhân viên khỏi các ca CHƯA BẮT ĐẦU (các suất đó trở thành "thiếu người" để quản lý xếp lại / mở ca trực mở).
 *     Giữ nguyên: ca đã bắt đầu hoặc đã có chấm công, ca đang ở trạng thái nghỉ phép (ON_LEAVE).
 *  2. Hủy các yêu cầu đang chờ liên quan: đổi ca, đăng ký ca trực mở, đơn xin nghỉ của chính họ,
 *     lời nhờ thay ca đang gửi tới họ.
 */
class GiaiPhongCaService
{
    private const DOI_CA_DANG_CHO = [
        'PENDING', 'PENDING_PEER', 'PENDING_MANAGER', 'WAITING_PEER', 'WAITING_MANAGER',
        'CHO_DONG_NGHIEP', 'CHO_QUAN_LY_DUYET',
    ];

    public function __construct(private XinNghiService $xinNghiService)
    {
    }

    /**
     * @return array{so_ca: int, ca: array<int, array{ngay: string, ten_ca: string}>, doi_ca: int, ca_trong: int, don_nghi: int, nho_thay_ca: int}
     */
    public function giaiPhong(int $nhanVienId, string $lyDo = 'Tài khoản nhân viên đã bị khóa'): array
    {
        $now = Carbon::now();
        $today = $now->toDateString();
        $gioHienTai = $now->format('H:i:s');

        // 1. Ca chưa bắt đầu: ngày sau hôm nay, hoặc hôm nay nhưng chưa tới giờ bắt đầu
        $caTuongLai = DB::table('phan_cong_cas as pc')
            ->join('ca_maus as cm', 'cm.ca_mau_id', '=', 'pc.ca_mau_id')
            ->where('pc.nhan_vien_id', $nhanVienId)
            ->where('pc.trang_thai', '!=', 'ON_LEAVE')
            ->where(function ($q) use ($today, $gioHienTai) {
                $q->where('pc.ngay_lam', '>', $today)
                    ->orWhere(function ($q2) use ($today, $gioHienTai) {
                        $q2->where('pc.ngay_lam', $today)->where('cm.gio_bat_dau', '>', $gioHienTai);
                    });
            })
            // Không đụng tới ca đã có dữ liệu chấm công
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('cham_congs as cc')->whereColumn('cc.phan_cong_ca_id', 'pc.phan_cong_ca_id');
            })
            ->orderBy('pc.ngay_lam')
            ->orderBy('cm.gio_bat_dau')
            ->get(['pc.phan_cong_ca_id', 'pc.ngay_lam', 'cm.ten_ca']);

        $ids = $caTuongLai->pluck('phan_cong_ca_id')->all();

        [$soDoiCa, $soCaTrong] = DB::transaction(function () use ($ids, $nhanVienId, $lyDo, $now) {
            if (!empty($ids)) {
                DB::table('phan_cong_cas')->whereIn('phan_cong_ca_id', $ids)->delete();
            }

            // 2. Yêu cầu đổi ca đang chờ mà nhân viên là người gửi hoặc người được nhờ
            $soDoiCa = DB::table('yeu_cau_doi_cas')
                ->whereIn('trang_thai', self::DOI_CA_DANG_CHO)
                ->where(fn ($q) => $q->where('nguoi_gui_id', $nhanVienId)->orWhere('nguoi_nhan_id', $nhanVienId))
                ->update(['trang_thai' => 'CANCELLED', 'thoi_gian_phan_hoi' => $now, 'updated_at' => $now]);

            // 3. Đăng ký nhận ca trực mở đang chờ duyệt
            $soCaTrong = DB::table('dang_ky_ca_trongs')
                ->where('nhan_vien_id', $nhanVienId)
                ->where('trang_thai', 'PENDING')
                ->update(['trang_thai' => 'REJECTED', 'ly_do_tu_choi' => $lyDo, 'updated_at' => $now]);

            return [$soDoiCa, $soCaTrong];
        });

        // 4. Đơn xin nghỉ đang chờ của chính nhân viên (ca đã được gỡ nên đơn không còn ý nghĩa)
        $soDonNghi = 0;
        foreach (DB::table('yeu_cau_nghis')->where('nhan_vien_id', $nhanVienId)->where('trang_thai', 'PENDING')->pluck('yeu_cau_nghi_id') as $id) {
            try {
                [$ok] = $this->xinNghiService->huyDon((int) $id, $nhanVienId);
                $soDonNghi += $ok ? 1 : 0;
            } catch (\Throwable $e) {
                Log::warning("Không hủy được đơn nghỉ #{$id} khi khóa nhân viên #{$nhanVienId}: " . $e->getMessage());
            }
        }

        // 5. Lời nhờ thay ca đang gửi tới nhân viên: từ chối thay họ để quản lý chọn người khác
        $soNhoThayCa = 0;
        foreach ($this->xinNghiService->layDanhSachYeuCauThayChoNhanVien($nhanVienId) as $yc) {
            // 'id' là mã hiển thị (LV-xxx); mã số nằm ở yeu_cau_nghi_id / raw_id
            $leaveId = (int) ($yc['yeu_cau_nghi_id'] ?? $yc['raw_id'] ?? 0);
            if ($leaveId <= 0) {
                continue;
            }
            try {
                [$ok] = $this->xinNghiService->tuChoiNhanThayCa($leaveId, $nhanVienId, $lyDo);
                $soNhoThayCa += $ok ? 1 : 0;
            } catch (\Throwable $e) {
                Log::warning("Không từ chối được lời nhờ thay ca #{$leaveId} khi khóa nhân viên #{$nhanVienId}: " . $e->getMessage());
            }
        }

        return [
            'so_ca'       => count($ids),
            'ca'          => $caTuongLai->map(fn ($c) => ['ngay' => $c->ngay_lam, 'ten_ca' => $c->ten_ca])->values()->all(),
            'doi_ca'      => $soDoiCa,
            'ca_trong'    => $soCaTrong,
            'don_nghi'    => $soDonNghi,
            'nho_thay_ca' => $soNhoThayCa,
        ];
    }

    /** Câu thông báo ngắn cho quản lý */
    public static function moTa(array $kq): string
    {
        if (($kq['so_ca'] ?? 0) === 0 && !array_sum(array_intersect_key($kq, array_flip(['doi_ca', 'ca_trong', 'don_nghi', 'nho_thay_ca'])))) {
            return 'Nhân viên không còn ca làm việc nào sắp tới.';
        }
        $cau = "Đã gỡ nhân viên khỏi {$kq['so_ca']} ca sắp tới; các suất này hiện thiếu người, hãy xếp người khác hoặc mở ca trực mở.";
        $khac = array_filter([
            $kq['doi_ca'] ? "{$kq['doi_ca']} yêu cầu đổi ca" : null,
            $kq['ca_trong'] ? "{$kq['ca_trong']} đăng ký ca trực mở" : null,
            $kq['don_nghi'] ? "{$kq['don_nghi']} đơn xin nghỉ" : null,
            $kq['nho_thay_ca'] ? "{$kq['nho_thay_ca']} lời nhờ thay ca" : null,
        ]);
        if ($khac) {
            $cau .= ' Đã hủy ' . implode(', ', $khac) . ' đang chờ.';
        }
        return $cau;
    }
}
