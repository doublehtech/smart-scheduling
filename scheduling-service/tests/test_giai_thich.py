"""
Unit tests cho phần giải thích kết quả xếp lịch (giai_thich.py) và so sánh "vì sao A mà không phải B"
"""

import unittest

from bo_may_xep_lich import (
    BoMayXepLich,
    CaMauDauVao,
    DuLieuDauVao,
    KhaDungDauVao,
    NghiPhepDauVao,
    NhanVienDauVao,
    NhuCauDauVao,
    PhanCongHienTai,
    RangBuocDauVao,
    SoSanhYeuCauLoi,
    VaiTroDauVao,
)

THU_2 = "2026-11-09"


class TestGiaiThich(unittest.TestCase):

    def setUp(self):
        self.shifts = [
            CaMauDauVao(id=1, code="morning", name="Ca sáng", start_time="06:00", end_time="12:00", duration_hours=6.0),
            CaMauDauVao(id=2, code="afternoon", name="Ca chiều", start_time="12:00", end_time="17:00", duration_hours=5.0),
        ]
        self.roles = [VaiTroDauVao(id=2, name="Pha chế")]
        self.employees = [
            NhanVienDauVao(id=3, code="NV003", name="An", role_tag_id=2),
            NhanVienDauVao(id=4, code="NV004", name="Bình", role_tag_id=2),
            NhanVienDauVao(id=7, code="NV007", name="Chi", role_tag_id=2),
        ]
        self.rang_buoc = [
            RangBuocDauVao(code="MATCH_ROLE_TAG", enabled=True),
            RangBuocDauVao(code="NO_SHIFT_ON_APPROVED_LEAVE", enabled=True),
            RangBuocDauVao(code="PREFER_STAFF_AVAILABILITY", category="SOFT", enabled=True),
        ]

    def du_lieu(self, can: int, kha_dung=None, nghi=None, nhan_vien=None):
        return DuLieuDauVao(
            week_monday=THU_2,
            shifts=self.shifts,
            roles=self.roles,
            employees=nhan_vien or self.employees,
            demands=[NhuCauDauVao(date=THU_2, day_index=0, shift_id=1, role_tag_id=2, required_count=can)],
            availabilities=kha_dung or [],
            approved_leaves=nghi or [],
            constraints=self.rang_buoc,
        )

    def test_01_thieu_nguoi_giai_thich_ly_do(self):
        """Thiếu người: nêu đúng người nghỉ phép và người báo Bận, có gợi ý xử lý"""
        kq = BoMayXepLich(self.du_lieu(
            3,
            kha_dung=[KhaDungDauVao(employee_id=4, day_index=0, shift_id=1, status="BUSY")],
            nghi=[NghiPhepDauVao(employee_id=3, date=THU_2)],
        )).giai()
        self.assertEqual(len(kq.explanations), 1)
        gt = kq.explanations[0]
        self.assertEqual(gt["status"], "THIEU")
        self.assertEqual(gt["missing_count"], 2)
        self.assertEqual([u["employee_id"] for u in gt["chosen"]], [7])
        ly_do = {u["employee_id"]: [l["code"] for l in u["reasons"]] for u in gt["not_chosen"]}
        self.assertIn("NGHI_PHEP", ly_do[3])
        self.assertIn("DANG_KY_BAN", ly_do[4])
        self.assertTrue(all(u["blocked"] for u in gt["not_chosen"]))
        self.assertIn("Thiếu 2/3", gt["summary"])
        self.assertTrue(gt["suggestions"])

    def test_02_chon_nguoi_dang_ky_ranh(self):
        """Đủ người: chọn người đăng ký Rảnh, người còn lại được giải thích là thua điểm ưu tiên"""
        kq = BoMayXepLich(self.du_lieu(
            1,
            kha_dung=[KhaDungDauVao(employee_id=3, day_index=0, shift_id=1, status="AVAILABLE")],
            nhan_vien=self.employees[:2],
        )).giai()
        gt = kq.explanations[0]
        self.assertEqual(gt["status"], "DU")
        self.assertEqual(gt["chosen"][0]["employee_id"], 3)
        self.assertIn("DANG_KY_RANH", [l["code"] for l in gt["chosen"][0]["reasons"]])
        khong_chon = gt["not_chosen"][0]
        self.assertFalse(khong_chon["blocked"])
        self.assertIn("KHONG_DANG_KY_RANH", [l["code"] for l in khong_chon["reasons"]])

    def test_03_so_sanh_a_b_chenh_diem_thuong(self):
        """Vì sao An mà không phải Bình: thay Bình thì mất 100 điểm thưởng đăng ký Rảnh"""
        dl = self.du_lieu(
            1,
            kha_dung=[KhaDungDauVao(employee_id=3, day_index=0, shift_id=1, status="AVAILABLE")],
            nhan_vien=self.employees[:2],
        )
        ss = BoMayXepLich(dl).soSanh(SoSanhYeuCauLoi(
            day_index=0, shift_id=1, role_tag_id=2, chosen_employee_id=3, alternative_employee_id=4))
        self.assertTrue(ss.feasible)
        self.assertEqual(ss.objective_delta, 100)
        self.assertEqual(ss.component_deltas[0].code, "THUONG_DANG_KY_RANH")
        self.assertIn("An tốt hơn", ss.verdict)
        self.assertEqual({(c.employee_id, c.change) for c in ss.changes}, {(4, "THEM"), (3, "BOT")})

    def test_04_so_sanh_b_dang_nghi_phep(self):
        """B nghỉ phép: không thể thay, nêu rõ lý do"""
        dl = self.du_lieu(1, nghi=[NghiPhepDauVao(employee_id=4, date=THU_2)], nhan_vien=self.employees[:2])
        ss = BoMayXepLich(dl).soSanh(SoSanhYeuCauLoi(
            day_index=0, shift_id=1, role_tag_id=2, chosen_employee_id=3, alternative_employee_id=4))
        self.assertFalse(ss.feasible)
        self.assertIn("nghỉ phép", ss.verdict)
        self.assertEqual(ss.alternative_blockers[0].code, "NGHI_PHEP")

    def test_05_so_sanh_theo_lich_dang_ap_dung(self):
        """So sánh với đúng lịch quản lý đang dùng (kể cả khi chỉnh tay chọn Bình)"""
        dl = self.du_lieu(1, nhan_vien=self.employees[:2])
        ss = BoMayXepLich(dl).soSanh(SoSanhYeuCauLoi(
            day_index=0, shift_id=1, role_tag_id=2, chosen_employee_id=4, alternative_employee_id=3,
            current_assignments=[PhanCongHienTai(employee_id=4, day_index=0, shift_id=1, role_tag_id=2)]))
        self.assertTrue(ss.feasible)
        self.assertEqual(ss.objective_delta, 0)
        self.assertIn("ngang điểm", ss.verdict)

    def test_06_diem_thanh_phan_cong_bang_muc_tieu(self):
        """Tổng điểm các thành phần bằng giá trị hàm mục tiêu"""
        kq = BoMayXepLich(self.du_lieu(
            3, kha_dung=[KhaDungDauVao(employee_id=7, day_index=0, shift_id=1, status="AVAILABLE")],
            nghi=[NghiPhepDauVao(employee_id=3, date=THU_2)])).giai()
        tong = sum(t["value"] for t in kq.objective_breakdown)
        self.assertAlmostEqual(tong, kq.objective_value, places=2)
        codes = {t["code"] for t in kq.objective_breakdown}
        self.assertIn("THIEU_NGUOI", codes)


    def test_07_giai_thich_lich_chinh_tay_vi_pham(self):
        """Lịch chỉnh tay xếp người đang nghỉ phép: báo vi phạm, không chấm điểm"""
        dl = self.du_lieu(1, nghi=[NghiPhepDauVao(employee_id=3, date=THU_2)], nhan_vien=self.employees[:2])
        kq = BoMayXepLich(dl).giaiThichLichHienTai([PhanCongHienTai(employee_id=3, day_index=0, shift_id=1, role_tag_id=2)])
        self.assertEqual(kq.hard_violations, 1)
        nguoi = kq.explanations[0].chosen[0]
        self.assertTrue(nguoi.blocked)
        self.assertEqual(nguoi.reasons[0].code, "VI_PHAM_NGHI_PHEP")
        self.assertIsNone(kq.objective_value)

    def test_08_giai_thich_lich_hop_le_co_diem(self):
        """Lịch hợp lệ: có giải thích và điểm từng thành phần"""
        dl = self.du_lieu(1, kha_dung=[KhaDungDauVao(employee_id=3, day_index=0, shift_id=1, status="AVAILABLE")],
                          nhan_vien=self.employees[:2])
        kq = BoMayXepLich(dl).giaiThichLichHienTai([PhanCongHienTai(employee_id=3, day_index=0, shift_id=1, role_tag_id=2)])
        self.assertEqual(kq.hard_violations, 0)
        self.assertEqual(kq.explanations[0].status, "DU")
        self.assertEqual(kq.objective_value, -100)

    def test_09_cli_giai_thich(self):
        """Chế độ dòng lệnh --giai-thich (Laravel dùng khi dịch vụ HTTP không chạy)"""
        import json, os, subprocess, sys
        dl = self.du_lieu(1, nhan_vien=self.employees[:2])
        yc = {"du_lieu": json.loads(dl.model_dump_json()),
              "current_assignments": [{"employee_id": 4, "day_index": 0, "shift_id": 1, "role_tag_id": 2}]}
        thu_muc = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
        kq = subprocess.run([sys.executable, "main.py", "--giai-thich"], input=json.dumps(yc).encode("utf-8"),
                            capture_output=True, cwd=thu_muc, timeout=120)
        self.assertEqual(kq.returncode, 0, kq.stdout.decode("utf-8", "replace"))
        out = json.loads(kq.stdout.decode("utf-8"))
        self.assertEqual(out["explanations"][0]["chosen"][0]["employee_id"], 4)


if __name__ == "__main__":
    unittest.main()
