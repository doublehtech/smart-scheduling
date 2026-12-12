import test from "node:test";
import assert from "node:assert/strict";
import { validateLeaveReason, validateNote } from "../src/lib/validators.js";
import {
  STATUS_LABELS,
  STATUS_TONES,
  statusOf,
  getCancelEligibility,
  formatSubmittedAt,
} from "../src/pages/employees/leave/leaveHelpers.js";

test("Staff Leave Request Frontend Validation & Helpers", async (t) => {
  await t.test("1. Kiểm tra validateLeaveReason (Bắt buộc, tối đa 200 ký tự)", () => {
    // Rỗng -> lỗi
    const emptyReason = validateLeaveReason("");
    assert.equal(emptyReason.valid, false);

    // Chuỗi hợp lệ tiếng Việt
    const validReason = validateLeaveReason("Tôi có việc gia đình đột xuất cần nghỉ ca này.");
    assert.equal(validReason.valid, true);
    assert.equal(validReason.value, "Tôi có việc gia đình đột xuất cần nghỉ ca này.");

    // Dài hơn 200 ký tự -> lỗi
    const tooLong = validateLeaveReason("A".repeat(201));
    assert.equal(tooLong.valid, false);
  });

  await t.test("2. Kiểm tra validateNote ghi chú thêm", () => {
    const validNote = validateNote("Đã nhờ bạn An trông quán phụ", { required: false, maxLength: 200, label: "Ghi chú" });
    assert.equal(validNote.valid, true);

    const emptyNote = validateNote("", { required: false, maxLength: 200, label: "Ghi chú" });
    assert.equal(emptyNote.valid, true);
  });

  await t.test("3. Kiểm tra tính đủ điều kiện hủy đơn getCancelEligibility", () => {
    // Đơn pending -> Cho phép hủy
    const pendingReq = { status: "pending" };
    assert.equal(getCancelEligibility(pendingReq).canCancel, true);

    // Đơn đã bị từ chối -> Không cho hủy
    const rejectedReq = { status: "rejected" };
    assert.equal(getCancelEligibility(rejectedReq).canCancel, false);

    // Đơn đã hủy -> Không cho hủy lại
    const cancelledReq = { status: "cancelled" };
    assert.equal(getCancelEligibility(cancelledReq).canCancel, false);

    // Đơn đã có người thay thế -> Chặn hủy
    const repReq = { status: "replacement_confirmed" };
    const elRep = getCancelEligibility(repReq);
    assert.equal(elRep.canCancel, false);
    assert.match(elRep.reason, /đã có người thay thế/);
  });

  await t.test("4. Kiểm tra formatSubmittedAt và statusOf", () => {
    const req = {
      status: "PENDING",
      createdAt: "2026-11-05 10:48:00",
    };
    assert.equal(statusOf(req), "pending");
    assert.equal(STATUS_LABELS[statusOf(req)], "Chờ duyệt");
    assert.equal(STATUS_TONES[statusOf(req)], "warning");

    const formattedTime = formatSubmittedAt(req);
    assert.ok(formattedTime.includes("05/11/2026") || formattedTime.includes("10:48"));
  });
});