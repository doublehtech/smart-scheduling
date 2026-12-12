<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Models\YeuCauDoiCa;
use App\Models\PhanCongCa;
use App\Models\NhanVien;
use App\Models\CaMau;
use App\Models\TaiKhoan;

class DoiCaService
{
    /**
     * Map tên ca sang mã shiftId (morning, afternoon, evening)
     */
    public function getShiftCode($tenCa, $gioBatDau = null): string
    {
        $h = $gioBatDau ? (int)substr($gioBatDau, 0, 2) : 6;
        if (stripos($tenCa, 'chiều') !== false || ($h >= 12 && $h < 17)) {
            return 'afternoon';
        }
        if (stripos($tenCa, 'tối') !== false || $h >= 17) {
            return 'evening';
        }
        return 'morning';
    }

    /**
     * Lấy mã Thứ trong tuần (T2, T3, T4, T5, T6, T7, CN)
     */
    public function getDayId(Carbon $date): string
    {
        $dayOfWeek = $date->dayOfWeekIso; // 1 = Monday, 7 = Sunday
        $map = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'];
        return $map[$dayOfWeek] ?? 'T2';
    }

    /**
     * Format ngày thành chuỗi tiếng Việt chuẩn: "Thứ 6, 30/10/2026"
     */
    public function formatVietnameseDate(Carbon $date): string
    {
        $dayOfWeek = $date->dayOfWeekIso;
        $dayNames = [
            1 => 'Thứ 2',
            2 => 'Thứ 3',
            3 => 'Thứ 4',
            4 => 'Thứ 5',
            5 => 'Thứ 6',
            6 => 'Thứ 7',
            7 => 'Chủ nhật',
        ];
        $prefix = $dayNames[$dayOfWeek] ?? 'Thứ 2';
        return "{$prefix}, {$date->format('d/m/Y')}";
    }

    /**
     * Format đối tượng PhanCongCa thành cấu trúc shift object mà frontend React yêu cầu
     */
    public function formatShift(?PhanCongCa $pc): ?array
    {
        if (!$pc) return null;

        $date = Carbon::parse($pc->ngay_lam);
        $cm = $pc->caMau;
        $startTime = $cm ? substr($cm->gio_bat_dau, 0, 5) : '06:00';
        $endTime = $cm ? substr($cm->gio_ket_thuc, 0, 5) : '12:00';
        $tenCa = $cm ? $cm->ten_ca : 'Ca làm việc';
        $shiftId = $this->getShiftCode($tenCa, $startTime);
        $roleName = $pc->nhanVien?->roleTag?->ten_role ?? 'Phục vụ';

        return [
            'id'              => 'shift_' . $pc->phan_cong_ca_id,
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'date'            => $this->formatVietnameseDate($date),
            'isoDate'         => $date->format('Y-m-d'),
            'dayId'           => $this->getDayId($date),
            'shiftId'         => $shiftId,
            'shiftName'       => $tenCa,
            'time'            => "{$startTime} - {$endTime}",
            'startTime'       => $startTime,
            'endTime'         => $endTime,
            'roleTag'         => $roleName,
        ];
    }

    /**
     * Chuẩn hóa trạng thái nội bộ sang trạng thái frontend kỳ vọng
     */
    public function normalizeStatus(string $rawStatus): string
    {
        $status = strtoupper(trim($rawStatus));
        return match ($status) {
            'PENDING_PEER', 'CHO_DONG_NGHIEP', 'WAITING_PEER', 'PENDING_EMPLOYEE' => 'pending_peer',
            'PENDING_MANAGER', 'CHO_QUAN_LY_DUYET', 'WAITING_MANAGER', 'PENDING'   => 'pending_manager',
            'APPROVED', 'DA_DUYET'                                                 => 'approved',
            'REJECTED', 'TU_CHOI', 'BI_TU_CHOI'                                   => 'rejected',
            'DECLINED', 'PEER_REJECTED', 'DONG_NGHIEP_TU_CHOI'                   => 'declined',
            'CANCELLED', 'DA_HUY'                                                  => 'cancelled',
            'EXPIRED', 'HET_HAN'                                                   => 'expired',
            default                                                                => strtolower($rawStatus),
        };
    }

