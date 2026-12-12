<?php

namespace App\Http\Controllers;

use App\Models\ThongBao;
use App\Services\ThongBaoService;
use Illuminate\Http\Request;

class ThongBaoController extends Controller
{
    private function format(ThongBao $t): array
    {
        return [
            'id' => $t->thong_bao_id,
            'title' => $t->tieu_de,
            'content' => $t->noi_dung,
            'type' => $t->loai,
            'link' => $t->duong_dan,
            'created_at' => $t->created_at?->toIso8601String(),
            'is_read' => (bool) $t->da_doc,
            'read_at' => $t->doc_luc?->toIso8601String(),
        ];
    }

    /**
     * GET /api/notifications
     * Không có `page`: 200 thông báo mới nhất (dùng cho chuông).
     * Có `page`: phân trang (per_page mặc định 10, tối đa 50), lọc q, from, to, unread.
     */
    public function index(Request $request)
    {
        $tkId = $request->user()->tai_khoan_id;
        $unreadCount = ThongBao::where('tai_khoan_id', $tkId)->where('da_doc', false)->count();

        $q = ThongBao::where('tai_khoan_id', $tkId)->orderByDesc('thong_bao_id');
        if ($request->boolean('unread')) {
            $q->where('da_doc', false);
        }

        if (!$request->has('page')) {
            return response()->json([
                'status' => true,
                'unread_count' => $unreadCount,
                'data' => $q->limit(200)->get()->map(fn($t) => $this->format($t))->values(),
            ]);
        }

        if ($kw = trim((string) $request->query('q', ''))) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $kw) . '%';
            $q->where(fn($w) => $w->where('tieu_de', 'like', $like)->orWhere('noi_dung', 'like', $like));
        }
        if ($from = $request->query('from')) {
            $q->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $q->whereDate('created_at', '<=', $to);
        }

        $perPage = max(1, min(50, (int) $request->query('per_page', 10)));
        $p = $q->paginate($perPage, ['*'], 'page', max(1, (int) $request->query('page', 1)));

        return response()->json([
            'status' => true,
            'unread_count' => $unreadCount,
            'data' => collect($p->items())->map(fn($t) => $this->format($t))->values(),
            'meta' => [
                'page' => $p->currentPage(),
                'per_page' => $p->perPage(),
                'total' => $p->total(),
                'last_page' => $p->lastPage(),
            ],
        ]);
    }

    public function markRead(Request $request, $id)
    {
        $t = ThongBao::where('tai_khoan_id', $request->user()->tai_khoan_id)->find($id);
        if (!$t) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy thông báo.'], 404);
        }
        $t->update(['da_doc' => true, 'doc_luc' => now()]);
        return response()->json(['status' => true, 'data' => $this->format($t)]);
    }

    public function markAllRead(Request $request)
    {
        ThongBao::where('tai_khoan_id', $request->user()->tai_khoan_id)
            ->where('da_doc', false)
            ->update(['da_doc' => true, 'doc_luc' => now()]);
        return response()->json(['status' => true]);
    }

    /** GET /api/notifications/preferences  (danh mục riêng theo vai trò của tài khoản) */
    public function preferences(Request $request)
    {
        $tk = $request->user();
        $items = [];
        foreach (ThongBaoService::loaiTuyChon($tk->vai_tro) as $type => [$label, $desc]) {
            $items[] = [
                'type' => $type,
                'label' => $label,
                'description' => $desc,
                'email_enabled' => ThongBaoService::emailDuocPhep($tk, $type),
                'mandatory' => false,
            ];
        }
        return response()->json(['status' => true, 'role' => ThongBaoService::vaiTroChuan($tk->vai_tro), 'data' => $items]);
    }

    /** PUT /api/notifications/preferences  { type, email_enabled } */
    public function setPreference(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|string|max:30',
            'email_enabled' => 'required|boolean',
        ]);
        $tk = $request->user();
        $type = ThongBaoService::BI_DANH[$data['type']] ?? $data['type'];

        if (!array_key_exists($type, ThongBaoService::loaiTuyChon($tk->vai_tro))) {
            return response()->json(['status' => false, 'message' => 'Loại thông báo không hợp lệ.'], 422);
        }

        $tat = collect((array) ($tk->tat_email_loai ?? []))
            ->map(fn ($t) => ThongBaoService::BI_DANH[$t] ?? $t)
            ->reject(fn ($t) => $t === $type);
        if (!$data['email_enabled']) {
            $tat->push($type);
        }
        $tk->tat_email_loai = $tat->unique()->values()->all();
        $tk->save();

        return $this->preferences($request);
    }
}
