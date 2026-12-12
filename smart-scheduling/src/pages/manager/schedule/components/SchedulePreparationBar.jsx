import { useState, useEffect } from "react";
import { Link } from "react-router-dom";
import { NoticeBar } from "../../../../components/NoticeKit";

import { getWeeklyStaffAvailability } from "../../../../services/availabilityService";
import { useLiveData } from "../../../../lib/hooks";

export default function SchedulePreparationBar({ weekMonday, fallbackCount = 0 }) {
  const [syncKey, setSyncKey] = useState(0);
  const [prep, setPrep] = useState(null);

  useLiveData(() => {
    setSyncKey((k) => k + 1);
  });

  useEffect(() => {
    let active = true;
    if (!weekMonday) return;
    getWeeklyStaffAvailability(weekMonday)
      .then((data) => {
        if (active) setPrep(data);
      })
      .catch((err) => {
        console.warn("Lỗi tải thông tin khả năng làm việc nhân viên:", err);
        if (active) setPrep(null);
      });

    return () => {
      active = false;
    };
  }, [weekMonday, syncKey]);

  const total = prep?.summary?.totalEmployees ?? fallbackCount;
  const registered = prep?.summary?.registeredCount || 0;
  const unregistered = prep?.summary?.unregisteredCount || 0;

  return (
    <NoticeBar
      label="Tình trạng chuẩn bị"
      message={`${total} nhân viên đang làm việc · ${registered}/${total} đã gửi lịch rảnh${
        unregistered > 0 ? ` (${unregistered} chưa đăng ký)` : ""
      }`}
      badgeTone={unregistered > 0 ? "warning" : "success"}
      badge={unregistered > 0 ? `${unregistered} chưa nộp` : "Đủ lịch"}
      action={
        <Link
          to={weekMonday ? `/manager/availability?week=${weekMonday}` : "/manager/availability"}
          className="font-semibold text-[#0F172A] underline underline-offset-2 hover:text-slate-600"
        >
          Xem khả năng làm việc
        </Link>
      }
    />
  );
}