    /**
     * Format bản ghi YeuCauDoiCa thành JSON theo đúng định dạng các component React kỳ vọng
     */
    public function formatExchangeRequest(YeuCauDoiCa $req): array
    {
        $nguoiGui = $req->nguoiGui;
        $nguoiNhan = $req->nguoiNhan;

        $senderCode = $nguoiGui ? ('NV' . str_pad($nguoiGui->nhan_vien_id, 3, '0', STR_PAD_LEFT)) : 'N/A';
        $recipientCode = $nguoiNhan ? ('NV' . str_pad($nguoiNhan->nhan_vien_id, 3, '0', STR_PAD_LEFT)) : 'N/A';

        $senderRole = $nguoiGui?->roleTag?->ten_role ?? 'Phục vụ';
        $recipientRole = $nguoiNhan?->roleTag?->ten_role ?? 'Phục vụ';

        $reqShift = $this->formatShift($req->caGui);
        $targetShift = ($req->ca_nhan_id && $req->ca_nhan_id > 0) ? $this->formatShift($req->caNhan) : null;
        $exchangeType = $targetShift ? 'swap' : 'cover';

        $statusNormalized = $this->normalizeStatus($req->trang_thai);
        $createdAtStr = $req->created_at ? $req->created_at->format('d/m/Y H:i') : ($req->thoi_gian_duyet ?? 'N/A');

        // Kết quả kiểm tra điều kiện thật (chỉ với yêu cầu còn chờ xử lý; yêu cầu đã xử lý thì lịch đã thay đổi)
        $checks = null;
        if (in_array($statusNormalized, ['pending_peer', 'pending_manager'], true) && $req->caGui && $nguoiNhan) {
            try {
                $caNhanObj = ($req->ca_nhan_id && $req->ca_nhan_id > 0) ? $req->caNhan : null;
                $checks = $this->danhSachKiemTraDoiCa($req->caGui, $nguoiNhan, $caNhanObj);
            } catch (\Throwable $e) {
                $checks = null;
            }
        }

        return [
            'id'                     => 'EX-' . str_pad($req->doi_ca_id, 3, '0', STR_PAD_LEFT),
            'doi_ca_id'              => $req->doi_ca_id,
            // Thông tin người xin đổi (Requester / Sender)
            'requesterId'            => $senderCode,
            'requesterName'          => $nguoiGui?->ho_ten ?? ('Nhân viên #' . $req->nguoi_gui_id),
            'requesterAvatar'        => $nguoiGui?->hinh_anh,
            'requesterRole'          => $senderRole,
            'requesterRoleTag'       => $senderRole,
            'sender_id'              => $senderCode,
            'sender_nhan_vien_id'    => $req->nguoi_gui_id,
            'sender_name'            => $nguoiGui?->ho_ten ?? '',
            'sender_email'           => $nguoiGui?->taiKhoan?->email ?? '',
            'requesterShift'         => $reqShift,
            'shift'                  => $reqShift,
            // Thông tin người nhận đổi (Recipient / Target)
            'targetEmployeeId'       => $recipientCode,
            'targetEmployeeName'     => $nguoiNhan?->ho_ten ?? ('Nhân viên #' . $req->nguoi_nhan_id),
            'targetEmployeeAvatar'   => $nguoiNhan?->hinh_anh,
            'targetEmployeeRole'     => $recipientRole,
            'targetEmployeeRoleTag'  => $recipientRole,
            'targetRoleTag'          => $recipientRole,
            'recipient_id'           => $recipientCode,
            'recipient_nhan_vien_id' => $req->nguoi_nhan_id,
            'recipient_name'         => $nguoiNhan?->ho_ten ?? '',
            'recipient_email'        => $nguoiNhan?->taiKhoan?->email ?? '',
            'targetShift'            => $targetShift,
            // Nội dung & Trạng thái
            'exchangeType'           => $exchangeType,
            'reason'                 => $req->ly_do ?? '',
            'note'                   => $req->ly_do ?? '',
            'status'                 => $statusNormalized,
            'raw_status'             => $req->trang_thai,
            'createdAt'              => $createdAtStr,
            'sent_at'                => $createdAtStr,
            'peerRespondedAt'        => $req->thoi_gian_phan_hoi,
            'approvedAt'             => $req->thoi_gian_duyet ? Carbon::parse($req->thoi_gian_duyet)->format('d/m/Y H:i') : null,
            'managerNote'            => $statusNormalized === 'approved' ? 'Đã duyệt' : ($req->thoi_gian_duyet ? 'Đã xử lý' : ''),
            'rejectReason'           => $statusNormalized === 'rejected' || $statusNormalized === 'declined' ? ($req->thoi_gian_phan_hoi ?? $req->ly_do ?? '') : null,
            'checks'                 => $checks,
            'checksPassed'           => $checks === null ? null : collect($checks)->every(fn($c) => $c['ok']),
        ];
    }

