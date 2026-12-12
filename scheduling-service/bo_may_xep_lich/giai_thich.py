"""
Module: giai_thich.py
Nhiệm vụ: Giải thích kết quả xếp lịch của OR-Tools CP-SAT cho người quản lý.

- Với từng suất (ngày, ca, vai trò): vì sao ĐỦ / vì sao THIẾU người.
- Với từng người được chọn: vì sao được chọn.
- Với từng người cùng vai trò KHÔNG được chọn: vướng ràng buộc cứng nào (không thể xếp),
  hoặc thua ở tiêu chí ưu tiên nào (ràng buộc mềm).
- So sánh "vì sao chọn A mà không chọn B": giải lại bài toán khi ép B vào suất đó, so điểm từng thành phần.

Nguyên tắc: mọi lý do đều kiểm tra lại đúng các ràng buộc và trọng số mà mô hình CP-SAT đang dùng
(cùng cờ bật/tắt, cùng giá trị), nên lời giải thích khớp với quyết định thật của bộ giải.
"""

from typing import Any, Dict, List, Optional, Set, Tuple

from pydantic import BaseModel

from .xu_ly_du_lieu import CaMauDauVao, DuLieuDauVao, KiemTraDuLieu, NhanVienDauVao

def ten_ca(ten: str) -> str:
    """Tên ca hiển thị: thêm chữ "Ca" nếu tên trong database chưa có (vd "sáng" -> "Ca sáng")"""
    ten = (ten or "").strip()
    return ten if ten.lower().startswith("ca ") or ten.lower() == "ca" else f"Ca {ten}"


def gio(phut: float) -> str:
    """Đổi phút sang giờ, làm tròn 1 chữ số (12 / 13,1)"""
    g = round(phut / 60.0, 1)
    return f"{g:g}".replace(".", ",")


TEN_NGAY = ["Thứ 2", "Thứ 3", "Thứ 4", "Thứ 5", "Thứ 6", "Thứ 7", "Chủ nhật"]

# Nhãn dễ hiểu cho từng thành phần của hàm mục tiêu (khớp với themMucTieu trong mo_hinh_xep_lich.py)
NHAN_THANH_PHAN = {
    "THIEU_NGUOI": "Thiếu người so với định biên (100.000 điểm/suất)",
    "NHAN_VIEN_KHONG_CO_CA": "Có nhân viên còn khả dụng nhưng bị 0 ca (5.000 điểm/người)",
    "CHENH_LECH_TRONG_NHOM": "Chênh lệch số ca giữa người nhiều nhất và ít nhất cùng vai trò (800 điểm/ca)",
    "LECH_SO_CA_MUC_TIEU": "Lệch số ca so với mức công bằng của nhóm (300 điểm/ca)",
    "LECH_GIO_TRUNG_BINH": "Lệch giờ làm so với trung bình nhóm (2 điểm/phút)",
    "LECH_CA_CUOI_TUAN": "Chia ca cuối tuần không đều (50 điểm/ca)",
    "THUONG_DANG_KY_RANH": "Thưởng khi xếp đúng ca nhân viên đăng ký Rảnh (-100 điểm/ca)",
}


# ------------------------------- CẤU TRÚC ĐẦU RA -------------------------------

class LyDo(BaseModel):
    code: str
    kind: str  # "HARD" (không thể xếp) | "SOFT" (thua ở tiêu chí ưu tiên) | "POSITIVE" (lý do được chọn) | "INFO"
    text: str


class UngVienGiaiThich(BaseModel):
    employee_id: int
    employee_code: str
    employee_name: str
    chosen: bool
    blocked: bool  # True: vướng ràng buộc cứng, không thể xếp vào suất này
    shifts_in_week: int
    hours_in_week: float
    reasons: List[LyDo] = []


class GiaiThichSuat(BaseModel):
    date: str
    day_index: int
    day_name: str
    shift_id: int
    shift_name: str
    role_tag_id: int
    role_name: Optional[str] = None
    required_count: int
    assigned_count: int
    missing_count: int
    status: str  # "DU" | "THIEU"
    summary: str
    candidates_total: int
    candidates_available: int
    chosen: List[UngVienGiaiThich] = []
    not_chosen: List[UngVienGiaiThich] = []
    suggestions: List[str] = []


class ThanhPhanDiem(BaseModel):
    code: str
    label: str
    value: float


class PhanCongHienTai(BaseModel):
    employee_id: int
    day_index: int
    shift_id: int
    role_tag_id: int


