"""
Module: bo_may_xep_lich.py
Nhiệm vụ: Lớp điều phối BoMayXepLich chạy Solver Google OR-Tools CP-SAT, trích xuất phân công, phát hiện thiếu hụt và tổng hợp thống kê
"""

import time
from typing import Dict, List, Optional, Tuple
from ortools.sat.python import cp_model
from .giai_thich import (
    GiaiThichKetQua,
    KetQuaGiaiThich,
    KetQuaSoSanh,
    PhanCongHienTai,
    NHAN_THANH_PHAN,
    SoSanhYeuCauLoi,
    TEN_NGAY,
    ThanhPhanDiem,
    ThayDoiPhanCong,
)
from .xu_ly_du_lieu import (
    DuLieuDauVao,
    KetQuaXepLich,
    PhanCongDauRa,
    NhuCauThieuDauRa,
    ThongKeDauRa,
)
from .mo_hinh_xep_lich import MoHinhXepLich


class BoMayXepLich:
    """
    Bộ máy xếp lịch tự động thông minh sử dụng thuật toán quy hoạch ràng buộc Google OR-Tools CP-SAT
    """

    def __init__(self, du_lieu: DuLieuDauVao):
        self.du_lieu = du_lieu

    def giai(self) -> KetQuaXepLich:
        """
        Thực hiện toàn bộ quy trình: Khởi tạo mô hình -> Chạy Solver -> Trích xuất kết quả
        """
        thoi_gian_bat_dau = time.time()
        warnings: List[str] = []

        # 1. Kiểm tra tính khả thi cơ bản của dữ liệu
        if not self.du_lieu.shifts:
            return KetQuaXepLich(
                status="FEASIBLE",
                warnings=["Danh sách ca mẫu trống."],
            )

        if not self.du_lieu.demands:
            return KetQuaXepLich(
                status="OPTIMAL",
                warnings=["Không có nhu cầu nhân sự nào cần xếp lịch trong tuần này."],
            )

        active_employees = [nv for nv in self.du_lieu.employees if nv.status.upper() == "ACTIVE"]
        if not active_employees:
            unfilled: List[NhuCauThieuDauRa] = []
            map_ca = {c.id: c.name for c in self.du_lieu.shifts}
            map_vt = {vt.id: vt.name for vt in self.du_lieu.roles}

            for nc in self.du_lieu.demands:
                unfilled.append(
                    NhuCauThieuDauRa(
                        date=nc.date,
                        day_index=nc.day_index,
                        shift_id=nc.shift_id,
                        shift_name=map_ca.get(nc.shift_id),
                        role_tag_id=nc.role_tag_id,
                        role_name=map_vt.get(nc.role_tag_id),
                        required_count=nc.required_count,
                        assigned_count=0,
                        missing_count=nc.required_count,
                    )
                )

            tong_cau = sum(nc.required_count for nc in self.du_lieu.demands)
            return KetQuaXepLich(
                status="FEASIBLE",
                unfilled_demands=unfilled,
                statistics=ThongKeDauRa(
                    total_employees=0,
                    total_shifts_demanded=tong_cau,
                    total_assignments=0,
                    total_unfilled=tong_cau,
                    fulfillment_rate=0.0,
                ),
                warnings=["Không có nhân viên active nào để phân công."],
            )

        # 2. Xây dựng mô hình CP-SAT
        mo_hinh = MoHinhXepLich(self.du_lieu)
        model = mo_hinh.xayDungMoHinh()

        # 3-4. Cấu hình Solver và giải bài toán
        solver, status = self._chayBoGiai(model)
        thoi_gian_chay = round(time.time() - thoi_gian_bat_dau, 3)

        # 5. Xử lý trạng thái kết quả
        if status == cp_model.OPTIMAL:
            trang_thai_chuoi = "OPTIMAL"
        elif status == cp_model.FEASIBLE:
            trang_thai_chuoi = "FEASIBLE"
        elif status == cp_model.INFEASIBLE:
            return KetQuaXepLich(
                status="INFEASIBLE",
                solve_time=thoi_gian_chay,
                warnings=[
                    "Mô hình không tìm thấy bất kỳ phương án nào thỏa mãn các ràng buộc bắt buộc (Hard Constraints)."
                ],
            )
        else:
            return KetQuaXepLich(
                status="UNKNOWN",
                solve_time=thoi_gian_chay,
                warnings=["Bộ giải không thể tìm thấy nghiệm trong thời gian cho phép."],
            )

        # 6. Trích xuất danh sách phân công (Assignments)
        assignments: List[PhanCongDauRa] = []
        for nv in mo_hinh.nhan_viens:
            for d in mo_hinh.cac_ngay:
                date_str = mo_hinh.map_ngay_iso.get(d, f"Day-{d}")
                for c in mo_hinh.ca_maus:
                    for r in mo_hinh.cac_vai_tro:
                        xr_var = mo_hinh.x_role.get((nv.id, d, c.id, r))
                        if xr_var is not None and solver.Value(xr_var) == 1:
                            do_dai_gio = c.duration_hours or round(mo_hinh.thoi_luong_ca_phut[c.id] / 60.0, 2)
                            assignments.append(
                                PhanCongDauRa(
                                    employee_id=nv.id,
                                    employee_code=nv.code,
                                    employee_name=nv.name,
                                    date=date_str,
                                    day_index=d,
                                    shift_id=c.id,
                                    shift_name=c.name,
                                    role_tag_id=r,
                                    hours=do_dai_gio,
                                )
                            )

        # 7. Trích xuất danh sách nhu cầu còn thiếu (Unfilled Demands)
        unfilled_demands: List[NhuCauThieuDauRa] = []
        for nc in self.du_lieu.demands:
            key = (nc.day_index, nc.shift_id, nc.role_tag_id)
            slack_var = mo_hinh.slack.get(key)
            if slack_var is not None:
                so_luong_thieu = solver.Value(slack_var)
                if so_luong_thieu > 0:
                    so_luong_da_gan = nc.required_count - so_luong_thieu
                    shift_obj = mo_hinh.map_ca_mau.get(nc.shift_id)
                    role_name = mo_hinh.map_vai_tro.get(nc.role_tag_id)

                    unfilled_demands.append(
                        NhuCauThieuDauRa(
                            date=nc.date,
                            day_index=nc.day_index,
                            shift_id=nc.shift_id,
                            shift_name=shift_obj.name if shift_obj else None,
                            role_tag_id=nc.role_tag_id,
                            role_name=role_name,
                            required_count=nc.required_count,
                            assigned_count=so_luong_da_gan,
                            missing_count=so_luong_thieu,
                        )
                    )

        # 8. Tính toán thống kê tổng quan
        tong_nhu_cau = sum(nc.required_count for nc in self.du_lieu.demands)
        tong_phan_cong = len(assignments)
        tong_thieu = sum(u.missing_count for u in unfilled_demands)
        ty_le_dap_ung = round((tong_phan_cong / tong_nhu_cau * 100), 2) if tong_nhu_cau > 0 else 100.0

        if tong_thieu > 0:
            warnings.append(
                f"Hệ thống thiếu {tong_thieu} lượt nhân sự so với định biên (tỷ lệ đáp ứng: {ty_le_dap_ung}%)."
            )

        statistics = ThongKeDauRa(
            total_employees=len(active_employees),
            total_shifts_demanded=tong_nhu_cau,
            total_assignments=tong_phan_cong,
            total_unfilled=tong_thieu,
            fulfillment_rate=ty_le_dap_ung,
        )

        # 9. Giải thích kết quả: vì sao đủ / thiếu, vì sao chọn người này, vì sao không chọn người kia
        explanations: List[dict] = []
        if self.du_lieu.explain:
            try:
                giai_thich = GiaiThichKetQua(mo_hinh, *self._docLich(mo_hinh, solver))
                explanations = [g.model_dump() for g in giai_thich.giaiThichTatCa()]
            except Exception as e:  # giải thích lỗi không được làm hỏng kết quả xếp lịch
                warnings.append(f"Không tạo được phần giải thích kết quả: {e}")

        if trang_thai_chuoi == "FEASIBLE":
            warnings.append(
                "Kết quả đạt mức khả thi nhưng chưa chứng minh được là tối ưu (hết thời gian giải); "
                "lời giải thích dựa trên phương án hiện có."
            )

        return KetQuaXepLich(
            status=trang_thai_chuoi,
            objective_value=round(solver.ObjectiveValue(), 2),
            solve_time=thoi_gian_chay,
            assignments=assignments,
            unfilled_demands=unfilled_demands,
            statistics=statistics,
            warnings=warnings,
            objective_breakdown=[t.model_dump() for t in self._diemThanhPhan(mo_hinh, solver)],
            explanations=explanations,
        )

    # ------------------------------------------------------------------ tiện ích giải

    def _chayBoGiai(self, model: cp_model.CpModel, gioi_han_giay: Optional[float] = None):
        """Cấu hình và chạy CP-SAT. Seed cố định để các lần giải (gốc / so sánh) cho kết quả ổn định."""
        solver = cp_model.CpSolver()
        cfg = self.du_lieu.solver_config
        max_time = gioi_han_giay if gioi_han_giay is not None else (cfg.max_time_seconds if cfg else 15.0)
        solver.parameters.max_time_in_seconds = float(max_time)
        solver.parameters.num_search_workers = int(cfg.num_workers if cfg else 4)
        solver.parameters.random_seed = 2026
        if cfg and cfg.log_search_progress:
            solver.parameters.log_search_progress = True
        status = solver.Solve(model)
        return solver, status

    @staticmethod
    def _docLich(mo_hinh: MoHinhXepLich, solver: cp_model.CpSolver):
        """Đọc nghiệm: tập (nv, ngày, ca) được xếp và vai trò được gán cho từng ô"""
        lich = set()
        vai_tro_gan: Dict[Tuple[int, int, int], int] = {}
        for (nv_id, d, c_id, r), var in mo_hinh.x_role.items():
            if solver.Value(var) == 1:
                lich.add((nv_id, d, c_id))
                vai_tro_gan[(nv_id, d, c_id)] = r
        return lich, vai_tro_gan

    @staticmethod
    def _diemThanhPhan(mo_hinh: MoHinhXepLich, solver: cp_model.CpSolver) -> List[ThanhPhanDiem]:
        """Điểm của từng nhóm thành phần trong hàm mục tiêu (phạt dương, thưởng âm)"""
        ket_qua = []
        for nhom, ds in mo_hinh.thanh_phan_muc_tieu.items():
            gia_tri = sum(dau * solver.Value(bt) for dau, bt in ds)
            ket_qua.append(ThanhPhanDiem(code=nhom, label=NHAN_THANH_PHAN.get(nhom, nhom), value=float(gia_tri)))
        return ket_qua

    # ------------------------------------------------------------------ giải thích lịch có sẵn

    def giaiThichLichHienTai(self, phan_cong: List[PhanCongHienTai]) -> KetQuaGiaiThich:
        """Giải thích một lịch đã có (lịch đang áp dụng, có thể đã chỉnh tay) mà không giải lại bài toán."""
        mo_hinh = MoHinhXepLich(self.du_lieu)
        mo_hinh.xayDungMoHinh()
        hop_le = [p for p in phan_cong if (p.employee_id, p.day_index, p.shift_id, p.role_tag_id) in mo_hinh.x_role]
        lich = {(p.employee_id, p.day_index, p.shift_id) for p in hop_le}
        vai_tro_gan = {(p.employee_id, p.day_index, p.shift_id): p.role_tag_id for p in hop_le}
        canh_bao: List[str] = []
        if len(hop_le) < len(phan_cong):
            canh_bao.append(f"Bỏ qua {len(phan_cong) - len(hop_le)} phân công không khớp dữ liệu hiện tại "
                            "(nhân viên nghỉ việc hoặc tài khoản bị khóa, ca/vai trò đã tắt...): các suất đó được tính là còn trống.")

        explanations = GiaiThichKetQua(mo_hinh, lich, vai_tro_gan).giaiThichTatCa()
        vi_pham = sum(1 for g in explanations for u in g.chosen if u.blocked)

        # Chấm điểm lịch này (cố định toàn bộ phân công); lịch vi phạm ràng buộc cứng thì không chấm được
        diem: List[ThanhPhanDiem] = []
        gia_tri: Optional[float] = None
        if vi_pham == 0:
            for key, var in mo_hinh.x_role.items():
                mo_hinh.model.Add(var == (1 if vai_tro_gan.get(key[:3]) == key[3] else 0))
            solver, st = self._chayBoGiai(mo_hinh.model, gioi_han_giay=5.0)
            if st in (cp_model.OPTIMAL, cp_model.FEASIBLE):
                diem = self._diemThanhPhan(mo_hinh, solver)
                gia_tri = round(solver.ObjectiveValue(), 2)
        else:
            canh_bao.append(f"Lịch hiện tại có {vi_pham} phân công vi phạm ràng buộc bắt buộc (thường do chỉnh tay).")

        return KetQuaGiaiThich(explanations=explanations, objective_value=gia_tri, objective_breakdown=diem,
                               hard_violations=vi_pham, warnings=canh_bao)

    # ------------------------------------------------------------------ so sánh A / B

    def soSanh(self, yc: SoSanhYeuCauLoi) -> KetQuaSoSanh:
        """
        Vì sao bộ giải chọn A mà không chọn B cho suất (ngày, ca, vai trò)?
        Giải bài toán gốc, rồi giải lại với điều kiện B làm suất đó và A không làm, so điểm từng thành phần.
        """
        d, s, r = yc.day_index, yc.shift_id, yc.role_tag_id
        a_id, b_id = yc.chosen_employee_id, yc.alternative_employee_id

        goc = MoHinhXepLich(self.du_lieu)
        goc.xayDungMoHinh()
        if yc.current_assignments:
            # Cố định đúng lịch đang áp dụng để chấm điểm (không giải lại)
            dang_ap_dung = {(p.employee_id, p.day_index, p.shift_id, p.role_tag_id) for p in yc.current_assignments}
            for key, var in goc.x_role.items():
                goc.model.Add(var == (1 if key in dang_ap_dung else 0))
        solver_goc, st_goc = self._chayBoGiai(goc.model)
        if yc.current_assignments and st_goc not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
            return KetQuaSoSanh(
                feasible=False,
                verdict="Lịch đang áp dụng vi phạm ràng buộc bắt buộc (có thể do chỉnh tay), nên không chấm điểm để so sánh được.",
                baseline_status="INFEASIBLE", alternative_status="-")
        ten_st = {cp_model.OPTIMAL: "OPTIMAL", cp_model.FEASIBLE: "FEASIBLE", cp_model.INFEASIBLE: "INFEASIBLE"}
        if st_goc not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
            return KetQuaSoSanh(feasible=False, verdict="Bài toán gốc không có nghiệm nên không so sánh được.",
                                baseline_status=ten_st.get(st_goc, "UNKNOWN"), alternative_status="-")

        lich_goc, vai_goc = self._docLich(goc, solver_goc)
        nv_a = goc.map_nhan_vien.get(a_id)
        nv_b = goc.map_nhan_vien.get(b_id)
        ca = goc.map_ca_mau.get(s)
        if nv_a is None or nv_b is None or ca is None or (a_id, d, s, r) not in goc.x_role:
            return KetQuaSoSanh(feasible=False, verdict="Không tìm thấy nhân viên, ca hoặc vai trò cần so sánh.",
                                baseline_status=ten_st[st_goc], alternative_status="-")
        if vai_goc.get((a_id, d, s)) != r:
            return KetQuaSoSanh(feasible=False,
                                verdict=f"Trong kết quả hiện tại, {nv_a.name} không được xếp vào suất này nên không có gì để so sánh.",
                                baseline_status=ten_st[st_goc], alternative_status="-")

        # Lý do ràng buộc cứng của B (theo lịch hiện tại của B) để giải thích nếu không thay được
        giai_thich_goc = GiaiThichKetQua(goc, lich_goc, vai_goc)
        chan_b = giai_thich_goc.lyDoBiChan(nv_b, d, ca, r)

        def giaiPhuongAnThay(muc: int):
            """B làm suất này, A không làm suất này. Mức sắp xếp lại các ô khác:
            1: giữ nguyên mọi ô khác (chỉ đổi A <-> B) -> chính xác, tức thì.
            2: chỉ sắp xếp lại người CÙNG VAI TRÒ trong ngày trước/đang xét/ngày sau -> ít thay đổi.
            3: sắp xếp lại cả tuần (giới hạn thời gian giải)."""
            mh = MoHinhXepLich(self.du_lieu)
            mh.xayDungMoHinh()
            mh.model.Add(mh.x_role[(b_id, d, s, r)] == 1)
            mh.model.Add(mh.x_role[(a_id, d, s, r)] == 0)
            vai_tro_nv = {nv.id: nv.role_tag_id for nv in mh.nhan_viens}
            for key, var in mh.x_role.items():
                gia_tri_goc = 1 if vai_goc.get(key[:3]) == key[3] else 0
                if key in ((a_id, d, s, r), (b_id, d, s, r)):
                    continue
                duoc_doi = (muc == 3) or (
                    muc == 2 and vai_tro_nv.get(key[0]) == nv_a.role_tag_id and abs(key[1] - d) <= 1
                )
                if duoc_doi:
                    mh.model.AddHint(var, gia_tri_goc)  # gợi ý nghiệm gốc để giải nhanh hơn
                else:
                    mh.model.Add(var == gia_tri_goc)
            sv, st = self._chayBoGiai(mh.model)
            return mh, sv, st

        sap_xep_lai = 0
        for muc in (1, 2, 3):
            thay, solver_thay, st_thay = giaiPhuongAnThay(muc)
            if st_thay in (cp_model.OPTIMAL, cp_model.FEASIBLE):
                sap_xep_lai = muc - 1
                break

        if st_thay not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
            ly_do = "; ".join(l.text for l in chan_b) or "vi phạm ràng buộc bắt buộc khi sắp xếp lại cả tuần"
            return KetQuaSoSanh(
                feasible=False,
                verdict=f"Không thể xếp {nv_b.name} thay {nv_a.name}: {ly_do}.",
                baseline_status=ten_st[st_goc], alternative_status=ten_st.get(st_thay, "UNKNOWN"),
                baseline_objective=round(solver_goc.ObjectiveValue(), 2), alternative_blockers=chan_b,
            )

        diem_goc = {t.code: t for t in self._diemThanhPhan(goc, solver_goc)}
        diem_thay = {t.code: t for t in self._diemThanhPhan(thay, solver_thay)}
        chenh = []
        for code in sorted(set(diem_goc) | set(diem_thay)):
            delta = (diem_thay[code].value if code in diem_thay else 0.0) - (diem_goc[code].value if code in diem_goc else 0.0)
            if abs(delta) > 1e-9:
                chenh.append(ThanhPhanDiem(code=code, label=NHAN_THANH_PHAN.get(code, code), value=round(delta, 2)))
        chenh.sort(key=lambda t: -abs(t.value))
        tong = round(solver_thay.ObjectiveValue() - solver_goc.ObjectiveValue(), 2)

        # Những thay đổi phân công khác kéo theo
        lich_thay, _ = self._docLich(thay, solver_thay)
        thay_doi = []
        for key, loai in [(k, "THEM") for k in sorted(lich_thay - lich_goc)] + [(k, "BOT") for k in sorted(lich_goc - lich_thay)]:
            nv = goc.map_nhan_vien.get(key[0])
            c = goc.map_ca_mau.get(key[2])
            thay_doi.append(ThayDoiPhanCong(
                employee_id=key[0], employee_name=nv.name if nv else str(key[0]),
                date=goc.map_ngay_iso.get(key[1], ""), day_name=TEN_NGAY[key[1]],
                shift_name=c.name if c else str(key[2]), change=loai,
            ))

        if tong > 0:
            chinh = "; ".join(f"{t.label}: {'+' if t.value > 0 else ''}{t.value:g}" for t in chenh[:3])
            verdict = (f"Chọn {nv_a.name} tốt hơn: nếu thay bằng {nv_b.name}, tổng điểm phạt tăng {tong:g} "
                       f"(càng thấp càng tốt). Nguyên nhân chính: {chinh}.")
        elif tong == 0:
            verdict = (f"{nv_a.name} và {nv_b.name} ngang điểm: cả hai phương án đều tối ưu như nhau, "
                       f"bộ giải chỉ chọn một trong các phương án tương đương.")
        else:
            verdict = (f"Phương án dùng {nv_b.name} tốt hơn {-tong:g} điểm: kết quả hiện tại chưa tối ưu "
                       f"(bộ giải hết thời gian). Nên chạy lại xếp lịch với thời gian giải dài hơn.")
        if any(t.code in ("LECH_GIO_TRUNG_BINH", "LECH_SO_CA_MUC_TIEU", "CHENH_LECH_TRONG_NHOM") for t in chenh):
            verdict += " " + giai_thich_goc.boiCanhCongBang(nv_a, nv_b, d, s)
        if sap_xep_lai:
            so_khac = len([c for c in thay_doi if c.employee_id not in (a_id, b_id)])
            pham_vi = "người cùng vai trò trong các ngày lân cận" if sap_xep_lai == 1 else "lịch cả tuần"
            verdict += (f" Muốn dùng {nv_b.name} thì không đổi chỗ trực tiếp được"
                        + (f" ({'; '.join(l.text for l in chan_b)})" if chan_b else "")
                        + f", phải sắp xếp lại {pham_vi}: thay đổi thêm {so_khac} ca của người khác.")
            if st_thay != cp_model.OPTIMAL:
                verdict += " (Phương án sắp xếp lại chưa được chứng minh tối ưu, kết luận mang tính gần đúng.)"

        return KetQuaSoSanh(
            feasible=True, verdict=verdict,
            baseline_status=ten_st[st_goc], alternative_status=ten_st[st_thay],
            baseline_objective=round(solver_goc.ObjectiveValue(), 2),
            alternative_objective=round(solver_thay.ObjectiveValue(), 2),
            objective_delta=tong, component_deltas=chenh, alternative_blockers=chan_b, changes=thay_doi,
        )