    /**
     * Kiểm tra toàn diện các điều kiện nghiệp vụ đổi ca
     *
     * @param PhanCongCa $caGui Ca làm của người gửi
     * @param NhanVien $nguoiNhan Người nhận ca
     * @param PhanCongCa|null $caNhan Ca làm của người nhận (nếu có hoán đổi 2 chiều)
     * @return array [bool $valid, string|null $error]
     */
    /** Ca đã bắt đầu (hoặc đã kết thúc) tính đến hiện tại */
    private function caDaBatDau(?PhanCongCa $ca): bool
    {
        if (!$ca) {
            return false;
        }
        $ca->loadMissing('caMau');
        $gio = $ca->caMau ? substr($ca->caMau->gio_bat_dau, 0, 8) : '00:00:00';
        $ngay = is_string($ca->ngay_lam) ? substr($ca->ngay_lam, 0, 10) : Carbon::parse($ca->ngay_lam)->format('Y-m-d');
        return Carbon::parse($ngay . ' ' . $gio)->isPast();
    }

    /**
     * Tự chuyển yêu cầu đổi ca còn chờ (đồng nghiệp / quản lý) sang EXPIRED khi ca đã bắt đầu.
     * Trả về số yêu cầu đã xử lý.
     */
    public function tuDongHetHanYeuCau(): int
    {
        $now = Carbon::now();
        $dem = 0;

        $reqs = YeuCauDoiCa::with(['caGui.caMau', 'caNhan.caMau', 'nguoiGui', 'nguoiNhan'])
            ->whereIn('trang_thai', [
                'PENDING_PEER', 'CHO_DONG_NGHIEP', 'WAITING_PEER', 'PENDING_EMPLOYEE',
                'PENDING_MANAGER', 'CHO_QUAN_LY_DUYET', 'WAITING_MANAGER', 'PENDING',
            ])
            ->get();

        foreach ($reqs as $req) {
            $caGui = $req->caGui;
            $caNhan = ($req->ca_nhan_id && $req->ca_nhan_id > 0) ? $req->caNhan : null;
            if (!$this->caDaBatDau($caGui) && !$this->caDaBatDau($caNhan)) {
                continue;
            }

            $choQuanLy = $this->normalizeStatus($req->trang_thai) === 'pending_manager';
            $req->trang_thai = 'EXPIRED';
            $req->save();
            $dem++;

            // Quá hạn hơn 1 ngày (dọn dữ liệu cũ): không gửi thông báo để tránh làm phiền
            $ngay = $caGui ? substr((string) $caGui->ngay_lam, 0, 10) : null;
            if ($ngay && Carbon::parse($ngay)->endOfDay()->lt($now->copy()->subDay())) {
                continue;
            }
            $ngayStr = $ngay ? Carbon::parse($ngay)->format('d/m/Y') : '';

            ThongBaoService::guiChoNhanVien(
                array_filter([$req->nguoi_gui_id, $req->nguoi_nhan_id]),
                'Yêu cầu đổi ca đã hết hạn',
                "Yêu cầu đổi ca ngày {$ngayStr} chưa được xử lý trước giờ bắt đầu ca nên đã tự hết hạn.",
                'shift_exchange',
                '/employees/shift-exchange'
            );
            if ($choQuanLy) {
                ThongBaoService::guiChoQuanLy(
                    'Yêu cầu đổi ca đã hết hạn',
                    "Yêu cầu đổi ca ngày {$ngayStr} giữa " . ($req->nguoiGui->ho_ten ?? 'nhân viên') . ' và ' . ($req->nguoiNhan->ho_ten ?? 'đồng nghiệp') . ' chưa được duyệt và đã tự hết hạn.',
                    'shift_exchange',
                    '/manager/shift-exchange'
                );
            }
        }

        return $dem;
    }