class SoSanhYeuCauLoi(BaseModel):
    """Tham số so sánh: vì sao chọn A (chosen) mà không chọn B (alternative) cho suất (ngày, ca, vai trò)"""
    day_index: int
    shift_id: int
    role_tag_id: int
    chosen_employee_id: int
    alternative_employee_id: int
    # Lịch đang áp dụng (kể cả đã chỉnh tay). Có thì so với đúng lịch này; không có thì giải lại để lấy phương án gốc.
    current_assignments: Optional[List[PhanCongHienTai]] = None


class SoSanhYeuCau(SoSanhYeuCauLoi):
    """Yêu cầu đầy đủ gửi tới POST /api/v1/xep-lich/so-sanh"""
    du_lieu: DuLieuDauVao


class GiaiThichYeuCau(BaseModel):
    """POST /api/v1/xep-lich/giai-thich: giải thích một lịch đã có (kể cả đã chỉnh tay), không giải lại"""
    du_lieu: DuLieuDauVao
    current_assignments: List[PhanCongHienTai] = []


class KetQuaGiaiThich(BaseModel):
    explanations: List[GiaiThichSuat] = []
    objective_value: Optional[float] = None
    objective_breakdown: List[ThanhPhanDiem] = []
    hard_violations: int = 0
    warnings: List[str] = []


class ThayDoiPhanCong(BaseModel):
    employee_id: int
    employee_name: str
    date: str
    day_name: str
    shift_name: str
    change: str  # "THEM" | "BOT"


class KetQuaSoSanh(BaseModel):
    feasible: bool
    verdict: str
    baseline_status: str
    alternative_status: str
    baseline_objective: Optional[float] = None
    alternative_objective: Optional[float] = None
    objective_delta: Optional[float] = None
    component_deltas: List[ThanhPhanDiem] = []
    alternative_blockers: List[LyDo] = []
    changes: List[ThayDoiPhanCong] = []


# ------------------------------- BỘ GIẢI THÍCH -------------------------------

