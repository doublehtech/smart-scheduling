<?php

namespace App\Http\Controllers;

use App\Models\ChamCong;
use App\Models\GiaiTrinhChamCong;
use App\Models\NhanVien;
use App\Models\PhanCongCa;
use App\Services\BangLuongService;
use App\Services\ChamCongService;
use App\Services\ThongBaoService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Giải trình chấm công: Nhân viên gửi / hủy, Quản lý duyệt / từ chối.
 * Khi duyệt, hệ thống áp dụng giờ vào/ra qua cơ chế điều chỉnh chấm công (có nhật ký kiểm toán).
 */
class GiaiTrinhChamCongController extends Controller
{
    private function nhanVienHienTai(Request $request): ?NhanVien
    {
        $u = $request->user();
        return $u ? NhanVien::where('tai_khoan_id', $u->tai_khoan_id)->first() : null;
    }

    private function format(GiaiTrinhChamCong $g): array
    {
        $pc = $g->phanCongCa;
        $cm = $pc?->caMau;
        $nv = $g->nhanVien;
        $start = $cm ? substr($cm->gio_bat_dau, 0, 5) : '';
        $end = $cm ? substr($cm->gio_ket_thuc, 0, 5) : '';
        return [
            'id'              => $g->giai_trinh_id,
            'attendanceId'    => $g->phan_cong_ca_id,
            'shiftId'         => $g->phan_cong_ca_id,
            'phan_cong_ca_id' => $g->phan_cong_ca_id,
            'employeeId'      => $nv ? 'NV' . str_pad($nv->nhan_vien_id, 3, '0', STR_PAD_LEFT) : null,
            'employeeName'    => $nv?->ho_ten,
            'date'            => $pc ? Carbon::parse($pc->ngay_lam)->format('d/m/Y') : null,
            'iso'             => $pc ? Carbon::parse($pc->ngay_lam)->format('Y-m-d') : null,
            'shiftName'       => $cm?->ten_ca,
            'scheduled'       => $start . ' - ' . $end,
            'issueType'       => $g->loai,
            'proposedIn'      => $g->gio_vao_de_xuat,
            'proposedOut'     => $g->gio_ra_de_xuat,
            'reason'          => $g->ly_do,
            'status'          => strtolower($g->trang_thai),
            'rejectReason'    => $g->ly_do_tu_choi,
            'managerNote'     => $g->ghi_chu_quan_ly,
            'createdAt'       => $g->created_at?->toIso8601String(),
            'reviewedAt'      => $g->thoi_gian_duyet ? Carbon::parse($g->thoi_gian_duyet)->toIso8601String() : null,
            'source'          => 'explanation',
        ];
    }