    public function kiemTraDieuKienDoiCa(PhanCongCa $caGui, NhanVien $nguoiNhan, ?PhanCongCa $caNhan = null): array
    {
        // Trả về lỗi đầu tiên theo đúng thứ tự kiểm tra (giữ nguyên hành vi khi tạo / phản hồi / duyệt)
        foreach ($this->danhSachKiemTraDoiCa($caGui, $nguoiNhan, $caNhan) as $check) {
            if (!$check['ok']) {
                return [false, $check['detail']];
            }
        }
        return [true, null];
    }

    /**
     * Danh sách đầy đủ các điều kiện đổi ca kèm kết quả từng mục (không dừng ở lỗi đầu tiên).
     * Dùng để hiển thị "Kiểm tra điều kiện xếp lịch" cho Quản lý và làm nguồn duy nhất cho kiemTraDieuKienDoiCa.
     *
     * @return array<int, array{key:string,label:string,ok:bool,detail:?string}>
     */
    public function danhSachKiemTraDoiCa(PhanCongCa $caGui, NhanVien $nguoiNhan, ?PhanCongCa $caNhan = null): array
    {
        $now = Carbon::now();
        $checks = [];
        $cmGui = $caGui->caMau;
        $ngayLamGui = Carbon::parse($caGui->ngay_lam);
        $gioBatDauGui = $cmGui ? substr($cmGui->gio_bat_dau, 0, 5) : '06:00';
        $dtBatDauGui = Carbon::parse($caGui->ngay_lam . ' ' . $gioBatDauGui);
        $nguoiGui = $caGui->nhanVien;

        // 1. Ca xin đổi chưa diễn ra
        $chuaBatDau = $dtBatDauGui->gt($now);
        $checks[] = [
            'key'    => 'chua_bat_dau',
            'label'  => 'Ca xin đổi chưa bắt đầu',
            'ok'     => $chuaBatDau,
            'detail' => $chuaBatDau ? null : "Ca làm việc ngày {$caGui->ngay_lam} ({$cmGui?->ten_ca}) đã hoặc đang diễn ra, không thể đổi ca.",
        ];

        // 2. Vai trò tương thích
        $vaiTroGuiId = $caGui->nhuCauCa?->role_tag_id ?? $nguoiGui?->role_tag_id;
        $vaiTroNhanId = $nguoiNhan->role_tag_id;
        // Tên vai trò lấy theo đúng mã vai trò của ca (từ nhu cầu ca), không theo hồ sơ người gửi
        $tenRoleGui = ($vaiTroGuiId ? \App\Models\RoleTag::find($vaiTroGuiId)?->ten_role : null)
            ?? $nguoiGui?->roleTag?->ten_role ?? 'vai trò của ca';
        $tenRoleNhan = $nguoiNhan->roleTag?->ten_role ?? 'vai trò khác';
        $dungVaiTro = !($vaiTroGuiId && $vaiTroNhanId && $vaiTroGuiId !== $vaiTroNhanId);
        $checks[] = [
            'key'    => 'vai_tro',
            'label'  => $dungVaiTro ? "Đúng vai trò: cả hai đều là {$tenRoleGui}" : 'Đúng vai trò',
            'ok'     => $dungVaiTro,
            'detail' => $dungVaiTro ? null : "Đồng nghiệp {$nguoiNhan->ho_ten} có vai trò ({$tenRoleNhan}) không tương thích với vai trò yêu cầu của ca ({$tenRoleGui}).",
        ];

        // 3. Người nhận không có ca khác trong ngày
        $trungCaNhan = PhanCongCa::where('nhan_vien_id', $nguoiNhan->nhan_vien_id)
            ->where('ngay_lam', $caGui->ngay_lam)
            ->where('phan_cong_ca_id', '!=', $caNhan?->phan_cong_ca_id ?? 0)
            ->exists();
        $checks[] = [
            'key'    => 'trung_ca_nhan',
            'label'  => 'Người nhận không có ca khác trong ngày',
            'ok'     => !$trungCaNhan,
            'detail' => $trungCaNhan ? "Đồng nghiệp {$nguoiNhan->ho_ten} đã có ca làm việc khác trong ngày {$caGui->ngay_lam}." : null,
        ];

        // 4. Nghỉ tối thiểu 12 giờ (không làm ca tối trước ca sáng hôm sau)
        $restDetail = null;
        $sCodeGui = $this->getShiftCode($cmGui?->ten_ca ?? '', $gioBatDauGui);
        if ($sCodeGui === 'morning') {
            $homTruoc = $ngayLamGui->copy()->subDay()->format('Y-m-d');
            $toiHomTruoc = PhanCongCa::where('nhan_vien_id', $nguoiNhan->nhan_vien_id)
                ->where('ngay_lam', $homTruoc)
                ->whereHas('caMau', function ($q) {
                    $q->where('ten_ca', 'like', '%tối%')
                      ->orWhereTime('gio_bat_dau', '>=', '16:00:00');
                })
                ->exists();
            if ($toiHomTruoc) {
                $restDetail = "Đồng nghiệp {$nguoiNhan->ho_ten} làm ca tối ngày hôm trước ({$homTruoc}), không đảm bảo thời gian nghỉ tối thiểu 12 giờ trước ca sáng ngày {$caGui->ngay_lam}.";
            }
        } elseif ($sCodeGui === 'evening') {
            $homSau = $ngayLamGui->copy()->addDay()->format('Y-m-d');
            $sangHomSau = PhanCongCa::where('nhan_vien_id', $nguoiNhan->nhan_vien_id)
                ->where('ngay_lam', $homSau)
                ->whereHas('caMau', function ($q) {
                    $q->where('ten_ca', 'like', '%sáng%')
                      ->orWhereTime('gio_bat_dau', '<=', '08:00:00');
                })
                ->exists();
            if ($sangHomSau) {
                $restDetail = "Đồng nghiệp {$nguoiNhan->ho_ten} có ca sáng ngày hôm sau ({$homSau}), không đảm bảo thời gian nghỉ tối thiểu 12 giờ sau ca tối ngày {$caGui->ngay_lam}.";
            }
        }
        $checks[] = [
            'key'    => 'nghi_toi_thieu',
            'label'  => 'Nghỉ tối thiểu 12 giờ giữa hai ca',
            'ok'     => $restDetail === null,
            'detail' => $restDetail,
        ];

        // 5. Hoán đổi 2 chiều: ca nhận chưa diễn ra và người xin đổi không trùng ca
        if ($caNhan) {
            $cmNhan = $caNhan->caMau;
            $gioBatDauNhan = $cmNhan ? substr($cmNhan->gio_bat_dau, 0, 5) : '06:00';
            $dtBatDauNhan = Carbon::parse($caNhan->ngay_lam . ' ' . $gioBatDauNhan);
            $caNhanChuaBatDau = $dtBatDauNhan->gt($now);
            $checks[] = [
                'key'    => 'ca_nhan_chua_bat_dau',
                'label'  => 'Ca nhận đổi chưa bắt đầu',
                'ok'     => $caNhanChuaBatDau,
                'detail' => $caNhanChuaBatDau ? null : "Ca nhận ngày {$caNhan->ngay_lam} ({$cmNhan?->ten_ca}) đã hoặc đang diễn ra, không thể đổi ca.",
            ];

            if ($nguoiGui) {
                $trungCaGui = PhanCongCa::where('nhan_vien_id', $nguoiGui->nhan_vien_id)
                    ->where('ngay_lam', $caNhan->ngay_lam)
                    ->where('phan_cong_ca_id', '!=', $caGui->phan_cong_ca_id)
                    ->exists();
                $checks[] = [
                    'key'    => 'trung_ca_gui',
                    'label'  => 'Người xin đổi không có ca khác trong ngày nhận',
                    'ok'     => !$trungCaGui,
                    'detail' => $trungCaGui ? "Người xin đổi {$nguoiGui->ho_ten} đã có ca làm việc khác trong ngày {$caNhan->ngay_lam}." : null,
                ];
            }
        }

        return $checks;
    }