class GiaiThichKetQua:
    """
    Dựng lời giải thích từ mô hình đã giải.
    lich: tập (employee_id, day_index, shift_id) đang được xếp trong nghiệm của bộ giải.
    vai_tro_gan: (employee_id, day_index, shift_id) -> role_tag_id đã gán.
    """

    def __init__(self, mo_hinh: Any, lich: Set[Tuple[int, int, int]], vai_tro_gan: Dict[Tuple[int, int, int], int]):
        self.mh = mo_hinh
        self.lich = lich
        self.vai_tro_gan = vai_tro_gan

        # Cờ và giá trị ràng buộc: đọc đúng như mô hình
        self.bat_dung_vai_tro = mo_hinh.kiemTraRangBuocBat("MATCH_ROLE_TAG")
        self.bat_nghi_phep = mo_hinh.kiemTraRangBuocBat("NO_SHIFT_ON_APPROVED_LEAVE")
        self.bat_uu_tien_ranh = mo_hinh.kiemTraRangBuocBat("PREFER_STAFF_AVAILABILITY")
        self.bat_trung_gio = mo_hinh.kiemTraRangBuocBat("NO_OVERLAP")
        self.bat_so_ca_ngay = mo_hinh.kiemTraRangBuocBat("MAX_SHIFTS_PER_DAY")
        self.so_ca_ngay_toi_da = int(mo_hinh.layGiaTriRangBuoc("MAX_SHIFTS_PER_DAY", 1))
        self.bat_gio_ngay = mo_hinh.kiemTraRangBuocBat("MAX_HOURS_PER_DAY")
        self.phut_ngay_toi_da = int(round(mo_hinh.layGiaTriRangBuoc("MAX_HOURS_PER_DAY", 8.0) * 60))
        self.bat_nghi_toi_thieu = mo_hinh.kiemTraRangBuocBat("MIN_REST_HOURS")
        self.gio_nghi_toi_thieu = mo_hinh.layGiaTriRangBuoc("MIN_REST_HOURS", 12.0)
        self.bat_toi_sang = mo_hinh.kiemTraRangBuocBat("NO_NIGHT_TO_MORNING")
        self.bat_ngay_lien_tiep = mo_hinh.kiemTraRangBuocBat("MAX_CONSECUTIVE_DAYS")
        self.ngay_lien_tiep_toi_da = int(mo_hinh.layGiaTriRangBuoc("MAX_CONSECUTIVE_DAYS", 6))
        self.bat_gio_tuan = mo_hinh.kiemTraRangBuocBat("MAX_HOURS_PER_WEEK")
        self.phut_tuan_toi_da = int(round(mo_hinh.layGiaTriRangBuoc("MAX_HOURS_PER_WEEK", 40.0) * 60))
        self.bat_cong_bang = mo_hinh.kiemTraRangBuocBat("FAIR_WORKING_HOURS")
        self.bat_cuoi_tuan = mo_hinh.kiemTraRangBuocBat("BALANCE_WEEKEND_SHIFTS")

        # Mục tiêu công bằng theo vai trò (giống cách mô hình tính)
        self.muc_tieu_ca: Dict[int, Tuple[int, int]] = {}
        so_nv_role: Dict[int, int] = {}
        for nv in mo_hinh.nhan_viens:
            so_nv_role[nv.role_tag_id] = so_nv_role.get(nv.role_tag_id, 0) + 1
        ca_can_role: Dict[int, int] = {}
        for nc in mo_hinh.du_lieu.demands:
            ca_can_role[nc.role_tag_id] = ca_can_role.get(nc.role_tag_id, 0) + nc.required_count
        phut_can_role: Dict[int, int] = {}
        for nc in mo_hinh.du_lieu.demands:
            phut_can_role[nc.role_tag_id] = phut_can_role.get(nc.role_tag_id, 0) + \
                mo_hinh.thoi_luong_ca_phut.get(nc.shift_id, 300) * nc.required_count
        self.phut_tb_role: Dict[int, int] = {}
        for r, n in so_nv_role.items():
            tong = ca_can_role.get(r, 0)
            self.muc_tieu_ca[r] = (tong // n, (tong + n - 1) // n) if n else (0, 0)
            self.phut_tb_role[r] = phut_can_role.get(r, 0) // n if n else 0

    def boiCanhCongBang(self, nv_a: NhanVienDauVao, nv_b: NhanVienDauVao, d: int, c_id: int) -> str:
        """So sánh số ca / giờ của A và B (chưa tính suất đang xét) với mức công bằng của nhóm"""
        def mo_ta(nv):
            bo_qua = (d, c_id)
            return f"{nv.name} {len(self.caCuaNhanVien(nv.id, bo_qua))} ca / {gio(self.phutTuan(nv.id, bo_qua))} giờ"
        cau = f"Không tính suất này: {mo_ta(nv_a)}; {mo_ta(nv_b)}."
        r = nv_a.role_tag_id
        if self.bat_cong_bang and r in self.muc_tieu_ca:
            lo, hi = self.muc_tieu_ca[r]
            if self.nhomThieuNguoi(r):
                cau += (f" Nhóm {self.tenVaiTro(r)} đang thiếu người (bình quân cần {lo} ca/người/tuần, quá sức một người), "
                        f"nên bộ giải ưu tiên chia đều giờ làm giữa những người còn xếp được.")
            else:
                cau += f" Mức công bằng nhóm {self.tenVaiTro(r)}: {lo}–{hi} ca, trung bình {gio(self.phut_tb_role.get(r, 0))} giờ/người."
        return cau

    def soCaToiDaMotNguoi(self, r: int) -> int:
        """Số ca tối đa một người làm được trong tuần theo các ràng buộc (ca/ngày, giờ/tuần)"""
        toi_da = 7 * (self.so_ca_ngay_toi_da if self.bat_so_ca_ngay else max(1, len(self.mh.ca_maus)))
        if self.bat_gio_tuan:
            ca_ngan_nhat = min((self.mh.thoi_luong_ca_phut[nc.shift_id] for nc in self.mh.du_lieu.demands
                                if nc.role_tag_id == r and nc.shift_id in self.mh.thoi_luong_ca_phut), default=0)
            if ca_ngan_nhat > 0:
                toi_da = min(toi_da, self.phut_tuan_toi_da // ca_ngan_nhat)
        return toi_da

    def nhomThieuNguoi(self, r: int) -> bool:
        """Nhóm vai trò thiếu người: bình quân mỗi người phải làm nhiều ca hơn mức tối đa cho phép"""
        lo, _ = self.muc_tieu_ca.get(r, (0, 0))
        return lo > self.soCaToiDaMotNguoi(r)

    # ---------- tiện ích ----------

    def tenVaiTro(self, r: Optional[int]) -> str:
        return self.mh.map_vai_tro.get(r, f"vai trò #{r}") if r is not None else "chưa có vai trò"

    def caCuaNhanVien(self, nv_id: int, bo_qua: Optional[Tuple[int, int]] = None) -> List[Tuple[int, int]]:
        return sorted((d, c) for (e, d, c) in self.lich if e == nv_id and (d, c) != bo_qua)

    def phutTuan(self, nv_id: int, bo_qua: Optional[Tuple[int, int]] = None) -> int:
        return sum(self.mh.thoi_luong_ca_phut[c] for d, c in self.caCuaNhanVien(nv_id, bo_qua))

    def ngayVaCa(self, d: int, c: CaMauDauVao) -> str:
        return f"{ten_ca(c.name)} {TEN_NGAY[d]}"

    def laToiSang(self, c_truoc: CaMauDauVao, c_sau: CaMauDauVao) -> bool:
        return (c_truoc.code == "evening" or "tối" in c_truoc.name.lower()) and (
            c_sau.code == "morning" or "sáng" in c_sau.name.lower()
        )

    def viPhamNghiGiuaCa(self, c_truoc: CaMauDauVao, c_sau: CaMauDauVao) -> bool:
        if self.bat_nghi_toi_thieu and KiemTraDuLieu.kiemTraCaDemSangSom(c_truoc, c_sau, self.gio_nghi_toi_thieu):
            return True
        return bool(self.bat_toi_sang and self.laToiSang(c_truoc, c_sau))

    # ---------- ràng buộc cứng: vì sao KHÔNG THỂ xếp ----------

    def lyDoBiChan(self, nv: NhanVienDauVao, d: int, c: CaMauDauVao, r: int) -> List[LyDo]:
        """Các ràng buộc cứng ngăn xếp nhân viên vào (ngày d, ca c, vai trò r), xét lịch hiện tại của chính họ."""
        mh = self.mh
        ly_do: List[LyDo] = []
        ngay_iso = mh.map_ngay_iso.get(d)
        ca_khac = self.caCuaNhanVien(nv.id, bo_qua=(d, c.id))

        if self.bat_dung_vai_tro and nv.role_tag_id != r:
            ly_do.append(LyDo(code="SAI_VAI_TRO", kind="HARD",
                              text=f"Không đúng vai trò: là {self.tenVaiTro(nv.role_tag_id)}, suất này cần {self.tenVaiTro(r)}."))
            return ly_do  # khác vai trò thì các lý do khác không còn ý nghĩa

        if self.bat_nghi_phep and ngay_iso and mh.map_nghi_phep.get((nv.id, ngay_iso), False):
            ly_do.append(LyDo(code="NGHI_PHEP", kind="HARD", text=f"Có đơn nghỉ phép đã duyệt ngày {ngay_iso}."))

        if mh.map_kha_dung.get((nv.id, d, c.id), "NONE") == "BUSY":
            ly_do.append(LyDo(code="DANG_KY_BAN", kind="HARD", text=f"Đã đăng ký Bận {self.ngayVaCa(d, c)}."))

        cung_ngay = [mh.map_ca_mau[c2] for (d2, c2) in ca_khac if d2 == d and c2 in mh.map_ca_mau]
        if self.bat_trung_gio:
            for c2 in cung_ngay:
                if KiemTraDuLieu.kiemTraHaiCaTrungGio(c, c2):
                    ly_do.append(LyDo(code="TRUNG_GIO", kind="HARD",
                                      text=f"Đã được xếp {ten_ca(c2.name)} cùng ngày, trùng giờ với {ten_ca(c.name)}."))
        if self.bat_so_ca_ngay and len(cung_ngay) + 1 > self.so_ca_ngay_toi_da:
            ten = ", ".join(ten_ca(c2.name) for c2 in cung_ngay)
            ly_do.append(LyDo(code="VUOT_SO_CA_NGAY", kind="HARD",
                              text=f"Đã có {len(cung_ngay)} ca trong ngày ({ten}), tối đa {self.so_ca_ngay_toi_da} ca/ngày."))
        if self.bat_gio_ngay:
            phut = sum(mh.thoi_luong_ca_phut[c2.id] for c2 in cung_ngay) + mh.thoi_luong_ca_phut[c.id]
            if phut > self.phut_ngay_toi_da:
                ly_do.append(LyDo(code="VUOT_GIO_NGAY", kind="HARD",
                                  text=f"Thêm ca này sẽ thành {gio(phut)} giờ trong ngày, vượt tối đa {gio(self.phut_ngay_toi_da)} giờ."))

        # Nghỉ giữa ca với ngày trước / ngày sau
        for (d2, c2_id) in ca_khac:
            c2 = mh.map_ca_mau.get(c2_id)
            if c2 is None:
                continue
            if d2 == d - 1 and self.viPhamNghiGiuaCa(c2, c):
                ly_do.append(LyDo(code="NGHI_GIUA_CA", kind="HARD",
                                  text=f"Đã làm {self.ngayVaCa(d2, c2)}, không đủ thời gian nghỉ trước {ten_ca(c.name)} hôm sau."))
            if d2 == d + 1 and self.viPhamNghiGiuaCa(c, c2):
                ly_do.append(LyDo(code="NGHI_GIUA_CA", kind="HARD",
                                  text=f"Đã được xếp {self.ngayVaCa(d2, c2)}, không đủ thời gian nghỉ sau {ten_ca(c.name)} hôm trước."))

        if self.bat_gio_tuan:
            tran = min(self.phut_tuan_toi_da, int(round((nv.max_hours_week or 40.0) * 60)))
            phut = self.phutTuan(nv.id, bo_qua=(d, c.id)) + mh.thoi_luong_ca_phut[c.id]
            if phut > tran:
                ly_do.append(LyDo(code="VUOT_GIO_TUAN", kind="HARD",
                                  text=f"Đã xếp {gio(self.phutTuan(nv.id, bo_qua=(d, c.id)))} giờ/tuần; thêm ca này thành {gio(phut)} giờ, vượt giới hạn {gio(tran)} giờ."))

        if self.bat_ngay_lien_tiep and self.ngay_lien_tiep_toi_da < 7:
            ngay_lam = {d2 for (d2, _) in ca_khac} | {d}
            k = self.ngay_lien_tiep_toi_da + 1
            for bat_dau in range(0, 7 - k + 1):
                if all((bat_dau + i) in ngay_lam for i in range(k)):
                    ly_do.append(LyDo(code="VUOT_NGAY_LIEN_TIEP", kind="HARD",
                                      text=f"Sẽ làm {k} ngày liên tiếp, vượt tối đa {self.ngay_lien_tiep_toi_da} ngày."))
                    break
        return ly_do

    # ---------- ràng buộc mềm: lý do ưu tiên ----------

    def trangThaiDangKy(self, nv_id: int, d: int, c_id: int) -> str:
        return self.mh.map_kha_dung.get((nv_id, d, c_id), "NONE")

    def lyDoDuocChon(self, nv: NhanVienDauVao, d: int, c: CaMauDauVao, r: int) -> List[LyDo]:
        ly_do = [LyDo(code="DUNG_VAI_TRO", kind="POSITIVE", text=f"Đúng vai trò {self.tenVaiTro(r)}.")]
        if self.trangThaiDangKy(nv.id, d, c.id) == "AVAILABLE":
            ly_do.append(LyDo(code="DANG_KY_RANH", kind="POSITIVE",
                              text=f"Đã đăng ký Rảnh {self.ngayVaCa(d, c)}" + (" (được cộng điểm ưu tiên)." if self.bat_uu_tien_ranh else ".")))
        else:
            ly_do.append(LyDo(code="KHONG_DANG_KY", kind="INFO",
                              text="Không đăng ký Rảnh ca này nhưng cũng không báo Bận, nên vẫn xếp được."))
        so_ca = len(self.caCuaNhanVien(nv.id))
        phut = self.phutTuan(nv.id)
        tran = min(self.phut_tuan_toi_da, int(round((nv.max_hours_week or 40.0) * 60)))
        ly_do.append(LyDo(code="KHONG_VUONG", kind="POSITIVE",
                          text=f"Không vướng ràng buộc bắt buộc (không nghỉ phép, không trùng ca, đủ giờ nghỉ); tuần này {so_ca} ca, {gio(phut)}/{gio(tran)} giờ."))
        if self.bat_cong_bang and nv.role_tag_id in self.muc_tieu_ca:
            lo, hi = self.muc_tieu_ca[nv.role_tag_id]
            if self.nhomThieuNguoi(nv.role_tag_id):
                ly_do.append(LyDo(code="NHOM_THIEU_NGUOI", kind="POSITIVE",
                                  text=f"Nhóm {self.tenVaiTro(nv.role_tag_id)} đang thiếu người, nên ai còn xếp được (chưa chạm giới hạn giờ, ngày nghỉ) đều được ưu tiên."))
            elif lo <= so_ca <= hi:
                ly_do.append(LyDo(code="CONG_BANG", kind="POSITIVE",
                                  text=f"Số ca tuần ({so_ca}) nằm trong mức công bằng của nhóm {self.tenVaiTro(nv.role_tag_id)} ({lo}–{hi} ca)."))
            elif so_ca < lo:
                ly_do.append(LyDo(code="CONG_BANG", kind="POSITIVE",
                                  text=f"Mới có {so_ca} ca, dưới mức công bằng {lo}–{hi} ca của nhóm, nên được ưu tiên thêm ca."))
        return ly_do

    def lyDoKhongDuocChonMem(self, nv: NhanVienDauVao, d: int, c: CaMauDauVao, r: int,
                             nguoi_duoc_chon: List[NhanVienDauVao], suat_thieu: bool) -> List[LyDo]:
        """Ứng viên xếp được (không vướng ràng buộc cứng) nhưng không được chọn: so tiêu chí ưu tiên với người được chọn."""
        ly_do: List[LyDo] = []
        if suat_thieu:
            ly_do.append(LyDo(code="CHUA_TOI_UU", kind="INFO",
                              text="Có thể xếp nhưng bộ giải chưa xếp: kết quả chưa đạt tối ưu do hết thời gian giải. Hãy chạy lại với thời gian giải dài hơn."))
            return ly_do

        ly_do.append(LyDo(code="DA_DU_NGUOI", kind="SOFT", text="Suất này đã đủ người."))
        dang_ky = self.trangThaiDangKy(nv.id, d, c.id)
        chon_ranh = [p for p in nguoi_duoc_chon if self.trangThaiDangKy(p.id, d, c.id) == "AVAILABLE"]
        if self.bat_uu_tien_ranh and dang_ky != "AVAILABLE" and chon_ranh:
            ten = ", ".join(p.name for p in chon_ranh)
            ly_do.append(LyDo(code="KHONG_DANG_KY_RANH", kind="SOFT",
                              text=f"Không đăng ký Rảnh ca này, còn {ten} có đăng ký Rảnh (mỗi ca xếp đúng nguyện vọng được cộng 100 điểm)."))

        so_ca = len(self.caCuaNhanVien(nv.id))
        if self.bat_cong_bang and nv.role_tag_id in self.muc_tieu_ca:
            lo, hi = self.muc_tieu_ca[nv.role_tag_id]
            it_hon = [p for p in nguoi_duoc_chon if len(self.caCuaNhanVien(p.id)) - 1 < so_ca]
            if so_ca >= hi:
                ly_do.append(LyDo(code="DU_CA_CONG_BANG", kind="SOFT",
                                  text=f"Đã có {so_ca} ca, đạt mức công bằng {lo}–{hi} ca của nhóm; thêm ca sẽ bị phạt lệch công bằng (300 điểm/ca)."))
            elif it_hon:
                ten = ", ".join(f"{p.name} ({len(self.caCuaNhanVien(p.id)) - 1} ca trước khi xếp ca này)" for p in it_hon)
                ly_do.append(LyDo(code="NGUOI_KHAC_IT_CA_HON", kind="SOFT",
                                  text=f"Đang có {so_ca} ca; ưu tiên người ít ca hơn để chia đều: {ten}."))

        if self.bat_cuoi_tuan and d in (5, 6):
            cuoi_tuan = sum(1 for (d2, _) in self.caCuaNhanVien(nv.id) if d2 in (5, 6))
            if cuoi_tuan > 0:
                ly_do.append(LyDo(code="DA_CO_CA_CUOI_TUAN", kind="SOFT",
                                  text=f"Đã có {cuoi_tuan} ca cuối tuần; hệ thống chia đều ca Thứ 7/Chủ nhật."))

        if len(ly_do) == 1:
            ly_do.append(LyDo(code="NGANG_DIEM", kind="INFO",
                              text="Ngang điểm ưu tiên với người được chọn: đây là một trong các phương án tối ưu tương đương. Dùng chức năng so sánh để xem chi tiết."))
        return ly_do

    # ---------- giải thích từng suất ----------

    def thongTinUngVien(self, nv: NhanVienDauVao, chosen: bool, blocked: bool, reasons: List[LyDo]) -> UngVienGiaiThich:
        return UngVienGiaiThich(
            employee_id=nv.id, employee_code=nv.code, employee_name=nv.name,
            chosen=chosen, blocked=blocked,
            shifts_in_week=len(self.caCuaNhanVien(nv.id)),
            hours_in_week=round(self.phutTuan(nv.id) / 60.0, 2),
            reasons=reasons,
        )

    def giaiThichSuat(self, d: int, c_id: int, r: int, can: int) -> Optional[GiaiThichSuat]:
        mh = self.mh
        c = mh.map_ca_mau.get(c_id)
        if c is None:
            return None
        da_chon = [nv for nv in mh.nhan_viens if self.vai_tro_gan.get((nv.id, d, c_id)) == r]
        thieu = max(0, can - len(da_chon))

        # Ứng viên: cùng vai trò (nếu bật đúng vai trò), ngược lại là tất cả nhân viên
        ung_vien = [nv for nv in mh.nhan_viens if (nv.role_tag_id == r or not self.bat_dung_vai_tro)]
        chosen_out: List[UngVienGiaiThich] = []
        not_chosen_out: List[UngVienGiaiThich] = []
        dem_ly_do: Dict[str, int] = {}
        so_xep_duoc = 0

        for nv in da_chon:
            # Lịch chỉnh tay có thể xếp người đang vướng ràng buộc cứng: báo vi phạm thay vì lý do được chọn
            vi_pham = self.lyDoBiChan(nv, d, c, r)
            if vi_pham:
                for l in vi_pham:
                    l.code, l.text = "VI_PHAM_" + l.code, "Vi phạm: " + l.text
                chosen_out.append(self.thongTinUngVien(nv, True, True, vi_pham))
            else:
                chosen_out.append(self.thongTinUngVien(nv, True, False, self.lyDoDuocChon(nv, d, c, r)))
        for nv in ung_vien:
            if nv in da_chon:
                continue
            # Đang làm suất khác cùng ca này (vai trò khác) cũng là một dạng "bận"
            vai_khac = self.vai_tro_gan.get((nv.id, d, c_id))
            chan = self.lyDoBiChan(nv, d, c, r)
            if vai_khac is not None and vai_khac != r:
                chan.insert(0, LyDo(code="DANG_LAM_VAI_TRO_KHAC", kind="HARD",
                                    text=f"Đã được xếp cùng ca này với vai trò {self.tenVaiTro(vai_khac)}."))
            if chan:
                dem_ly_do[chan[0].code] = dem_ly_do.get(chan[0].code, 0) + 1
                not_chosen_out.append(self.thongTinUngVien(nv, False, True, chan))
            else:
                so_xep_duoc += 1
                not_chosen_out.append(self.thongTinUngVien(
                    nv, False, False, self.lyDoKhongDuocChonMem(nv, d, c, r, da_chon, thieu > 0)))

        # Người xếp được đứng trước, rồi tới người bị chặn
        not_chosen_out.sort(key=lambda u: (u.blocked, u.shifts_in_week))
        ten_suat = f"{ten_ca(c.name)} {TEN_NGAY[d]} ({mh.map_ngay_iso.get(d, '')}) - {self.tenVaiTro(r)}"
        tong_ung_vien = len(ung_vien)
        kha_dung = len(da_chon) + so_xep_duoc

        if thieu == 0:
            ten_chon = ", ".join(nv.name for nv in da_chon) or "không ai"
            summary = (f"Đủ {len(da_chon)}/{can} người cho {ten_suat}: chọn {ten_chon}. "
                       f"Nhóm có {tong_ung_vien} người phù hợp vai trò, {kha_dung} người xếp được.")
        else:
            phan = [f"{n} người {NHAN_LY_DO_NGAN.get(code, code)}" for code, n in sorted(dem_ly_do.items(), key=lambda x: -x[1])]
            summary = (f"Thiếu {thieu}/{can} người cho {ten_suat}. Nhóm {self.tenVaiTro(r)} có {tong_ung_vien} người"
                       + (f"; {', '.join(phan)}" if phan else "")
                       + f"; chỉ còn {kha_dung} người xếp được.")
            if tong_ung_vien < can:
                summary += f" Cửa hàng chỉ có {tong_ung_vien} người vai trò này, ít hơn nhu cầu {can}."
            else:
                # Nguyên nhân gốc thường gặp: cả ngày cần nhiều suất hơn số suất nhóm có thể làm
                can_ca_ngay = sum(nc.required_count for nc in mh.du_lieu.demands
                                  if nc.day_index == d and nc.role_tag_id == r)
                ngay_iso = mh.map_ngay_iso.get(d)
                co_mat = [nv for nv in ung_vien
                          if not (self.bat_nghi_phep and ngay_iso and mh.map_nghi_phep.get((nv.id, ngay_iso), False))]
                if self.bat_so_ca_ngay:
                    nang_luc = len(co_mat) * self.so_ca_ngay_toi_da
                    if can_ca_ngay > nang_luc:
                        summary += (f" Nguyên nhân gốc: {TEN_NGAY[d]} cần tổng {can_ca_ngay} suất {self.tenVaiTro(r)} "
                                    f"nhưng chỉ có {len(co_mat)} người đi làm được, mỗi người tối đa {self.so_ca_ngay_toi_da} ca/ngày "
                                    f"(tối đa {nang_luc} suất).")

        return GiaiThichSuat(
            date=mh.map_ngay_iso.get(d, ""), day_index=d, day_name=TEN_NGAY[d],
            shift_id=c_id, shift_name=ten_ca(c.name), role_tag_id=r, role_name=mh.map_vai_tro.get(r),
            required_count=can, assigned_count=len(da_chon), missing_count=thieu,
            status="THIEU" if thieu else "DU", summary=summary,
            candidates_total=tong_ung_vien, candidates_available=kha_dung,
            chosen=chosen_out, not_chosen=not_chosen_out,
            suggestions=self.goiY(dem_ly_do, tong_ung_vien, can) if thieu else [],
        )

    def goiY(self, dem_ly_do: Dict[str, int], tong: int, can: int) -> List[str]:
        goi_y: List[str] = []
        if tong < can:
            goi_y.append("Tuyển thêm hoặc đào tạo thêm người cho vai trò này.")
        if dem_ly_do.get("DANG_KY_BAN"):
            goi_y.append("Mở ca trực mở để nhân viên tự nhận, hoặc liên hệ người đã báo Bận xem có đổi được không.")
        if dem_ly_do.get("NGHI_PHEP"):
            goi_y.append("Có người nghỉ phép: mở ca trực mở hoặc dùng gợi ý người thay ca bằng AI.")
        if dem_ly_do.get("VUOT_GIO_TUAN"):
            goi_y.append("Một số người đã chạm giới hạn giờ/tuần: cân nhắc nâng giới hạn hoặc giảm định biên ca khác.")
        if dem_ly_do.get("TRUNG_GIO") or dem_ly_do.get("VUOT_SO_CA_NGAY") or dem_ly_do.get("VUOT_GIO_NGAY"):
            goi_y.append("Người phù hợp đã được dùng cho ca khác cùng ngày: xem lại định biên các ca trong ngày.")
        if dem_ly_do.get("NGHI_GIUA_CA") or dem_ly_do.get("VUOT_NGAY_LIEN_TIEP"):
            goi_y.append("Vướng quy định nghỉ ngơi (giờ nghỉ giữa ca / số ngày liên tiếp): có thể tạm nới ràng buộc nếu thật cần.")
        if not goi_y:
            goi_y.append("Mở ca trực mở cho suất còn thiếu.")
        return goi_y

    def giaiThichTatCa(self) -> List[GiaiThichSuat]:
        nhom: Dict[Tuple[int, int, int], int] = {}
        for nc in self.mh.du_lieu.demands:
            key = (nc.day_index, nc.shift_id, nc.role_tag_id)
            nhom[key] = nhom.get(key, 0) + nc.required_count
        ket_qua = []
        for (d, c_id, r), can in sorted(nhom.items()):
            if can <= 0:
                continue
            gt = self.giaiThichSuat(d, c_id, r, can)
            if gt is not None:
                ket_qua.append(gt)
        # Suất thiếu lên đầu để quản lý thấy trước
        ket_qua.sort(key=lambda g: (g.status != "THIEU", g.day_index, g.shift_id))
        return ket_qua


NHAN_LY_DO_NGAN = {
    "NGHI_PHEP": "nghỉ phép",
    "DANG_KY_BAN": "đăng ký Bận",
    "TRUNG_GIO": "đã làm ca trùng giờ",
    "VUOT_SO_CA_NGAY": "đã đủ số ca trong ngày",
    "VUOT_GIO_NGAY": "đã đủ giờ trong ngày",
    "NGHI_GIUA_CA": "không đủ giờ nghỉ giữa ca",
    "VUOT_GIO_TUAN": "đã chạm giới hạn giờ/tuần",
    "VUOT_NGAY_LIEN_TIEP": "sẽ vượt số ngày làm liên tiếp",
    "DANG_LAM_VAI_TRO_KHAC": "đang làm vai trò khác cùng ca",
    "SAI_VAI_TRO": "khác vai trò",
}
