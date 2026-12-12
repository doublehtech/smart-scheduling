<?php

namespace App\Services;

use Carbon\Carbon;
use App\Models\YeuCauNghi;
use App\Models\PhanCongCa;
use App\Models\NhanVien;
use App\Models\TuanDangKy;
use App\Models\DangKyCaKhaDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class XinNghiService
{
    protected AiReplacementService $aiService;

    public function __construct(AiReplacementService $aiService)
    {
        $this->aiService = $aiService;
    }

    /**
     * Parse nội dung lý do và metadata lưu kèm trong cột ly_do
     */
    public function parseLyDo(?string $rawLyDo): array
    {
        $default = [
            'reason'                   => '',
            'note'                     => '',
            'shift_id'                 => null,
            'leave_type'               => 'unpaid',
            'is_urgent'                => false,
            'manager_note'             => '',
            'reject_reason'            => '',
            'replacement_id'           => null,
            'replacement_name'         => null,
            'replacement_role'         => null,
            'replacement_assigned_at'          => null,
            'replacement_requested_at'         => null,
            'replacement_status'               => null,
            'replacement_rejected_at'          => null,
            'replacement_reject_reason'         => null,
            'declined_ids'                     => [],
            'replacement_email_sent_at'        => null,
            'replacement_email_to'             => null,
            'replacement_confirm_email_sent_at'=> null,
            'replacement_reject_email_sent_at' => null,
            'open_shift_created'               => false,
        ];

        if (empty($rawLyDo)) {
            return $default;
        }

        if (str_contains($rawLyDo, "\n---\n")) {
            $parts = explode("\n---\n", $rawLyDo, 2);
            $reason = trim($parts[0]);
            $meta = json_decode($parts[1], true) ?: [];

            return array_merge($default, $meta, ['reason' => $reason]);
        }

        // Kiểm tra xem toàn bộ có phải chuỗi JSON hay không
        $decoded = json_decode($rawLyDo, true);
        if (is_array($decoded) && isset($decoded['reason'])) {
            return array_merge($default, $decoded);
        }

        // Chuỗi thuần túy (ví dụ dữ liệu mẫu ban đầu)
        return array_merge($default, ['reason' => $rawLyDo]);
    }

    /**
     * Đóng gói lý do và metadata thành chuỗi lưu DB
     */
    public function packLyDo(string $reason, array $meta = []): string
    {
        $cleanReason = trim($reason);
        return $cleanReason . "\n---\n" . json_encode($meta, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Xác định ca làm có thuộc diện gấp (< 12 giờ tính từ hiện tại) hay không
     */
    public function isUrgentShift(PhanCongCa $ca): bool
    {
        $startTime = $ca->caMau ? $ca->caMau->gio_bat_dau : '00:00:00';
        $shiftStart = Carbon::parse($ca->ngay_lam . ' ' . $startTime);
        $now = Carbon::now();

        // Nếu ca còn cách dưới 12 tiếng
        $diffHours = $now->floatDiffInHours($shiftStart, false);
        return $diffHours >= 0 && $diffHours < 12;
    }

    /** Ca làm việc đã bắt đầu (hoặc đã kết thúc) tính đến hiện tại */
    public function caDaBatDau(?PhanCongCa $ca): bool
    {
        if (!$ca) {
            return false;
        }
        $ca->loadMissing('caMau');
        $gio = $ca->caMau ? $ca->caMau->gio_bat_dau : '00:00:00';
        $ngay = is_string($ca->ngay_lam) ? substr($ca->ngay_lam, 0, 10) : Carbon::parse($ca->ngay_lam)->format('Y-m-d');
        return Carbon::parse($ngay . ' ' . $gio)->isPast();
    }

    /**
     * Tự chuyển các đơn xin nghỉ còn chờ duyệt sang EXPIRED khi ca đã bắt đầu mà chưa được xử lý.
     * Đồng thời hủy lời mời thay ca còn treo. Trả về số đơn đã xử lý.
     */
    public function tuDongHetHanDon(): int
    {
        $now = Carbon::now();
        $dem = 0;

        $dons = YeuCauNghi::with('nhanVien')
            ->whereIn('trang_thai', ['PENDING', 'CHO_DUYET', 'APPROVED', 'DA_DUYET'])
            ->get();

        foreach ($dons as $don) {
            $parsed = $this->parseLyDo($don->ly_do);
            $choDuyet = in_array(strtoupper((string) $don->trang_thai), ['PENDING', 'CHO_DUYET'], true);
            $loiMoiTreo = in_array($parsed['replacement_status'] ?? '', ['pending', 'accepted'], true);

            // Đơn đã duyệt chỉ cần dọn lời mời thay ca còn treo
            if (!$choDuyet && !$loiMoiTreo) {
                continue;
            }

            $shift = null;
            if (!empty($parsed['shift_id'])) {
                $shift = PhanCongCa::with('caMau')->find($parsed['shift_id']);
            }
            if (!$shift && $don->tu_ngay) {
                $shift = PhanCongCa::with('caMau')
                    ->where('nhan_vien_id', $don->nhan_vien_id)
                    ->where('ngay_lam', $don->tu_ngay)
                    ->first();
            }

            $daQua = $shift
                ? $this->caDaBatDau($shift)
                : ($don->tu_ngay && Carbon::parse($don->tu_ngay)->endOfDay()->lt($now));
            if (!$daQua) {
                continue;
            }

            $ngayStr = $don->tu_ngay ? Carbon::parse($don->tu_ngay)->format('d/m/Y') : '';
            $replacementId = (int) ($parsed['replacement_id'] ?? 0);

            if ($loiMoiTreo) {
                $parsed['replacement_status'] = 'cancelled';
            }
            if ($choDuyet) {
                $parsed['manager_note'] = 'Đơn tự hết hạn vì ca làm việc đã bắt đầu mà chưa được duyệt.';
                $don->trang_thai = 'EXPIRED';
            }
            $don->ly_do = $this->packLyDo($parsed['reason'], $parsed);
            $don->save();
            $dem++;

            // Quá hạn hơn 1 ngày (dọn dữ liệu cũ): không gửi thông báo để tránh làm phiền
            $moc = $shift ? Carbon::parse(substr((string) $shift->ngay_lam, 0, 10))->endOfDay() : Carbon::parse($don->tu_ngay)->endOfDay();
            if ($moc->lt($now->copy()->subDay())) {
                continue;
            }

            if ($choDuyet) {
                ThongBaoService::guiChoNhanVien(
                    [$don->nhan_vien_id],
                    'Đơn xin nghỉ đã hết hạn',
                    "Đơn xin nghỉ ngày {$ngayStr} chưa được duyệt trước giờ bắt đầu ca nên đã tự hết hạn. Vui lòng liên hệ quản lý nếu cần.",
                    'leave',
                    '/employees/leave'
                );
                ThongBaoService::guiChoQuanLy(
                    'Đơn xin nghỉ đã hết hạn',
                    "Đơn xin nghỉ ngày {$ngayStr} của " . ($don->nhanVien->ho_ten ?? 'nhân viên') . ' chưa được xử lý và đã tự hết hạn.',
                    'leave',
                    '/manager/leave'
                );
            }
            if ($loiMoiTreo && $replacementId) {
                ThongBaoService::guiChoNhanVien(
                    [$replacementId],
                    'Đề nghị nhận thay ca đã hết hiệu lực',
                    "Đề nghị nhận thay ca ngày {$ngayStr} đã hết hiệu lực vì ca làm việc đã bắt đầu.",
                    'leave',
                    '/employees/leave'
                );
            }
        }

        return $dem;
    }

    /**
     * Kiểm tra tính hợp lệ của ca làm và điều kiện gửi đơn xin nghỉ
     */
    public function kiemTraDieuKienXinNghi(PhanCongCa $ca, NhanVien $nhanVien): array
    {
        // 1. Kiểm tra ca có thuộc về nhân viên này không
        if ($ca->nhan_vien_id != $nhanVien->nhan_vien_id) {
            return [false, 'Ca làm việc này không thuộc phân công của bạn.'];
        }

        // 1b. Chỉ ca thuộc lịch CHÍNH THỨC (đã xác nhận / công bố) mới được xin nghỉ, khớp với danh sách ca trên giao diện
        if ($ca->lich_id) {
            $trangThaiLich = strtoupper((string) optional($ca->lichLamViec ?? \App\Models\LichLamViec::find($ca->lich_id))->trang_thai);
            if (!in_array($trangThaiLich, ['CONFIRMED', 'PUBLISHED', 'DA_XAC_NHAN', 'APPROVED'], true)) {
                return [false, 'Ca làm việc này thuộc lịch chưa được công bố chính thức nên chưa thể xin nghỉ.'];
            }
        }

        // 2. Kiểm tra ca đã diễn ra hay chưa
        $startTime = $ca->caMau ? $ca->caMau->gio_bat_dau : '00:00:00';
        $shiftStart = Carbon::parse($ca->ngay_lam . ' ' . $startTime);
        if ($shiftStart->isPast()) {
            return [false, "Ca làm việc ngày {$ca->ngay_lam} ({$startTime}) đã hoặc đang diễn ra, không thể gửi đơn xin nghỉ."];
        }

        // 3. Kiểm tra đơn trùng cho ca này (đang chờ duyệt hoặc đã duyệt)
        $existing = YeuCauNghi::where('nhan_vien_id', $nhanVien->nhan_vien_id)
            ->whereIn('trang_thai', ['PENDING', 'APPROVED', 'DA_DUYET'])
            ->where('tu_ngay', '<=', $ca->ngay_lam)
            ->where('den_ngay', '>=', $ca->ngay_lam)
            ->get();

        foreach ($existing as $req) {
            $parsed = $this->parseLyDo($req->ly_do);
            if ($parsed['shift_id'] && $parsed['shift_id'] == $ca->phan_cong_ca_id) {
                return [false, "Ca làm việc này đã có đơn xin nghỉ (Mã: {$req->ma_yeu_cau}) đang chờ xử lý hoặc đã duyệt."];
            }
            if (!$parsed['shift_id']) {
                return [false, "Ngày {$ca->ngay_lam} đã có đơn xin nghỉ của bạn đang chờ xử lý hoặc đã duyệt."];
            }
        }

        return [true, null];
    }

    /**
     * Quản lý: các ca CHÍNH THỨC chưa bắt đầu của một nhân viên trong một ngày (để chọn khi tạo đơn xin nghỉ hộ).
     * Ngày không có ca thì trả về mảng rỗng.
     */
    public function layCaNhanVienTheoNgay(int $nhanVienId, string $ngay): array
    {
        $dsCa = PhanCongCa::with(['caMau', 'lichLamViec'])
            ->where('nhan_vien_id', $nhanVienId)
            ->whereDate('ngay_lam', $ngay)
            ->where('trang_thai', '!=', 'CANCELLED')
            ->get();

        $ketQua = [];
        foreach ($dsCa as $pc) {
            $cm = $pc->caMau;
            if (!$cm) {
                continue;
            }
            // Chỉ ca thuộc lịch chính thức (hoặc không gắn lịch)
            if ($pc->lich_id) {
                $tt = strtoupper((string) optional($pc->lichLamViec)->trang_thai);
                if (!in_array($tt, ['CONFIRMED', 'PUBLISHED', 'DA_XAC_NHAN', 'APPROVED'], true)) {
                    continue;
                }
            }
            // Ca đã bắt đầu thì không thể xin nghỉ
            $batDau = Carbon::parse(substr((string) $pc->ngay_lam, 0, 10) . ' ' . $cm->gio_bat_dau);
            if ($batDau->isPast()) {
                continue;
            }

            [$hopLe, $lyDo] = $this->kiemTraDieuKienXinNghi($pc, $pc->nhanVien ?? NhanVien::find($nhanVienId));
            $ketQua[] = [
                'id'              => $pc->phan_cong_ca_id,
                'phan_cong_ca_id' => $pc->phan_cong_ca_id,
                'date'            => substr((string) $pc->ngay_lam, 0, 10),
                'shiftName'       => $cm->ten_ca,
                'startTime'       => substr($cm->gio_bat_dau, 0, 5),
                'endTime'         => substr($cm->gio_ket_thuc, 0, 5),
                'eligible'        => $hopLe,
                'reason'          => $hopLe ? null : $lyDo,
            ];
        }
        usort($ketQua, fn ($a, $b) => strcmp($a['startTime'], $b['startTime']));
        return $ketQua;
    }

    /**
     * Tạo đơn xin nghỉ mới cho Staff
     */
    public function taoDon(
        NhanVien $nhanVien,
        int $phanCongCaId,
        string $reason,
        ?string $note = null,
        string $leaveType = 'unpaid'
    ): array {
        $ca = PhanCongCa::with(['caMau'])->find($phanCongCaId);
        if (!$ca) {
            return [false, 'Không tìm thấy ca làm việc cần xin nghỉ.', null];
        }

        [$valid, $errMsg] = $this->kiemTraDieuKienXinNghi($ca, $nhanVien);
        if (!$valid) {
            return [false, $errMsg, null];
        }

        $isUrgent = $this->isUrgentShift($ca);
        $meta = [
            'shift_id'   => $ca->phan_cong_ca_id,
            'note'       => trim((string)$note),
            'leave_type' => $leaveType,
            'is_urgent'  => $isUrgent,
        ];
        $packedLyDo = $this->packLyDo($reason, $meta);

        $donNghi = YeuCauNghi::create([
            'nhan_vien_id'    => $nhanVien->nhan_vien_id,
            'tu_ngay'         => $ca->ngay_lam,
            'den_ngay'        => $ca->ngay_lam,
            'ly_do'           => $packedLyDo,
            'trang_thai'      => 'PENDING',
            'nguoi_duyet_id'  => null,
            'thoi_gian_duyet' => null,
        ]);

        $formatted = $this->formatLeaveRequest($donNghi, $ca);

        return [true, 'Đã gửi đơn xin nghỉ thành công. Trạng thái: Chờ duyệt.', $formatted];
    }

    /**
     * Hủy đơn xin nghỉ (Chỉ cho phép khi đang PENDING)
     */
    public function huyDon(int $yeuCauNghiId, int $nhanVienId): array
    {
        $donNghi = YeuCauNghi::find($yeuCauNghiId);
        if (!$donNghi) {
            return [false, 'Không tìm thấy đơn xin nghỉ.', null, 404];
        }

        // Kiểm tra quyền sở hữu
        if ($donNghi->nhan_vien_id != $nhanVienId) {
            return [false, 'Bạn không có quyền thao tác trên đơn xin nghỉ của nhân viên khác.', null, 403];
        }

        // Kiểm tra trạng thái có được phép hủy không
        $statusUpper = strtoupper((string)$donNghi->trang_thai);
        if ($statusUpper !== 'PENDING') {
            if (in_array($statusUpper, ['APPROVED', 'DA_DUYET'])) {
                return [false, 'Không thể hủy đơn đã được Quản lý phê duyệt.', null, 422];
            }
            if (in_array($statusUpper, ['REJECTED', 'TU_CHOI'])) {
                return [false, 'Không thể hủy đơn đã bị từ chối.', null, 422];
            }
            if (in_array($statusUpper, ['CANCELLED', 'DA_HUY'])) {
                return [false, 'Đơn này đã được hủy trước đó.', null, 422];
            }
            return [false, "Đơn ở trạng thái {$donNghi->trang_thai} không thể hủy.", null, 422];
        }

        // Cập nhật trạng thái thành CANCELLED
        $donNghi->trang_thai = 'CANCELLED';
        $donNghi->save();

        $formatted = $this->formatLeaveRequest($donNghi);

        return [true, 'Đã hủy đơn xin nghỉ phép thành công.', $formatted, 200];
    }

    // =========================================================================
    // PHẦN NGHIỆP VỤ DÀNH CHO QUẢN LÝ (MANAGER)
    // =========================================================================

    /**
     * 1. Lấy danh sách tất cả đơn xin nghỉ cho Quản lý (Giai đoạn 1)
     */
    public function layDanhSachDonQuanLy(?string $status = null, ?string $role = null, ?string $search = null): array
    {
        $query = YeuCauNghi::with(['nhanVien.roleTag', 'nhanVien.taiKhoan'])
            ->orderBy('yeu_cau_nghi_id', 'desc');

        if ($status && $status !== 'all') {
            $statusUpper = strtoupper($status);
            if ($statusUpper === 'PENDING') {
                $query->whereIn('trang_thai', ['PENDING', 'CHO_DUYET']);
            } elseif ($statusUpper === 'APPROVED') {
                $query->whereIn('trang_thai', ['APPROVED', 'DA_DUYET']);
            } elseif ($statusUpper === 'REJECTED') {
                $query->whereIn('trang_thai', ['REJECTED', 'TU_CHOI']);
            } elseif ($statusUpper === 'CANCELLED') {
                $query->whereIn('trang_thai', ['CANCELLED', 'DA_HUY']);
            } elseif ($statusUpper === 'EXPIRED') {
                $query->whereIn('trang_thai', ['EXPIRED', 'HET_HAN']);
            }
        }

        $items = $query->get();

        // Tối ưu Batch Preload: Gom toàn bộ shift_id và employee/date để load 1 lần, triệt tiêu N+1 query
        $shiftIds = [];
        $employeeDates = [];
        foreach ($items as $item) {
            $parsed = $this->parseLyDo($item->ly_do);
            if (!empty($parsed['shift_id'])) {
                $shiftIds[] = (int)$parsed['shift_id'];
            } elseif ($item->tu_ngay) {
                $employeeDates[] = [
                    'nhan_vien_id' => $item->nhan_vien_id,
                    'ngay_lam'     => $item->tu_ngay,
                ];
            }
        }

        $preloadedShiftsById = [];
        if (!empty($shiftIds)) {
            $preloadedShiftsById = PhanCongCa::with('caMau')
                ->whereIn('phan_cong_ca_id', array_unique($shiftIds))
                ->get()
                ->keyBy('phan_cong_ca_id');
        }

        $preloadedShiftsByEmpDate = [];
        if (!empty($employeeDates)) {
            $empIds = array_unique(array_column($employeeDates, 'nhan_vien_id'));
            $dates = array_unique(array_column($employeeDates, 'ngay_lam'));
            $fallbackShifts = PhanCongCa::with('caMau')
                ->whereIn('nhan_vien_id', $empIds)
                ->whereIn('ngay_lam', $dates)
                ->get();
            foreach ($fallbackShifts as $s) {
                $preloadedShiftsByEmpDate[$s->nhan_vien_id . '_' . $s->ngay_lam] = $s;
            }
        }

        $formatted = $items->map(function ($item) use ($preloadedShiftsById, $preloadedShiftsByEmpDate) {
            $parsed = $this->parseLyDo($item->ly_do);
            $shift = null;
            if (!empty($parsed['shift_id']) && isset($preloadedShiftsById[$parsed['shift_id']])) {
                $shift = $preloadedShiftsById[$parsed['shift_id']];
            } elseif ($item->tu_ngay && isset($preloadedShiftsByEmpDate[$item->nhan_vien_id . '_' . $item->tu_ngay])) {
                $shift = $preloadedShiftsByEmpDate[$item->nhan_vien_id . '_' . $item->tu_ngay];
            }
            return $this->formatLeaveRequest($item, $shift);
        });

        // Lọc phụ trợ theo vai trò và từ khóa nếu có
        if ($role && $role !== 'all') {
            $formatted = $formatted->filter(fn($r) => ($r['roleTag'] ?? '') === $role)->values();
        }

        if (!empty($search)) {
            $q = mb_strtolower(trim($search));
            $formatted = $formatted->filter(function ($r) use ($q) {
                return str_contains(mb_strtolower($r['employeeName'] ?? ''), $q) ||
                       str_contains(mb_strtolower($r['id'] ?? ''), $q) ||
                       str_contains(mb_strtolower($r['employeeId'] ?? ''), $q) ||
                       str_contains(mb_strtolower($r['reason'] ?? ''), $q);
            })->values();
        }

        return $formatted->toArray();
    }

    /**
     * 2. Lấy chi tiết một đơn xin nghỉ cho Quản lý (Giai đoạn 2)
     */
    public function layChiTietDonQuanLy(int $id): ?array
    {
        $donNghi = YeuCauNghi::with(['nhanVien.roleTag', 'nhanVien.taiKhoan'])->find($id);
        if (!$donNghi) {
            return null;
        }

        return $this->formatLeaveRequest($donNghi);
    }

    /**
     * 3.1. Quản lý phê duyệt đơn xin nghỉ (Giai đoạn 3)
     */
    public function duyetDon(int $id, ?int $managerUserId = null, ?string $note = null): array
    {
        $donNghi = YeuCauNghi::with(['nhanVien.roleTag'])->find($id);
        if (!$donNghi) {
            return [false, 'Không tìm thấy đơn xin nghỉ.', null, 404];
        }

        $statusUpper = strtoupper((string)$donNghi->trang_thai);
        if ($statusUpper === 'EXPIRED') {
            return [false, 'Đơn xin nghỉ đã hết hạn do ca làm việc đã bắt đầu mà chưa được xử lý, không thể duyệt.', null, 422];
        }
        if ($statusUpper !== 'PENDING') {
            return [false, "Không thể duyệt đơn đang ở trạng thái {$donNghi->trang_thai}.", null, 422];
        }
        if (BangLuongService::ngayThuocKyDaChot($donNghi->tu_ngay)) {
            return [false, 'Ca làm việc thuộc kỳ lương đã chốt, không thể duyệt đơn (vẫn có thể từ chối).', null, 422];
        }

        $parsed = $this->parseLyDo($donNghi->ly_do);
        $parsed['manager_note'] = $note ?: 'Quản lý đã phê duyệt đơn xin nghỉ.';

        $shift = null;
        if (!empty($parsed['shift_id'])) {
            $shift = PhanCongCa::with(['caMau'])->find($parsed['shift_id']);
        }
        if (!$shift && $donNghi->tu_ngay) {
            $shift = PhanCongCa::with(['caMau'])
                ->where('nhan_vien_id', $donNghi->nhan_vien_id)
                ->where('ngay_lam', $donNghi->tu_ngay)
                ->first();
        }

        if ($shift && $this->caDaBatDau($shift)) {
            return [false, 'Ca làm việc đã bắt đầu hoặc đã kết thúc, không thể duyệt đơn. Đơn sẽ tự chuyển sang "Hết hạn".', null, 422];
        }

        DB::beginTransaction();
        try {
            // Nếu đã có nhân viên nhận thay ca đồng ý trước đó (replacement_status === 'accepted')
            // thì khi Quản lý phê duyệt đơn, hệ thống chính thức chuyển giao ca trong Database Transaction
            if (($parsed['replacement_status'] ?? '') === 'accepted' && !empty($parsed['replacement_id']) && $shift) {
                $replacementId = (int)$parsed['replacement_id'];
                $hasConflict = PhanCongCa::where('nhan_vien_id', $replacementId)
                    ->where('ngay_lam', $shift->ngay_lam)
                    ->where('phan_cong_ca_id', '!=', $shift->phan_cong_ca_id)
                    ->exists();

                if (!$hasConflict) {
                    $shift->nhan_vien_id = $replacementId;
                    $shift->trang_thai = 'CONFIRMED';
                    $shift->save();

                    $nowStr = Carbon::now()->format('Y-m-d H:i:s');
                    $parsed['replacement_assigned_at'] = $nowStr;
                    $parsed['replacement_status'] = 'confirmed';
                }
            }

            // Gỡ nhân viên xin nghỉ khỏi ca (ca trở thành thiếu người cho tới khi có người thay)
            if ($shift && ($parsed['replacement_status'] ?? '') !== 'confirmed'
                && in_array(strtoupper((string)$shift->trang_thai), ['ASSIGNED', 'CONFIRMED'], true)
                && (int)$shift->nhan_vien_id === (int)$donNghi->nhan_vien_id) {
                $shift->trang_thai = 'ON_LEAVE';
                $shift->save();
            }

            $donNghi->trang_thai = 'APPROVED';
            $donNghi->nguoi_duyet_id = $managerUserId;
            $donNghi->thoi_gian_duyet = Carbon::now();
            $donNghi->ly_do = $this->packLyDo($parsed['reason'], $parsed);
            $donNghi->save();

            DB::commit();

            $formatted = $this->formatLeaveRequest($donNghi, $shift);
            return [true, 'Đã phê duyệt đơn xin nghỉ thành công.', $formatted, 200];
        } catch (\Throwable $e) {
            DB::rollBack();
            return [false, 'Lỗi khi phê duyệt đơn: ' . $e->getMessage(), null, 500];
        }
    }

    /**
     * 3.2. Quản lý từ chối đơn xin nghỉ (Giai đoạn 3)
     */
    public function tuChoiDon(int $id, ?int $managerUserId = null, string $reason = ''): array
    {
        $donNghi = YeuCauNghi::with(['nhanVien.roleTag'])->find($id);
        if (!$donNghi) {
            return [false, 'Không tìm thấy đơn xin nghỉ.', null, 404];
        }

        $statusUpper = strtoupper((string)$donNghi->trang_thai);
        if ($statusUpper !== 'PENDING') {
            return [false, "Không thể từ chối đơn đang ở trạng thái {$donNghi->trang_thai}.", null, 422];
        }

        $parsed = $this->parseLyDo($donNghi->ly_do);
        $parsed['reject_reason'] = trim($reason);
        $parsed['manager_note'] = trim($reason);

        // Hủy bỏ lời mời nhận thay ca nếu có (ca vẫn thuộc về người xin nghỉ)
        if (in_array($parsed['replacement_status'] ?? '', ['pending', 'accepted'])) {
            $parsed['replacement_status'] = 'cancelled';
        }

        $donNghi->trang_thai = 'REJECTED';
        $donNghi->nguoi_duyet_id = $managerUserId;
        $donNghi->thoi_gian_duyet = Carbon::now();
        $donNghi->ly_do = $this->packLyDo($parsed['reason'], $parsed);
        $donNghi->save();

        $formatted = $this->formatLeaveRequest($donNghi);

        return [true, 'Đã từ chối đơn xin nghỉ.', $formatted, 200];
    }

    /**
     * 4. Tìm ứng viên thay thế và xếp hạng qua Gemini AI (Giai đoạn 4)
     */
    public function timUngVienThayThe(int $id): array
    {
        $donNghi = YeuCauNghi::with(['nhanVien.roleTag'])->find($id);
        if (!$donNghi) {
            return [false, 'Không tìm thấy đơn xin nghỉ.', []];
        }

        $parsed = $this->parseLyDo($donNghi->ly_do);
        $shiftId = $parsed['shift_id'];

        $shift = null;
        if ($shiftId) {
            $shift = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])->find($shiftId);
        }
        if (!$shift && $donNghi->tu_ngay) {
            $shift = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
                ->where('nhan_vien_id', $donNghi->nhan_vien_id)
                ->where('ngay_lam', $donNghi->tu_ngay)
                ->first();
        }

        if (!$shift || !$shift->caMau) {
            return [false, 'Không tìm thấy ca làm việc liên quan đến đơn này.', []];
        }

        $caMau = $shift->caMau;
        $shiftDate = Carbon::parse($shift->ngay_lam);
        $startTime = substr($caMau->gio_bat_dau, 0, 5);
        $endTime = substr($caMau->gio_ket_thuc, 0, 5);
        $shiftRole = $shift->nhanVien?->roleTag?->ten_role ?? 'Phục vụ';
        $roleTagId = $shift->nhanVien?->role_tag_id;

        // Tính thời lượng ca làm việc (giờ)
        $duration = Carbon::parse($caMau->gio_bat_dau)->diffInMinutes(Carbon::parse($caMau->gio_ket_thuc)) / 60;
        if ($duration <= 0) $duration = 5;

        // Xác định khoảng tuần của ca (Thứ Hai đến Chủ Nhật)
        $weekMonday = $shiftDate->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
        $weekSunday = $shiftDate->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');
        $targetStartMin = (int)substr($startTime, 0, 2) * 60 + (int)substr($startTime, 3, 2);
        $targetEndMin = (int)substr($endTime, 0, 2) * 60 + (int)substr($endTime, 3, 2);
        if ($targetEndMin <= $targetStartMin) $targetEndMin += 1440;

        // BƯỚC 1: LỌC DANH SÁCH ỨNG VIÊN WHITELIST TỪ MYSQL THỎA MÃN MỌI RÀNG BUỘC CỨNG
        $allActiveStaff = NhanVien::with(['roleTag', 'taiKhoan'])
            ->where('trang_thai', 'ACTIVE')
            ->where('nhan_vien_id', '!=', $donNghi->nhan_vien_id)
            ->where('role_tag_id', $roleTagId)
            ->whereHas('taiKhoan', function ($q) {
                $q->where('vai_tro', 'STAFF');
            })
            ->get();

        $candidateStaffIds = $allActiveStaff->pluck('nhan_vien_id')->toArray();
        if (empty($candidateStaffIds)) {
            return [true, 'Không tìm thấy nhân viên cùng vai trò khả dụng.', []];
        }

        $yesterday = $shiftDate->copy()->subDay()->format('Y-m-d');
        $tomorrow = $shiftDate->copy()->addDay()->format('Y-m-d');
        $minDate = min($weekMonday, $yesterday);
        $maxDate = max($weekSunday, $tomorrow);
        $dayOfWeekIso = $shiftDate->dayOfWeekIso; // 1 = T2 ... 7 = CN

        // BATCH PRELOAD TỐI ƯU HIỆU NĂNG: Gom toàn bộ truy vấn của các ứng viên thành 4 batch queries
        // 1. Tải danh sách đơn nghỉ đã duyệt của toàn bộ ứng viên
        $activeLeavesStaffIds = YeuCauNghi::whereIn('nhan_vien_id', $candidateStaffIds)
            ->whereIn('trang_thai', ['APPROVED', 'DA_DUYET'])
            ->where('tu_ngay', '<=', $shift->ngay_lam)
            ->where('den_ngay', '>=', $shift->ngay_lam)
            ->pluck('nhan_vien_id')
            ->flip()
            ->toArray();

        // 2. Tải toàn bộ ca phân công của các ứng viên trong khoảng ngày liên quan (hôm qua, hôm nay, ngày mai, cả tuần)
        $allAssignments = PhanCongCa::with('caMau')
            ->whereIn('nhan_vien_id', $candidateStaffIds)
            ->whereBetween('ngay_lam', [$minDate, $maxDate])
            ->get()
            ->groupBy('nhan_vien_id');

        // 3. Tải tuần đăng ký khả dụng của các ứng viên
        $tuans = TuanDangKy::whereIn('nhan_vien_id', $candidateStaffIds)
            ->where('tu_ngay', '<=', $shift->ngay_lam)
            ->where('den_ngay', '>=', $shift->ngay_lam)
            ->get()
            ->keyBy('nhan_vien_id');

        // 4. Tải chi tiết đăng ký ca khả dụng cho ca mẫu và thứ trong tuần này
        $tuanIds = $tuans->pluck('tuan_dang_ky_id')->filter()->toArray();
        $dangKyMap = [];
        if (!empty($tuanIds)) {
            $dangKys = DangKyCaKhaDung::whereIn('tuan_dang_ky_id', $tuanIds)
                ->where('ca_mau_id', $caMau->ca_mau_id)
                ->where('thu_trong_tuan', $dayOfWeekIso)
                ->get();
            foreach ($dangKys as $dk) {
                $dangKyMap[$dk->tuan_dang_ky_id] = strtoupper((string)$dk->trang_thai);
            }
        }

        $eligibleCandidates = [];
        $exclusionReasons = [];

        foreach ($allActiveStaff as $staff) {
            $empCode = 'NV' . str_pad($staff->nhan_vien_id, 3, '0', STR_PAD_LEFT);

            // 0. Bỏ qua nhân viên đã từng từ chối nhận ca này
            if (in_array($staff->nhan_vien_id, $parsed['declined_ids'] ?? [])) {
                $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Đã từ chối nhận ca trước đó";
                continue;
            }

            // 1. Kiểm tra có đơn xin nghỉ đã được duyệt trong ngày này không (Kiểm tra in-memory)
            if (isset($activeLeavesStaffIds[$staff->nhan_vien_id])) {
                $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Có đơn nghỉ phép đã duyệt trong ngày";
                continue;
            }

            // Lấy toàn bộ ca làm việc preloaded của nhân viên này
            $staffAssignments = $allAssignments->get($staff->nhan_vien_id, collect());

            // 2. Kiểm tra các ca làm việc trong ngày của nhân viên (NO_OVERLAP & MAX_SHIFTS_PER_DAY & MAX_HOURS_PER_DAY)
            $dayShifts = $staffAssignments->filter(fn($ds) => $ds->ngay_lam === $shift->ngay_lam && $ds->phan_cong_ca_id !== $shift->phan_cong_ca_id);

            // 2.1 Trùng khung giờ ca làm (Overlap)
            $isOverlap = false;
            $overlapShiftInfo = '';
            foreach ($dayShifts as $ds) {
                if ($ds->caMau) {
                    $sStart = substr($ds->caMau->gio_bat_dau, 0, 5);
                    $sEnd = substr($ds->caMau->gio_ket_thuc, 0, 5);
                    $sStartMin = (int)substr($sStart, 0, 2) * 60 + (int)substr($sStart, 3, 2);
                    $sEndMin = (int)substr($sEnd, 0, 2) * 60 + (int)substr($sEnd, 3, 2);
                    if ($sEndMin <= $sStartMin) $sEndMin += 1440;

                    if (max($targetStartMin, $sStartMin) < min($targetEndMin, $sEndMin)) {
                        $isOverlap = true;
                        $overlapShiftInfo = "{$sStart} - {$sEnd}";
                        break;
                    }
                }
            }
            if ($isOverlap) {
                $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Trùng ca làm việc ({$overlapShiftInfo})";
                continue;
            }

            // 2.2 Giới hạn số ca trong ngày (MAX_SHIFTS_PER_DAY = 2)
            if ($dayShifts->count() >= 2) {
                $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Đã đạt tối đa 2 ca trong ngày";
                continue;
            }

            // 2.3 Giới hạn tổng giờ làm trong ngày (MAX_HOURS_PER_DAY = 9)
            $dayTotalHours = 0;
            foreach ($dayShifts as $ds) {
                if ($ds->caMau) {
                    $sStartMin = (int)substr($ds->caMau->gio_bat_dau, 0, 2) * 60 + (int)substr($ds->caMau->gio_bat_dau, 3, 2);
                    $sEndMin = (int)substr($ds->caMau->gio_ket_thuc, 0, 2) * 60 + (int)substr($ds->caMau->gio_ket_thuc, 3, 2);
                    if ($sEndMin <= $sStartMin) $sEndMin += 1440;
                    $dayTotalHours += ($sEndMin - $sStartMin) / 60;
                }
            }
            if (($dayTotalHours + $duration) > 9.0) {
                $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Vượt quá 9 giờ làm trong ngày";
                continue;
            }

            // 3. Kiểm tra thời gian nghỉ tối thiểu 12 tiếng giữa 2 ngày làm (MIN_REST_HOURS)
            $yesterdayShifts = $staffAssignments->filter(fn($ys) => $ys->ngay_lam === $yesterday);

            $restFromYesterday = 24.0;
            $hasRestBeforeViolation = false;
            foreach ($yesterdayShifts as $ys) {
                if ($ys->caMau) {
                    $yEnd = substr($ys->caMau->gio_ket_thuc, 0, 5);
                    $yEndMin = (int)substr($yEnd, 0, 2) * 60 + (int)substr($yEnd, 3, 2);
                    $restMin = ($targetStartMin + 1440) - $yEndMin;
                    $restH = $restMin / 60.0;
                    if ($restH < $restFromYesterday) $restFromYesterday = $restH;
                    if ($restH < 12.0) {
                        $hasRestBeforeViolation = true;
                    }
                }
            }
            if ($hasRestBeforeViolation) {
                $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Không đủ 12h nghỉ từ ca làm hôm trước (chỉ nghỉ " . round($restFromYesterday, 1) . "h)";
                continue;
            }

            $tomorrowShifts = $staffAssignments->filter(fn($ts) => $ts->ngay_lam === $tomorrow);

            $restToTomorrow = 24.0;
            $hasRestAfterViolation = false;
            foreach ($tomorrowShifts as $ts) {
                if ($ts->caMau) {
                    $tStart = substr($ts->caMau->gio_bat_dau, 0, 5);
                    $tStartMin = (int)substr($tStart, 0, 2) * 60 + (int)substr($tStart, 3, 2);
                    $restMin = ($tStartMin + 1440) - $targetEndMin;
                    $restH = $restMin / 60.0;
                    if ($restH < $restToTomorrow) $restToTomorrow = $restH;
                    if ($restH < 12.0) {
                        $hasRestAfterViolation = true;
                    }
                }
            }
            if ($hasRestAfterViolation) {
                $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Không đủ 12h nghỉ đến ca làm sáng hôm sau (chỉ nghỉ " . round($restToTomorrow, 1) . "h)";
                continue;
            }

            // 4. Kiểm tra đăng ký khả dụng (khả năng làm việc)
            $hasAvailable = false;
            $tuan = $tuans->get($staff->nhan_vien_id);

            if ($tuan) {
                $dkStatus = $dangKyMap[$tuan->tuan_dang_ky_id] ?? null;

                // Nếu có đăng ký rõ ràng là UNAVAILABLE thì loại trừ
                if ($dkStatus === 'UNAVAILABLE') {
                    $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Đã đăng ký bận (UNAVAILABLE) ca này";
                    continue;
                }

                if ($dkStatus === 'AVAILABLE') {
                    $hasAvailable = true;
                }
            }

            // 5. Tính tổng giờ đã xếp trong tuần và kiểm tra giới hạn 40 giờ
            $weekShifts = $staffAssignments->filter(fn($ws) => $ws->ngay_lam >= $weekMonday && $ws->ngay_lam <= $weekSunday && $ws->phan_cong_ca_id !== $shift->phan_cong_ca_id);

            $currentHours = 0;
            foreach ($weekShifts as $cs) {
                if ($cs->caMau) {
                    $sMin = (int)substr($cs->caMau->gio_bat_dau, 0, 2) * 60 + (int)substr($cs->caMau->gio_bat_dau, 3, 2);
                    $eMin = (int)substr($cs->caMau->gio_ket_thuc, 0, 2) * 60 + (int)substr($cs->caMau->gio_ket_thuc, 3, 2);
                    if ($eMin <= $sMin) $eMin += 1440;
                    $currentHours += max(0, ($eMin - $sMin) / 60);
                }
            }

            if (($currentHours + $duration) > 40.0) {
                $exclusionReasons[] = "{$empCode} ({$staff->ho_ten}): Vượt quá 40 giờ làm việc trong tuần ({$currentHours}h + {$duration}h)";
                continue;
            }

            $minRestCalculated = min($restFromYesterday, $restToTomorrow);
            $roleName = $staff->roleTag?->ten_role ?? $shiftRole;

            // Tính điểm phù hợp đa tiêu chí từ dữ liệu MySQL thực tế (0 - 100%)
            $baseScore = 70;
            $availBonus = $hasAvailable ? 15 : 0;
            $fairnessRatio = max(0, 1 - ($currentHours / 40.0));
            $fairnessBonus = (int)round($fairnessRatio * 15);
            $restBonus = ($minRestCalculated >= 14.0) ? 5 : 0;
            $calculatedScore = min(98, max(50, $baseScore + $availBonus + $fairnessBonus + $restBonus));

            $reasons = [
                $hasAvailable ? 'Đã đăng ký sẵn sàng làm ca này' : 'Chưa có lịch bận trong hệ thống',
                "Chuyên môn: {$roleName} (Khớp 100%)",
                "Giờ tuần hiện tại {$currentHours}/40h (Tải hợp lý)",
                "Đủ thời gian nghỉ giữa các ngày (" . round($minRestCalculated, 1) . "h >= 12h)",
            ];

            $eligibleCandidates[] = [
                'id'            => $empCode,
                'nhan_vien_id'  => $staff->nhan_vien_id,
                'name'          => $staff->ho_ten,
                'role'          => $roleName,
                'current_hours' => $currentHours,
                'rest_hours'    => round($minRestCalculated, 1),
                'has_available' => $hasAvailable,
                'matchScore'    => $calculatedScore,
                'reasons'       => $reasons,
            ];
        }

        $shiftInfo = [
            'date'      => $shift->ngay_lam,
            'shiftName' => $caMau->ten_ca,
            'time'      => "{$startTime} - {$endTime}",
            'role'      => $shiftRole,
            'duration'  => $duration,
        ];

        // BƯỚC 2: GỬI SANG AI SERVICE ĐỂ ĐÁNH GIÁ, XẾP HẠNG VÀ PHÂN TÍCH
        $ranked = $this->aiService->rankCandidatesWithAi($shiftInfo, $eligibleCandidates);

        $diagnosticMsg = empty($ranked) && !empty($exclusionReasons)
            ? 'Không có nhân viên phù hợp: ' . implode('; ', array_slice($exclusionReasons, 0, 4))
            : null;

        return [true, $diagnosticMsg, $ranked];
    }

    /**
     * 5. Manager quyết định phân công nhân viên thay thế (Giai đoạn 5)
     */
    /** Mô tả ca của đơn nghỉ: "Ca sáng ngày 22/11/2026" */
    private function moTaCaNghi(YeuCauNghi $don, ?PhanCongCa $shift = null): string
    {
        if (!$shift) {
            $sid = $this->parseLyDo($don->ly_do)['shift_id'] ?? null;
            $shift = $sid ? PhanCongCa::with('caMau')->find($sid) : null;
        }
        $ngay = $shift?->ngay_lam ?? $don->tu_ngay;
        $ten = $shift?->caMau?->ten_ca;
        return trim(($ten ?: 'Ca làm') . ($ngay ? ' ngày ' . Carbon::parse($ngay)->format('d/m/Y') : ''));
    }

    public function phanCongThayThe(int $id, ?int $managerUserId = null, int $replacementNhanVienId = 0): array
    {
        $donNghi = YeuCauNghi::with(['nhanVien.roleTag'])->find($id);
        if (!$donNghi) {
            return [false, 'Không tìm thấy đơn xin nghỉ.', null, 404];
        }

        $statusUpper = strtoupper((string)$donNghi->trang_thai);
        if (!in_array($statusUpper, ['PENDING', 'APPROVED', 'DA_DUYET', 'CHO_DUYET'])) {
            return [false, 'Không thể gửi đề xuất thay ca cho đơn ở trạng thái ' . $donNghi->trang_thai . '.', null, 422];
        }

        $parsed = $this->parseLyDo($donNghi->ly_do);
        if (($parsed['replacement_status'] ?? '') === 'confirmed' && !empty($parsed['replacement_assigned_at'])) {
            return [false, 'Đơn này đã có nhân viên nhận thay ca hoàn tất.', null, 422];
        }

        $replacementStaff = NhanVien::with(['roleTag', 'taiKhoan'])->find($replacementNhanVienId);
        if (!$replacementStaff || $replacementStaff->trang_thai !== 'ACTIVE') {
            return [false, 'Nhân viên thay thế không tồn tại hoặc không còn hoạt động.', null, 422];
        }

        $parsed = $this->parseLyDo($donNghi->ly_do);
        $shiftId = $parsed['shift_id'];

        $shift = null;
        if ($shiftId) {
            $shift = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])->find($shiftId);
        }
        if (!$shift && $donNghi->tu_ngay) {
            $shift = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
                ->where('nhan_vien_id', $donNghi->nhan_vien_id)
                ->where('ngay_lam', $donNghi->tu_ngay)
                ->first();
        }

        if (!$shift) {
            return [false, 'Không tìm thấy ca làm việc để thực hiện phân công thay thế.', null, 422];
        }
        if ($this->caDaBatDau($shift)) {
            return [false, 'Ca làm việc đã bắt đầu hoặc đã kết thúc, không thể gửi đề nghị thay ca.', null, 422];
        }

        // Bắt đầu Database Transaction để đảm bảo tính toàn vẹn
        DB::beginTransaction();
        try {
            // SỬA LỖI NGHIỆP VỤ: Tuyệt đối KHÔNG chuyển giao ca làm việc ($shift->nhan_vien_id) ở bước này!
            // Ca vẫn giữ nguyên người xin nghỉ cho tới khi nhân viên được đề xuất CHỦ ĐỘNG XÁC NHẬN.

            // 1. Cập nhật metadata đơn xin nghỉ sang trạng thái CHỜ NHÂN VIÊN XÁC NHẬN
            $nowStr = Carbon::now()->format('Y-m-d H:i:s');
            $parsed['replacement_id'] = $replacementStaff->nhan_vien_id;
            $parsed['replacement_name'] = $replacementStaff->ho_ten;
            $parsed['replacement_role'] = $replacementStaff->roleTag?->ten_role ?? 'Phục vụ';
            $parsed['replacement_requested_at'] = $nowStr;
            $parsed['replacement_assigned_at'] = null; // CHƯA GÁN CHÍNH THỨC
            $parsed['replacement_status'] = 'pending'; // Đang chờ xác nhận

            $donNghi->ly_do = $this->packLyDo($parsed['reason'], $parsed);
            $donNghi->save();

            DB::commit();

            $formatted = $this->formatLeaveRequest($donNghi, $shift);

            $moTa = $this->moTaCaNghi($donNghi, $shift);
            $tenNguoiNghi = $donNghi->nhanVien->ho_ten ?? 'Đồng nghiệp';
            ThongBaoService::guiChoNhanVien(
                [$replacementStaff->nhan_vien_id],
                'Quản lý đề nghị bạn nhận thay ca',
                "Quản lý đề nghị bạn nhận thay {$moTa} của {$tenNguoiNghi}. Vui lòng xác nhận hoặc từ chối.",
                'replacement',
                '/employees/leave'
            );
            ThongBaoService::guiChoNhanVien(
                [$donNghi->nhan_vien_id],
                'Đã có người được đề nghị nhận thay ca của bạn',
                "Quản lý đã đề nghị {$replacementStaff->ho_ten} nhận thay {$moTa}. Đang chờ người này xác nhận.",
                'leave',
                '/employees/leave'
            );

            return [true, "Đã gửi yêu cầu nhận thay ca cho {$replacementStaff->ho_ten}. Đang chờ nhân viên xác nhận.", $formatted, 200];
        } catch (\Throwable $e) {
            DB::rollBack();
            return [false, 'Lỗi giao dịch cơ sở dữ liệu khi gửi yêu cầu nhận thay: ' . $e->getMessage(), null, 500];
        }
    }

    /**
     * Lấy danh sách các yêu cầu nhận thay ca được gửi đến cho nhân viên này (Staff)
     * ĐẢM BẢO: Yêu cầu có replacement_status = pending luôn xuất hiện nếu đúng nhân viên được chỉ định.
     * Loại bỏ các yêu cầu đã có trạng thái kết thúc hoặc đã được xử lý (accepted, confirmed, rejected, cancelled).
     */
    public function layDanhSachYeuCauThayChoNhanVien(int $nhanVienId): array
    {
        $leaves = YeuCauNghi::whereNotIn('trang_thai', ['REJECTED', 'TU_CHOI', 'CANCELLED', 'DA_HUY'])
            ->orderByDesc('yeu_cau_nghi_id')
            ->get();

        $myReplacementRequests = [];
        foreach ($leaves as $leave) {
            $parsed = $this->parseLyDo($leave->ly_do);
            
            // 1. Phải đúng là nhân viên được chỉ định thay ca
            if ((int)($parsed['replacement_id'] ?? 0) !== $nhanVienId) {
                continue;
            }

            // 2. Trạng thái người thay ca: CHỈ hiển thị khi replacement_status === 'pending'
            $repStatus = strtolower((string)($parsed['replacement_status'] ?? ''));
            if ($repStatus !== 'pending') {
                continue;
            }

            // 3. Yêu cầu đang chờ xác nhận (pending) được đưa vào danh sách chờ của nhân viên
            $formatted = $this->formatLeaveRequest($leave);
            if (($formatted['status'] ?? '') === 'replacement_pending') {
                $myReplacementRequests[] = $formatted;
            }
        }

        return $myReplacementRequests;
    }

    /**
     * Nhân viên chủ động XÁC NHẬN nhận thay ca
     */
    public function xacNhanNhanThayCa(int $leaveId, int $nhanVienId): array
    {
        DB::beginTransaction();
        try {
            /** @var YeuCauNghi|null $donNghi */
            $donNghi = YeuCauNghi::where('yeu_cau_nghi_id', $leaveId)->lockForUpdate()->first();
            if (!$donNghi) {
                DB::rollBack();
                return [false, 'Không tìm thấy đơn xin nghỉ.', null, 404];
            }

            $parsed = $this->parseLyDo($donNghi->ly_do);

            // 1. Kiểm tra quyền: Đúng người được đề xuất
            if ((int)($parsed['replacement_id'] ?? 0) !== $nhanVienId) {
                DB::rollBack();
                return [false, 'Bạn không phải là nhân viên được đề xuất nhận thay ca này.', null, 403];
            }

            // 2. Kiểm tra tính Idempotent: Nếu đã xác nhận trước đó rồi
            if (in_array($parsed['replacement_status'] ?? '', ['accepted', 'confirmed'])) {
                DB::commit();
                return [true, 'Bạn đã xác nhận nhận thay ca này thành công trước đó.', $this->formatLeaveRequest($donNghi), 200];
            }

            // 3. Kiểm tra tính hợp lệ của yêu cầu
            if (($parsed['replacement_status'] ?? '') !== 'pending') {
                DB::rollBack();
                return [false, 'Yêu cầu nhận thay ca này không còn hiệu lực hoặc đã được xử lý.', null, 422];
            }

            // 4. Tìm ca làm việc
            $shiftId = $parsed['shift_id'];
            $shift = null;
            if ($shiftId) {
                $shift = PhanCongCa::with(['caMau'])->find($shiftId);
            }
            if (!$shift && $donNghi->tu_ngay) {
                $shift = PhanCongCa::with(['caMau'])
                    ->where('nhan_vien_id', $donNghi->nhan_vien_id)
                    ->where('ngay_lam', $donNghi->tu_ngay)
                    ->first();
            }

            if (!$shift) {
                DB::rollBack();
                return [false, 'Không tìm thấy ca làm việc tương ứng.', null, 422];
            }

            if ($this->caDaBatDau($shift)) {
                DB::rollBack();
                return [false, 'Ca làm việc đã bắt đầu hoặc đã kết thúc, không thể nhận thay ca.', null, 422];
            }

            // 5. Kiểm tra ràng buộc: Nhân viên này có bị trùng ca nào khác trong ngày không
            $hasConflict = PhanCongCa::where('nhan_vien_id', $nhanVienId)
                ->where('ngay_lam', $shift->ngay_lam)
                ->where('phan_cong_ca_id', '!=', $shift->phan_cong_ca_id)
                ->exists();
            if ($hasConflict) {
                DB::rollBack();
                return [false, 'Bạn đã có một ca làm việc khác trong ngày này nên không thể nhận ca.', null, 422];
            }

            // 6. CHÍNH THỨC CẬP NHẬT LỊCH HOẶC GHI NHẬN SẴN SÀNG
            $nowStr = Carbon::now()->format('Y-m-d H:i:s');
            $parentStatus = strtoupper((string)$donNghi->trang_thai);

            if (in_array($parentStatus, ['APPROVED', 'DA_DUYET'])) {
                // Đơn đã được duyệt: chính thức chuyển ca
                $shift->nhan_vien_id = $nhanVienId;
                $shift->trang_thai = 'CONFIRMED';
                $shift->save();

                $parsed['replacement_assigned_at'] = $nowStr;
                $parsed['replacement_status'] = 'confirmed';
                $msg = 'Bạn đã nhận thay ca thành công. Ca trực đã được cập nhật vào lịch làm việc của bạn.';
            } else {
                // Đơn đang PENDING: ghi nhận sẵn sàng, chờ Quản lý duyệt đơn
                $parsed['replacement_status'] = 'accepted';
                $parsed['replacement_assigned_at'] = null;
                $msg = 'Bạn đã xác nhận đồng ý nhận ca. Ca làm việc sẽ được cập nhật sau khi Quản lý phê duyệt đơn xin nghỉ.';
            }

            $donNghi->ly_do = $this->packLyDo($parsed['reason'], $parsed);
            $donNghi->save();

            DB::commit();

            $moTa = $this->moTaCaNghi($donNghi, $shift);
            $tenThay = NhanVien::find($nhanVienId)?->ho_ten ?? 'Nhân viên';
            ThongBaoService::guiChoNhanVien(
                [$donNghi->nhan_vien_id],
                'Đã có người nhận thay ca của bạn',
                "{$tenThay} đã đồng ý nhận thay {$moTa} của bạn.",
                'leave',
                '/employees/leave'
            );
            ThongBaoService::guiChoQuanLy(
                'Nhân viên đã đồng ý nhận thay ca',
                "{$tenThay} đã đồng ý nhận thay {$moTa}.",
                'leave',
                '/manager/leave'
            );

            $formatted = $this->formatLeaveRequest($donNghi, $shift);
            return [true, $msg, $formatted, 200];
        } catch (\Throwable $e) {
            DB::rollBack();
            return [false, 'Lỗi cơ sở dữ liệu khi xác nhận nhận ca: ' . $e->getMessage(), null, 500];
        }
    }

    /**
     * Nhân viên chủ động TỪ CHỐI nhận thay ca
     */
    public function tuChoiNhanThayCa(int $leaveId, int $nhanVienId, ?string $reason = null): array
    {
        DB::beginTransaction();
        try {
            /** @var YeuCauNghi|null $donNghi */
            $donNghi = YeuCauNghi::where('yeu_cau_nghi_id', $leaveId)->lockForUpdate()->first();
            if (!$donNghi) {
                DB::rollBack();
                return [false, 'Không tìm thấy đơn xin nghỉ.', null, 404];
            }

            $parsed = $this->parseLyDo($donNghi->ly_do);

            // 1. Kiểm tra quyền: Đúng người được đề xuất
            if ((int)($parsed['replacement_id'] ?? 0) !== $nhanVienId) {
                DB::rollBack();
                return [false, 'Bạn không phải là nhân viên được đề xuất nhận thay ca này.', null, 403];
            }

            // 2. Kiểm tra tính Idempotent: Nếu đã từ chối rồi
            if (($parsed['replacement_status'] ?? '') === 'rejected') {
                DB::commit();
                return [true, 'Bạn đã từ chối yêu cầu này trước đó.', $this->formatLeaveRequest($donNghi), 200];
            }

            // 3. Kiểm tra tính hợp lệ
            if (($parsed['replacement_status'] ?? '') !== 'pending') {
                DB::rollBack();
                return [false, 'Yêu cầu nhận thay ca này không còn hiệu lực.', null, 422];
            }

            $replacementStaff = NhanVien::with(['roleTag', 'taiKhoan'])->find($nhanVienId);
            $shift = null;
            if ($parsed['shift_id']) {
                $shift = PhanCongCa::with(['caMau'])->find($parsed['shift_id']);
            }

            // 4. TUYỆT ĐỐI KHÔNG SỬA $shift->nhan_vien_id!
            // Ghi nhận nhân viên này vào declined_ids và reset trạng thái người thay để Quản lý chọn người khác
            $nowStr = Carbon::now()->format('Y-m-d H:i:s');
            $declinedIds = $parsed['declined_ids'] ?? [];
            if (!in_array($nhanVienId, $declinedIds)) {
                $declinedIds[] = $nhanVienId;
            }

            $parsed['declined_ids'] = array_values(array_unique($declinedIds));
            $parsed['replacement_status'] = 'rejected';
            $parsed['replacement_rejected_at'] = $nowStr;
            $parsed['replacement_reject_reason'] = $reason ?: 'Nhân viên không thể nhận ca';
            $parsed['replacement_id'] = null;
            $parsed['replacement_name'] = null;
            $parsed['replacement_role'] = null;
            $parsed['replacement_requested_at'] = null;
            $parsed['replacement_assigned_at'] = null;

            $donNghi->ly_do = $this->packLyDo($parsed['reason'], $parsed);
            $donNghi->save();

            DB::commit();

            $formatted = $this->formatLeaveRequest($donNghi, $shift);
            ThongBaoService::guiChoQuanLy(
                'Nhân viên từ chối nhận thay ca',
                ($replacementStaff->ho_ten ?? 'Nhân viên') . ' đã từ chối nhận thay ' . $this->moTaCaNghi($donNghi, $shift)
                    . '. Lý do: ' . ($parsed['replacement_reject_reason'] ?? '') . ' Vui lòng chọn người khác.',
                'leave',
                '/manager/leave'
            );

            return [true, 'Bạn đã từ chối yêu cầu nhận thay ca. Quản lý sẽ được thông báo để chọn người khác.', $formatted, 200];
        } catch (\Throwable $e) {
            DB::rollBack();
            return [false, 'Lỗi cơ sở dữ liệu khi từ chối nhận ca: ' . $e->getMessage(), null, 500];
        }
    }

    /**
     * Quản lý rút lại đề nghị nhận thay ca để chọn người khác
     */
    public function rutYeuCauThayThe(int $leaveId, ?int $managerUserId = null): array
    {
        DB::beginTransaction();
        try {
            $donNghi = YeuCauNghi::where('yeu_cau_nghi_id', $leaveId)->lockForUpdate()->first();
            if (!$donNghi) {
                DB::rollBack();
                return [false, 'Không tìm thấy đơn xin nghỉ.', null, 404];
            }

            $parsed = $this->parseLyDo($donNghi->ly_do);
            if (($parsed['replacement_status'] ?? '') === 'confirmed') {
                DB::rollBack();
                return [false, 'Nhân viên đã xác nhận ca này rồi, không thể rút đề nghị.', null, 422];
            }

            $oldCandidateId = $parsed['replacement_id'];
            if ($oldCandidateId) {
                $declined = $parsed['declined_ids'] ?? [];
                $declined[] = $oldCandidateId;
                $parsed['declined_ids'] = array_values(array_unique($declined));
            }

            $parsed['replacement_status'] = 'cancelled';
            $parsed['replacement_id'] = null;
            $parsed['replacement_name'] = null;
            $parsed['replacement_role'] = null;
            $parsed['replacement_requested_at'] = null;
            $parsed['replacement_assigned_at'] = null;

            $donNghi->ly_do = $this->packLyDo($parsed['reason'], $parsed);
            $donNghi->save();

            DB::commit();

            if ($oldCandidateId) {
                ThongBaoService::guiChoNhanVien(
                    [$oldCandidateId],
                    'Đề nghị nhận thay ca đã được rút lại',
                    'Quản lý đã rút đề nghị nhờ bạn nhận thay ' . $this->moTaCaNghi($donNghi) . '. Bạn không cần phản hồi nữa.',
                    'replacement',
                    '/employees/leave'
                );
            }

            return [true, 'Đã rút đề nghị nhận thay ca. Bạn có thể chọn ứng viên khác.', $this->formatLeaveRequest($donNghi), 200];
        } catch (\Throwable $e) {
            DB::rollBack();
            return [false, 'Lỗi khi rút đề nghị: ' . $e->getMessage(), null, 500];
        }
    }

    /**
     * Tạo ca trực mở (Open Shift) từ đơn xin nghỉ phép đã duyệt
     */
    public function taoCaTrongTuDonNghi(int $id): array
    {
        $donNghi = YeuCauNghi::with(['nhanVien.roleTag'])->find($id);
        if (!$donNghi) {
            return [false, 'Không tìm thấy đơn xin nghỉ.', null, 404];
        }

        $parsed = $this->parseLyDo($donNghi->ly_do);
        $shiftId = $parsed['shift_id'] ?? null;
        $shift = null;
        if ($shiftId) {
            $shift = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])->find($shiftId);
        }
        if (!$shift && $donNghi->tu_ngay) {
            $shift = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
                ->where('nhan_vien_id', $donNghi->nhan_vien_id)
                ->where('ngay_lam', $donNghi->tu_ngay)
                ->first();
        }

        if (!$shift) {
            return [false, 'Không tìm thấy ca làm việc liên quan đến đơn nghỉ để tạo ca mở.', null, 422];
        }
        if ($this->caDaBatDau($shift)) {
            return [false, 'Ca làm việc đã bắt đầu hoặc đã kết thúc, không thể tạo ca trực mở.', null, 422];
        }

        // Chống tạo trùng: mỗi ca phân công chỉ được mở thay thế một lần (đang mở hoặc đã đủ người)
        $daMo = \App\Models\CaTrong::where('phan_cong_ca_id', $shift->phan_cong_ca_id)
            ->whereIn('trang_thai', ['OPEN', 'FILLED'])
            ->exists();
        if ($daMo) {
            return [false, 'Ca này đã được đăng ca trực mở thay thế trước đó, không thể tạo thêm.', null, 422];
        }

        try {
            \App\Models\CaTrong::create([
                'yeu_cau_nghi_id'  => $donNghi->yeu_cau_nghi_id,
                'phan_cong_ca_id'  => $shift->phan_cong_ca_id,
                'lich_id'          => $shift->lich_id,
                'ngay_lam'         => $shift->ngay_lam,
                'ca_mau_id'        => $shift->ca_mau_id,
                'role_tag_id'      => $shift->nhanVien?->role_tag_id,
                'so_luong_can'     => 1,
                'so_luong_da_nhan' => 0,
                'nguon_goc'        => 'LEAVE_REPLACEMENT',
                'trang_thai'       => 'OPEN',
                'mo_ta'            => 'Tạo ca trực mở từ đơn xin nghỉ #' . $donNghi->yeu_cau_nghi_id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Lỗi khi ghi nhận ca_trongs: ' . $e->getMessage());
        }

        $parsed['open_shift_created'] = true;
        $donNghi->ly_do = $this->packLyDo($parsed['reason'], $parsed);
        $donNghi->save();

        return [true, 'Đã tạo ca trực mở từ đơn xin nghỉ thành công.', $this->formatLeaveRequest($donNghi), 200];
    }

    /**
     * Format dữ liệu đơn nghỉ phép chuẩn hóa đồng bộ với Frontend
     */
    public function formatLeaveRequest(YeuCauNghi $leave, ?PhanCongCa $preloadedShift = null): array
    {
        $parsed = $this->parseLyDo($leave->ly_do);
        $nhanVien = $leave->nhanVien ?? NhanVien::with('roleTag')->find($leave->nhan_vien_id);

        // Tìm ca làm việc
        $shift = $preloadedShift;
        if (!$shift) {
            if ($parsed['shift_id']) {
                $shift = PhanCongCa::with(['caMau'])->find($parsed['shift_id']);
            }
            if (!$shift && $leave->tu_ngay) {
                $shift = PhanCongCa::with(['caMau'])
                    ->where('nhan_vien_id', $leave->nhan_vien_id)
                    ->where('ngay_lam', $leave->tu_ngay)
                    ->first();
            }
        }

        $caMau = $shift?->caMau;
        $roleTag = $nhanVien?->roleTag;

        // Chuẩn hóa trạng thái
        $rawStatus = strtoupper((string)$leave->trang_thai);
        $statusNorm = match ($rawStatus) {
            'APPROVED', 'DA_DUYET' => 'approved',
            'REJECTED', 'TU_CHOI'  => 'rejected',
            'CANCELLED', 'DA_HUY'  => 'cancelled',
            'EXPIRED', 'HET_HAN'   => 'expired',
            default                => 'pending',
        };

        // Chuẩn hóa trạng thái đơn và tiến trình tìm người thay thế
        $repStatus = strtolower((string)($parsed['replacement_status'] ?? ''));
        if ($statusNorm === 'approved') {
            if ($repStatus === 'confirmed') {
                $statusNorm = 'replacement_confirmed'; // Đã có người thay
            } elseif (!empty($parsed['replacement_id']) && $repStatus === 'pending') {
                $statusNorm = 'replacement_pending'; // Chờ người thay xác nhận
            } else {
                $statusNorm = 'approved'; // Đã duyệt, cần người thay
            }
        } elseif ($statusNorm === 'pending') {
            if ($repStatus === 'accepted') {
                $statusNorm = 'replacement_accepted'; // B đã đồng ý nhận ca, chờ quản lý duyệt đơn
            } elseif (!empty($parsed['replacement_id']) && $repStatus === 'pending') {
                $statusNorm = 'replacement_pending'; // Chờ người thay xác nhận
            }
        }

        $leaveType = $parsed['leave_type'] ?? 'unpaid';
        $leaveTypeName = match ($leaveType) {
            'annual'    => 'Nghỉ phép năm (Có lương)',
            'sick'      => 'Nghỉ ốm đau / Bệnh',
            'emergency' => 'Nghỉ ốm đột xuất',
            'planned'   => 'Nghỉ việc cá nhân',
            'other'     => 'Lý do khác',
            default     => 'Nghỉ việc riêng (Không lương)',
        };

        $startTime = $caMau ? substr($caMau->gio_bat_dau, 0, 5) : '00:00';
        $endTime = $caMau ? substr($caMau->gio_ket_thuc, 0, 5) : '00:00';
        $shiftName = $caMau ? $caMau->ten_ca : ($shift ? 'Ca #' . $shift->ca_mau_id : 'Ca làm việc');

        $formattedId = 'LV-' . str_pad($leave->yeu_cau_nghi_id, 3, '0', STR_PAD_LEFT);
        $empCode = $nhanVien ? ('NV' . str_pad($nhanVien->nhan_vien_id, 3, '0', STR_PAD_LEFT)) : ('NV' . str_pad($leave->nhan_vien_id, 3, '0', STR_PAD_LEFT));

        $createdAt = $leave->created_at ? Carbon::parse($leave->created_at)->format('Y-m-d H:i:s') : Carbon::now()->format('Y-m-d H:i:s');

        $replacementCode = !empty($parsed['replacement_id'])
            ? ('NV' . str_pad($parsed['replacement_id'], 3, '0', STR_PAD_LEFT))
            : null;

        return [
            'id'                       => $formattedId,
            'raw_id'                   => $leave->yeu_cau_nghi_id,
            'yeu_cau_nghi_id'          => $leave->yeu_cau_nghi_id,
            'employeeId'               => $empCode,
            'employee_id'              => $leave->nhan_vien_id,
            'employeeName'             => $nhanVien?->ho_ten ?? 'Nhân viên',
            'date'                     => $leave->tu_ngay,
            'shiftDate'                => $leave->tu_ngay,
            'isoDate'                  => $leave->tu_ngay,
            'from_date'                => $leave->tu_ngay,
            'to_date'                  => $leave->den_ngay,
            'shiftId'                  => $shift?->phan_cong_ca_id,
            'shift_id'                 => $shift?->phan_cong_ca_id,
            'shiftName'                => $shiftName,
            'shift_name'               => $shiftName,
            'startTime'                => $startTime,
            'endTime'                  => $endTime,
            'shiftTime'                => "{$startTime} - {$endTime}",
            'roleTag'                  => $roleTag?->ten_role ?? 'Phục vụ',
            'leaveType'                => $leaveType,
            'leaveTypeName'            => $leaveTypeName,
            'reason'                   => $parsed['reason'],
            'note'                     => $parsed['note'],
            'status'                   => $statusNorm,
            'raw_status'               => $leave->trang_thai,
            'isUrgent'                 => (bool)$parsed['is_urgent'],
            'is_urgent'                => (bool)$parsed['is_urgent'],
            'createdAt'                => $createdAt,
            'created_at'               => $createdAt,
            'managerNote'              => $parsed['manager_note'] ?: ($statusNorm === 'approved' ? 'Đã duyệt đơn nghỉ' : ''),
            'rejectReason'             => $parsed['reject_reason'] ?: ($statusNorm === 'rejected' ? 'Đơn xin nghỉ bị từ chối' : null),
            'replacementId'            => $replacementCode,
            'replacement_id'           => $parsed['replacement_id'],
            'replacementName'          => $parsed['replacement_name'],
            'replacementRole'          => $parsed['replacement_role'],
            'replacementAssignedAt'    => $parsed['replacement_assigned_at'],
            'replacementRequestedAt'   => $parsed['replacement_requested_at'],
            'replacementStatus'        => $parsed['replacement_status'] ?? null,
            'replacementRejectedAt'    => $parsed['replacement_rejected_at'] ?? null,
            'replacementRejectReason'  => $parsed['replacement_reject_reason'] ?? null,
            'declinedIds'              => $parsed['declined_ids'] ?? [],
            'replacementEmailSentAt'   => $parsed['replacement_email_sent_at'] ?? null,
            'replacementEmailTo'       => $parsed['replacement_email_to'] ?? null,
            'openShiftCreated'         => (bool)($parsed['open_shift_created'] ?? false),
            'shift'                    => $shift ? [
                'id'        => $shift->phan_cong_ca_id,
                'date'      => $shift->ngay_lam,
                'shiftName' => $shiftName,
                'startTime' => $startTime,
                'endTime'   => $endTime,
                'roleTag'   => $roleTag?->ten_role ?? 'Phục vụ',
            ] : null,
        ];
    }
}