    /**
     * Lấy danh sách đồng nghiệp rảnh ca và đủ điều kiện để gợi ý khi tạo yêu cầu đổi ca
     * (Tối ưu batch preload để loại bỏ N+1 Query nhưng bảo toàn 100% điều kiện nghiệp vụ)
     */
    public function getEligibleCandidates(PhanCongCa $caGui, int $excludeNhanVienId): array
    {
        $now = Carbon::now();
        $cmGui = $caGui->caMau;
        $ngayLamGui = Carbon::parse($caGui->ngay_lam);
        $gioBatDauGui = $cmGui ? substr($cmGui->gio_bat_dau, 0, 5) : '06:00';
        $dtBatDauGui = Carbon::parse($caGui->ngay_lam . ' ' . $gioBatDauGui);

        // 1. Kiểm tra ca đã hoặc đang diễn ra chưa (Nếu đã diễn ra thì không có ứng viên nào hợp lệ)
        if ($dtBatDauGui->lte($now)) {
            return [];
        }

        // Đảm bảo các quan hệ cần thiết của ca gửi đã được nạp
        if (!$caGui->relationLoaded('nhuCauCa')) {
            $caGui->load('nhuCauCa');
        }
        if (!$caGui->relationLoaded('nhanVien')) {
            $caGui->load('nhanVien.roleTag');
        }

        $nguoiGui = $caGui->nhanVien;
        $vaiTroGuiId = $caGui->nhuCauCa?->role_tag_id ?? $nguoiGui?->role_tag_id;

        // Lấy tất cả nhân viên ACTIVE có tài khoản STAFF (loại trừ chính người gửi)
        $allActiveStaff = NhanVien::with(['roleTag', 'taiKhoan'])
            ->where('trang_thai', 'ACTIVE')
            ->where('nhan_vien_id', '!=', $excludeNhanVienId)
            ->whereHas('taiKhoan', function ($q) {
                $q->where('vai_tro', 'STAFF');
            })
            ->get();

        if ($allActiveStaff->isEmpty()) {
            return [];
        }

        // 2. Lọc vai trò tương thích trong bộ nhớ
        $roleCompatibleStaff = $allActiveStaff->filter(function ($nv) use ($vaiTroGuiId) {
            $vaiTroNhanId = $nv->role_tag_id;
            if ($vaiTroGuiId && $vaiTroNhanId && $vaiTroGuiId !== $vaiTroNhanId) {
                return false;
            }
            return true;
        });

        if ($roleCompatibleStaff->isEmpty()) {
            return [];
        }

        $candidateIds = $roleCompatibleStaff->pluck('nhan_vien_id')->toArray();

        // Xác định loại ca và các ngày liên quan cần kiểm tra
        $sCodeGui = $this->getShiftCode($cmGui?->ten_ca ?? '', $gioBatDauGui);
        $homTruoc = $ngayLamGui->copy()->subDay()->format('Y-m-d');
        $homSau = $ngayLamGui->copy()->addDay()->format('Y-m-d');

        $relevantDates = [$caGui->ngay_lam];
        if ($sCodeGui === 'morning') {
            $relevantDates[] = $homTruoc;
        } elseif ($sCodeGui === 'evening') {
            $relevantDates[] = $homSau;
        }

        // 3 & 4. Batch query nạp trước toàn bộ phân công của ứng viên trong các ngày liên quan (1 truy vấn duy nhất)
        $candidateAssignments = PhanCongCa::with('caMau')
            ->whereIn('nhan_vien_id', $candidateIds)
            ->whereIn('ngay_lam', $relevantDates)
            ->get()
            ->groupBy('nhan_vien_id');

        $candidates = [];
        foreach ($roleCompatibleStaff as $nv) {
            $nvId = $nv->nhan_vien_id;
            $shifts = $candidateAssignments->get($nvId, collect());

            // 3. Kiểm tra trùng ca trong ngày của người nhận
            $hasConflictToday = $shifts->contains(function ($pc) use ($caGui) {
                $pcDate = is_string($pc->ngay_lam) ? substr($pc->ngay_lam, 0, 10) : $pc->ngay_lam->format('Y-m-d');
                return $pcDate === $caGui->ngay_lam;
            });

            if ($hasConflictToday) {
                continue;
            }

            // 4. Kiểm tra thời gian nghỉ tối thiểu (>= 12 giờ)
            // Nếu ca gửi là ca Sáng: người nhận không được làm ca Tối hôm trước
            if ($sCodeGui === 'morning') {
                $hasEveningBefore = $shifts->contains(function ($pc) use ($homTruoc) {
                    $pcDate = is_string($pc->ngay_lam) ? substr($pc->ngay_lam, 0, 10) : $pc->ngay_lam->format('Y-m-d');
                    if ($pcDate !== $homTruoc) {
                        return false;
                    }
                    $cm = $pc->caMau;
                    $tenCa = mb_strtolower($cm?->ten_ca ?? '', 'UTF-8');
                    $gioBatDau = $cm?->gio_bat_dau ? substr($cm->gio_bat_dau, 0, 8) : '00:00:00';
                    return str_contains($tenCa, 'tối') || $gioBatDau >= '16:00:00';
                });

                if ($hasEveningBefore) {
                    continue;
                }
            }

            // Nếu ca gửi là ca Tối: người nhận không được làm ca Sáng hôm sau
            if ($sCodeGui === 'evening') {
                $hasMorningAfter = $shifts->contains(function ($pc) use ($homSau) {
                    $pcDate = is_string($pc->ngay_lam) ? substr($pc->ngay_lam, 0, 10) : $pc->ngay_lam->format('Y-m-d');
                    if ($pcDate !== $homSau) {
                        return false;
                    }
                    $cm = $pc->caMau;
                    $tenCa = mb_strtolower($cm?->ten_ca ?? '', 'UTF-8');
                    $gioBatDau = $cm?->gio_bat_dau ? substr($cm->gio_bat_dau, 0, 8) : '00:00:00';
                    return str_contains($tenCa, 'sáng') || ($gioBatDau !== '' && $gioBatDau <= '08:00:00');
                });

                if ($hasMorningAfter) {
                    continue;
                }
            }

            $empCode = 'NV' . str_pad($nv->nhan_vien_id, 3, '0', STR_PAD_LEFT);
            $rName = $nv->roleTag?->ten_role ?? 'Phục vụ';
            $candidates[] = [
                'id'          => $empCode,
                'employeeId'  => $empCode,
                'nhan_vien_id'=> $nv->nhan_vien_id,
                'name'        => $nv->ho_ten,
                'roles'       => [$rName],
                'roleTag'     => $rName,
                'email'       => $nv->taiKhoan?->email ?? '',
                'isEligible'  => true,
            ];
        }

        return $candidates;
    }