    /** GET /api/attendance/explanations (nhân viên: của tôi) */
    public function mine(Request $request)
    {
        $nv = $this->nhanVienHienTai($request);
        if (!$nv) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy hồ sơ nhân viên.'], 404);
        }
        $list = GiaiTrinhChamCong::with(['phanCongCa.caMau', 'nhanVien'])->where('nhan_vien_id', $nv->nhan_vien_id)->orderByDesc('giai_trinh_id')->get();
        return response()->json(['status' => true, 'data' => $list->map(fn($g) => $this->format($g))->values()]);
    }

    /** POST /api/attendance/explanations */
    public function store(Request $request)
    {
        $nv = $this->nhanVienHienTai($request);
        if (!$nv) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy hồ sơ nhân viên.'], 404);
        }
        $pcId = (int)preg_replace('/\D/', '', (string)($request->input('shift_id') ?? $request->input('shiftId') ?? $request->input('phan_cong_ca_id')));
        $reason = trim((string)($request->input('reason') ?? ''));
        if (!$pcId) {
            return response()->json(['status' => false, 'message' => 'Vui lòng chọn ca cần giải trình.'], 422);
        }
        if ($reason === '') {
            return response()->json(['status' => false, 'message' => 'Vui lòng nhập lý do giải trình.'], 422);
        }
        if (mb_strlen($reason) > 200) {
            return response()->json(['status' => false, 'message' => 'Lý do giải trình không được vượt quá 200 ký tự.'], 422);
        }
        $in = $request->input('proposed_in') ?? $request->input('proposedIn');
        $out = $request->input('proposed_out') ?? $request->input('proposedOut');
        foreach ([$in, $out] as $t) {
            if ($t !== null && $t !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$t)) {
                return response()->json(['status' => false, 'message' => 'Giờ đề xuất không hợp lệ (định dạng HH:mm).'], 422);
            }
        }
        if ($in && $out && $out <= $in) {
            return response()->json(['status' => false, 'message' => 'Giờ ra đề xuất phải sau giờ vào.'], 422);
        }

        $pc = PhanCongCa::with('caMau')->find($pcId);
        if (!$pc || (int)$pc->nhan_vien_id !== (int)$nv->nhan_vien_id) {
            return response()->json(['status' => false, 'message' => 'Ca làm việc này không thuộc phân công của bạn.'], 403);
        }
        $start = Carbon::parse($pc->ngay_lam . ' ' . ($pc->caMau->gio_bat_dau ?? '00:00:00'));
        if ($start->gt(Carbon::now())) {
            return response()->json(['status' => false, 'message' => 'Ca làm việc chưa diễn ra, không thể giải trình.'], 422);
        }
        if (BangLuongService::ngayThuocKyDaChot($pc->ngay_lam)) {
            return response()->json(['status' => false, 'message' => 'Ca thuộc kỳ lương đã chốt, không thể giải trình.'], 422);
        }
        if (GiaiTrinhChamCong::where('phan_cong_ca_id', $pcId)->where('trang_thai', 'PENDING')->exists()) {
            return response()->json(['status' => false, 'message' => 'Ca này đã có đơn giải trình đang chờ duyệt.'], 422);
        }
        $cc = ChamCong::where('phan_cong_ca_id', $pcId)->first();
        if ($cc && $cc->gian_lan) {
            return response()->json(['status' => false, 'message' => 'Ca này đã bị Quản lý xác định check-in không hợp lệ (tính là vắng), không thể gửi giải trình. Vui lòng liên hệ trực tiếp Quản lý.'], 422);
        }
        $loai = ($cc && $cc->gio_vao) ? 'missing_checkout' : 'missing_checkin';

        $g = GiaiTrinhChamCong::create([
            'phan_cong_ca_id' => $pcId, 'nhan_vien_id' => $nv->nhan_vien_id, 'loai' => $loai,
            'gio_vao_de_xuat' => $in ?: null, 'gio_ra_de_xuat' => $out ?: null, 'ly_do' => $reason, 'trang_thai' => 'PENDING',
        ]);
        ThongBaoService::guiChoQuanLy(
            'Có giải trình chấm công mới',
            "{$nv->ho_ten} gửi giải trình chấm công ca ngày " . Carbon::parse($pc->ngay_lam)->format('d/m/Y') . '.',
            'attendance',
            '/manager/attendance'
        );
        return response()->json(['status' => true, 'message' => 'Đã gửi giải trình chấm công. Đang chờ Quản lý duyệt.', 'data' => $this->format($g->load(['phanCongCa.caMau', 'nhanVien']))], 201);
    }

    /** POST /api/attendance/explanations/{id}/cancel */
    public function cancel(Request $request, $id)
    {
        $nv = $this->nhanVienHienTai($request);
        $g = GiaiTrinhChamCong::find((int)$id);
        if (!$g) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy đơn giải trình.'], 404);
        }
        if (!$nv || (int)$g->nhan_vien_id !== (int)$nv->nhan_vien_id) {
            return response()->json(['status' => false, 'message' => 'Bạn không có quyền thao tác trên đơn giải trình của nhân viên khác.'], 403);
        }
        if ($g->trang_thai !== 'PENDING') {
            return response()->json(['status' => false, 'message' => 'Chỉ có thể hủy đơn giải trình đang chờ duyệt.'], 422);
        }
        $g->update(['trang_thai' => 'CANCELLED']);
        return response()->json(['status' => true, 'message' => 'Đã hủy đơn giải trình.']);
    }

    /** GET /api/manager/attendance/explanations?status= */
    public function index(Request $request)
    {
        $q = GiaiTrinhChamCong::with(['phanCongCa.caMau', 'nhanVien'])->orderByDesc('giai_trinh_id');
        $s = $request->query('status');
        if ($s && $s !== 'all') {
            $q->where('trang_thai', strtoupper($s));
        }
        return response()->json(['status' => true, 'data' => $q->get()->map(fn($g) => $this->format($g))->values()]);
    }

    /** POST /api/manager/attendance/explanations/{id}/approve  {in_time, out_time, note} */
    public function approve(Request $request, $id, ChamCongService $svc)
    {
        $g = GiaiTrinhChamCong::with(['phanCongCa.caMau', 'nhanVien'])->find((int)$id);
        if (!$g) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy đơn giải trình.'], 404);
        }
        if ($g->trang_thai !== 'PENDING') {
            return response()->json(['status' => false, 'message' => 'Đơn giải trình này đã được xử lý.'], 422);
        }
        $in = $request->input('in_time') ?? $request->input('inTime') ?? $g->gio_vao_de_xuat;
        $out = $request->input('out_time') ?? $request->input('outTime') ?? $g->gio_ra_de_xuat;
        $note = trim((string)($request->input('note') ?? $g->ly_do));
        $res = $svc->dieuChinhChamCong($request->user(), $g->phan_cong_ca_id, [
            'check_in' => $in, 'check_out' => $out, 'reason' => 'Duyệt giải trình: ' . $note,
        ]);
        if (!$res['ok']) {
            return response()->json(['status' => false, 'message' => $res['message']], $res['status']);
        }
        $g->update([
            'trang_thai' => 'APPROVED', 'ghi_chu_quan_ly' => $note, 'nguoi_duyet_id' => $request->user()->tai_khoan_id,
            'thoi_gian_duyet' => Carbon::now(), 'gio_vao_de_xuat' => $in, 'gio_ra_de_xuat' => $out,
        ]);
        ThongBaoService::guiChoNhanVien([$g->nhan_vien_id], 'Giải trình chấm công đã được duyệt',
            'Quản lý đã duyệt giải trình chấm công ca ngày ' . Carbon::parse($g->phanCongCa->ngay_lam)->format('d/m/Y') . '.', 'attendance', '/employees/attendance');
        return response()->json(['status' => true, 'message' => 'Đã duyệt giải trình và áp dụng giờ chấm công mới.', 'data' => $this->format($g->fresh(['phanCongCa.caMau', 'nhanVien']))]);
    }

    /** POST /api/manager/attendance/explanations/{id}/reject  {reason} */
    public function reject(Request $request, $id)
    {
        $g = GiaiTrinhChamCong::with(['phanCongCa.caMau', 'nhanVien'])->find((int)$id);
        if (!$g) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy đơn giải trình.'], 404);
        }
        if ($g->trang_thai !== 'PENDING') {
            return response()->json(['status' => false, 'message' => 'Đơn giải trình này đã được xử lý.'], 422);
        }
        $reason = trim((string)($request->input('reason') ?? ''));
        if ($reason === '') {
            return response()->json(['status' => false, 'message' => 'Vui lòng nhập lý do từ chối giải trình.'], 422);
        }
        $g->update(['trang_thai' => 'REJECTED', 'ly_do_tu_choi' => $reason, 'nguoi_duyet_id' => $request->user()->tai_khoan_id, 'thoi_gian_duyet' => Carbon::now()]);
        ThongBaoService::guiChoNhanVien([$g->nhan_vien_id], 'Giải trình chấm công bị từ chối',
            'Quản lý đã từ chối giải trình chấm công ca ngày ' . Carbon::parse($g->phanCongCa->ngay_lam)->format('d/m/Y') . ". Lý do: {$reason}", 'attendance', '/employees/attendance');
        return response()->json(['status' => true, 'message' => 'Đã từ chối đơn giải trình.']);
    }
}
