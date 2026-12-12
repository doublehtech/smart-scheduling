"""
Dịch vụ Python Scheduling Service cho Smart Scheduling
Sử dụng FastAPI và Google OR-Tools CP-SAT
"""

import sys

# Xử lý chế độ CLI (--solve) độc lập ngay tại đầu file để KHÔNG import FastAPI/AnyIO/asyncio/_overlapped
# Điều này giúp loại bỏ hoàn toàn lỗi Winsock [WinError 10106] khi được gọi từ PHP Process trên Windows
if __name__ == "__main__" and len(sys.argv) > 1 and sys.argv[1] in ("--solve", "--giai-thich", "--so-sanh"):
    import json
    try:
        from bo_may_xep_lich import DuLieuDauVao, BoMayXepLich, GiaiThichYeuCau, SoSanhYeuCau
        input_bytes = sys.stdin.buffer.read()
        input_text = input_bytes.decode("utf-8-sig", errors="replace")
        data_dict = json.loads(input_text)
        if sys.argv[1] == "--giai-thich":
            yc = GiaiThichYeuCau(**data_dict)
            result = BoMayXepLich(yc.du_lieu).giaiThichLichHienTai(yc.current_assignments)
        elif sys.argv[1] == "--so-sanh":
            yc = SoSanhYeuCau(**data_dict)
            result = BoMayXepLich(yc.du_lieu).soSanh(yc)
        else:
            input_obj = DuLieuDauVao(**data_dict)
            solver = BoMayXepLich(input_obj)
            result = solver.giai()
        
        output_json = result.model_dump_json(indent=2)
        sys.stdout.buffer.write(output_json.encode("utf-8"))
        sys.stdout.buffer.flush()
        sys.exit(0)
    except Exception as e:
        err_result = {
            "status": "ERROR",
            "warnings": [f"Lỗi CLI: {str(e)}"],
        }
        err_json = json.dumps(err_result, ensure_ascii=False)
        sys.stdout.buffer.write(err_json.encode("utf-8"))
        sys.stdout.buffer.flush()
        sys.exit(1)

import json
import os
import logging
from typing import Dict, Any
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from bo_may_xep_lich import (
    DuLieuDauVao, KetQuaXepLich, BoMayXepLich, SoSanhYeuCau, KetQuaSoSanh, GiaiThichYeuCau, KetQuaGiaiThich,
)

# Cấu hình logging
logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(name)s: %(message)s",
)
logger = logging.getLogger("scheduling-service")

app = FastAPI(
    title="Smart Scheduling Service (OR-Tools CP-SAT)",
    version="1.0.0",
    description="Dịch vụ giải bài toán phân công lịch làm việc tự động tối ưu cho Smart Scheduling",
)

# Cấu hình CORS: dịch vụ chỉ được Laravel gọi từ phía máy chủ (không qua trình duyệt) nên mặc định
# không mở cho domain nào. Cần mở thì đặt SCHEDULING_CORS_ORIGINS="http://a.com,http://b.com"
app.add_middleware(
    CORSMiddleware,
    allow_origins=[o.strip() for o in os.environ.get("SCHEDULING_CORS_ORIGINS", "").split(",") if o.strip()],
    allow_credentials=False,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.get("/")
@app.get("/health")
def kiemTraTrangThai() -> Dict[str, Any]:
    return {
        "status": "ok",
        "service": "Smart Scheduling Python OR-Tools CP-SAT Service",
        "engine": "Google OR-Tools CP-SAT",
        "version": "1.0.0",
    }


@app.post("/api/v1/xep-lich", response_model=KetQuaXepLich)
def taoLichTuDong(du_lieu: DuLieuDauVao) -> KetQuaXepLich:
    """
    Endpoint nhận dữ liệu từ Laravel, thiết lập mô hình và giải bài toán xếp lịch tối ưu
    """
    try:
        logger.info(
            f"Nhận yêu cầu xếp lịch tuần {du_lieu.week_monday} "
            f"({len(du_lieu.employees)} nhân viên, {len(du_lieu.shifts)} ca, {len(du_lieu.demands)} nhu cầu)"
        )
        bo_may = BoMayXepLich(du_lieu)
        ket_qua = bo_may.giai()
        logger.info(
            f"Hoàn thành giải bài toán tuần {du_lieu.week_monday}: "
            f"Status={ket_qua.status}, Phân công={len(ket_qua.assignments)}, "
            f"Thiếu={len(ket_qua.unfilled_demands)}, Thời gian={ket_qua.solve_time}s"
        )
        return ket_qua
    except Exception as e:
        logger.error(f"Lỗi trong quá trình xếp lịch: {str(e)}", exc_info=True)
        raise HTTPException(status_code=500, detail=f"Lỗi bộ máy xếp lịch: {str(e)}")




@app.post("/api/v1/xep-lich/giai-thich", response_model=KetQuaGiaiThich)
def giaiThichLich(yeu_cau: GiaiThichYeuCau) -> KetQuaGiaiThich:
    """Giải thích lịch đang áp dụng (kể cả đã chỉnh tay): vì sao đủ / thiếu, vì sao chọn / không chọn từng người"""
    try:
        return BoMayXepLich(yeu_cau.du_lieu).giaiThichLichHienTai(yeu_cau.current_assignments)
    except Exception as e:
        logger.error(f"Lỗi khi giải thích lịch: {str(e)}", exc_info=True)
        raise HTTPException(status_code=500, detail=f"Lỗi giải thích lịch: {str(e)}")

@app.post("/api/v1/xep-lich/so-sanh", response_model=KetQuaSoSanh)
def soSanhPhuongAn(yeu_cau: SoSanhYeuCau) -> KetQuaSoSanh:
    """
    Vì sao chọn nhân viên A mà không chọn B cho một suất (ngày, ca, vai trò)?
    Giải lại bài toán khi ép B vào suất đó và so điểm từng thành phần với phương án gốc.
    """
    try:
        bo_may = BoMayXepLich(yeu_cau.du_lieu)
        return bo_may.soSanh(yeu_cau)
    except Exception as e:
        logger.error(f"Lỗi khi so sánh phương án: {str(e)}", exc_info=True)
        raise HTTPException(status_code=500, detail=f"Lỗi so sánh phương án: {str(e)}")

def main():
    import os
    import uvicorn
    # Cổng mặc định 8010; đổi bằng biến môi trường SCHEDULING_PORT
    uvicorn.run("main:app", host="127.0.0.1", port=int(os.environ.get("SCHEDULING_PORT", "8010")), reload=False)


if __name__ == "__main__":
    main()