    /**
     * Quản lý phê duyệt yêu cầu đổi ca & Cập nhật ma trận phân công bằng Database Transaction
     */
    public function pheDuyetYeuCau(YeuCauDoiCa $req, int $managerTaiKhoanId, ?string $managerNote = null): array
    {
        $statusNorm = $this->normalizeStatus($req->trang_thai);
        if ($statusNorm !== 'pending_manager') {
            return [false, "Yêu cầu đổi ca #{$req->doi_ca_id} hiện không ở trạng thái chờ Quản lý duyệt (Trạng thái hiện tại: {$req->trang_thai})."];
        }

        $caGui = $req->caGui;
        $nguoiGui = $req->nguoiGui;
        $nguoiNhan = $req->nguoiNhan;

        if ($caGui && BangLuongService::ngayThuocKyDaChot($caGui->ngay_lam)) {
            return [false, 'Ca làm việc thuộc kỳ lương đã chốt, không thể phê duyệt (vẫn có thể từ chối).'];
        }

        if (!$caGui) {
            return [false, "Ca làm việc gốc của người gửi (Mã #{$req->ca_gui_id}) không còn tồn tại trên hệ thống."];
        }
        if (!$nguoiNhan) {
            return [false, "Không tìm thấy hồ sơ người nhận ca trên hệ thống."];
        }

        $caNhan = ($req->ca_nhan_id && $req->ca_nhan_id > 0) ? $req->caNhan : null;

        // Kiểm tra lại toàn bộ điều kiện trước khi commit cập nhật
        [$valid, $error] = $this->kiemTraDieuKienDoiCa($caGui, $nguoiNhan, $caNhan);
        if (!$valid) {
            return [false, $error];
        }

        // BẮT ĐẦU TRANSACTION
        DB::beginTransaction();
        try {
            // 1. Cập nhật phân công ca gửi: chuyển sang cho người nhận
            $caGui->nhan_vien_id = $nguoiNhan->nhan_vien_id;
            $caGui->save();

            // 2. Nếu có ca nhận (hoán đổi 2 chiều): chuyển sang cho người gửi
            if ($caNhan && $nguoiGui) {
                $caNhan->nhan_vien_id = $nguoiGui->nhan_vien_id;
                $caNhan->save();
            }

            // 3. Cập nhật trạng thái yêu cầu đổi ca
            $req->trang_thai = 'APPROVED';
            $req->nguoi_duyet_id = $managerTaiKhoanId;
            $req->thoi_gian_duyet = Carbon::now();
            $req->save();

            DB::commit();

            return [true, null];
        } catch (\Exception $e) {
            DB::rollBack();
            return [false, "Lỗi cập nhật lịch làm việc khi phê duyệt đổi ca: " . $e->getMessage()];
        }
    }

    /**
     * Quản lý từ chối yêu cầu đổi ca
     */
    public function tuChoiYeuCau(YeuCauDoiCa $req, int $managerTaiKhoanId, ?string $rejectReason = null): array
    {
        $statusNorm = $this->normalizeStatus($req->trang_thai);
        if ($statusNorm !== 'pending_manager' && $statusNorm !== 'pending_peer') {
            return [false, "Yêu cầu đổi ca #{$req->doi_ca_id} đã được giải quyết trước đó (Trạng thái hiện tại: {$req->trang_thai})."];
        }

        DB::beginTransaction();
        try {
            $req->trang_thai = 'REJECTED';
            $req->nguoi_duyet_id = $managerTaiKhoanId;
            $req->thoi_gian_duyet = Carbon::now();
            if ($rejectReason) {
                $req->thoi_gian_phan_hoi = $rejectReason;
            }
            $req->save();

            DB::commit();
            return [true, null];
        } catch (\Exception $e) {
            DB::rollBack();
            return [false, "Lỗi cập nhật trạng thái từ chối: " . $e->getMessage()];
        }
    }
}

