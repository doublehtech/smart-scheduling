<?php

namespace Tests\Feature;

use App\Models\CaMau;
use App\Models\CaTrong;
use App\Models\ChamCong;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\NhuCauCa;
use App\Models\PhanCongCa;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use App\Models\YeuCauNghi;
use App\Services\AiChatbotService;
use App\Services\ChatbotTimeResolver;
use App\Services\ChatbotToolRegistry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatbotHistoryTest extends TestCase
{
    use RefreshDatabase;

    private NhanVien $lan;

    protected function setUp(): void
    {
        parent::setUp();
        // Thứ Sáu 04/12/2026
        Carbon::setTestNow('2026-12-04 10:00:00');

        $role = RoleTag::create(['ten_role' => 'Phục vụ', 'trang_thai' => 'ACTIVE']);
        $ca = CaMau::create(['ten_ca' => 'Ca Sáng', 'gio_bat_dau' => '07:00:00', 'gio_ket_thuc' => '12:00:00', 'trang_thai' => 'ACTIVE']);
        $ql = TaiKhoan::create(['email' => 'ql@test.com', 'mat_khau' => bcrypt('123456'), 'vai_tro' => 'MANAGER', 'trang_thai' => 'ACTIVE', 'must_change_password' => false]);
        $this->lan = NhanVien::create(['ho_ten' => 'Lê Thị Lan', 'role_tag_id' => $role->role_tag_id, 'loai_hop_dong' => 'PART_TIME', 'muc_luong_gio' => 25000, 'trang_thai' => 'ACTIVE']);

        $lich = LichLamViec::create(['tu_ngay' => '2026-11-16', 'den_ngay' => '2026-11-22', 'trang_thai' => 'CONFIRMED', 'phien_ban' => 1, 'tao_boi' => $ql->tai_khoan_id]);
        // Tuần trước nữa: một ca đúng giờ (trong ân hạn), một ca trễ, một ca vắng
        foreach ([['2026-11-16', '07:03:00'], ['2026-11-17', '07:20:00'], ['2026-11-18', null]] as [$ngay, $gioVao]) {
            $nhuCau = NhuCauCa::create(['ca_mau_id' => $ca->ca_mau_id, 'ngay_lam' => $ngay, 'role_tag_id' => $role->role_tag_id, 'so_luong_can' => $ngay === '2026-11-16' ? 3 : 1]);
            $pc = PhanCongCa::create(['nhu_cau_ca_id' => $nhuCau->nhu_cau_ca_id, 'lich_id' => $lich->lich_id, 'nhan_vien_id' => $this->lan->nhan_vien_id, 'ca_mau_id' => $ca->ca_mau_id, 'ngay_lam' => $ngay, 'trang_thai' => 'CONFIRMED', 'xac_nhan' => 1]);
            if ($gioVao) {
                ChamCong::create(['phan_cong_ca_id' => $pc->phan_cong_ca_id, 'gio_vao' => "{$ngay} {$gioVao}", 'gio_ra' => "{$ngay} 12:00:00", 'trang_thai' => 'On-Time']);
            }
        }
        CaTrong::create(['ca_mau_id' => $ca->ca_mau_id, 'ngay_lam' => '2026-11-19', 'role_tag_id' => $role->role_tag_id, 'so_luong_can' => 1, 'so_luong_da_nhan' => 0, 'trang_thai' => 'CLOSED']);
        // Đơn nghỉ bao trùm cả tuần được hỏi
        YeuCauNghi::create(['nhan_vien_id' => $this->lan->nhan_vien_id, 'tu_ngay' => '2026-11-01', 'den_ngay' => '2026-11-30', 'ly_do' => 'Việc gia đình', 'trang_thai' => 'REJECTED']);
    }

    public static function cumThoiGian(): array
    {
        return [
            ['tuần trước', '2026-11-23', '2026-11-29'],
            ['tuần trước nữa', '2026-11-16', '2026-11-22'],
            ['tuan truoc nua', '2026-11-16', '2026-11-22'],
            ['2 tuần trước', '2026-11-16', '2026-11-22'],
            ['hai tuần trước', '2026-11-16', '2026-11-22'],
            ['3 tuần trước', '2026-11-09', '2026-11-15'],
            ['tuần trước nữa nữa', '2026-11-09', '2026-11-15'],
            ['4 tuần qua', '2026-11-07', '2026-12-04'],
            ['hôm qua', '2026-12-03', '2026-12-03'],
            ['hôm kia', '2026-12-02', '2026-12-02'],
            ['5 ngày trước', '2026-11-29', '2026-11-29'],
            ['thứ 3 tuần trước nữa', '2026-11-17', '2026-11-17'],
            ['thứ năm tuần trước', '2026-11-26', '2026-11-26'],
            ['chủ nhật tuần rồi', '2026-11-29', '2026-11-29'],
            ['tháng trước', '2026-11-01', '2026-11-30'],
            ['tháng trước nữa', '2026-10-01', '2026-10-31'],
            ['3 tháng trước', '2026-09-01', '2026-09-30'],
            ['tháng 9', '2026-09-01', '2026-09-30'],
            ['tháng 10/2026', '2026-10-01', '2026-10-31'],
            ['tuần đầu tháng 11', '2026-11-01', '2026-11-07'],
            ['từ tháng 9 đến tháng 11', '2026-09-01', '2026-11-30'],
            ['từ 1/10 đến 15/10', '2026-10-01', '2026-10-15'],
            ['ngày 5 tháng 10', '2026-10-05', '2026-10-05'],
            ['ngày 15/11/2026', '2026-11-15', '2026-11-15'],
            ['quý trước', '2026-07-01', '2026-09-30'],
            ['năm ngoái', '2025-01-01', '2025-12-31'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cumThoiGian')]
    public function test_resolves_vietnamese_time_phrases(string $cum, string $from, string $to): void
    {
        $p = (new ChatbotTimeResolver())->moc("Ai đi trễ {$cum}?", Carbon::now());

        $this->assertSame([$from, $to], [$p['from'] ?? null, $p['to'] ?? null], $cum);
    }

    public function test_names_are_not_read_as_time(): void
    {
        $resolver = new ChatbotTimeResolver();
        $this->assertNull($resolver->moc('Chị Mai làm ca nào', Carbon::now()));
        $this->assertSame('2026-12-05', $resolver->moc('mai ai làm', Carbon::now())['from']);
        $this->assertCount(2, $resolver->phanTich('So sánh tháng 10 với tháng 11', Carbon::now()));
    }

    private function hoi(string $cauHoi, array $history = []): array
    {
        $service = app(AiChatbotService::class);

        return $service->dispatchBusinessIntentFallback($cauHoi, $service->resolveConversationContext($cauHoi, $history)) ?? [];
    }

    public function test_attendance_two_weeks_ago_uses_grace_period(): void
    {
        $r = $this->hoi('Tuần trước nữa ai đi trễ?');

        $this->assertSame('get_attendance_report', $r['tool']);
        $this->assertSame(1, $r['data']['chi_so']['Đi trễ']);
        $this->assertSame(1, $r['data']['chi_so']['Vắng mặt']);
        $this->assertStringContainsString('16/11/2026 - 22/11/2026', $r['data']['tom_tat']);
    }

    public function test_past_questions_reach_the_right_report(): void
    {
        $cases = [
            'Tuần trước nữa thiếu người ca nào?'       => 'get_staffing_coverage',
            'Ca mở tuần trước nữa thế nào?'            => 'get_open_shift_history',
            'Tháng trước ai nghỉ phép?'                => 'get_leave_report',
            'Lịch làm tuần trước nữa'                  => 'get_schedule_by_range',
            'Tổng kết tháng 11'                        => 'get_period_overview',
            'So sánh tháng 10 với tháng 11'            => 'compare_periods',
            'Lê Thị Lan tháng trước đi làm thế nào?'   => 'get_employee_history',
            'Tôi còn việc gì cần xử lý?'               => 'get_pending_actions',
            'Việc gì cần tôi xử lý'                    => 'get_pending_actions',
        ];
        foreach ($cases as $cauHoi => $tool) {
            $this->assertSame($tool, $this->hoi($cauHoi)['tool'] ?? null, $cauHoi);
        }
    }

    public function test_follow_up_keeps_previous_topic(): void
    {
        $r = $this->hoi('Còn tuần trước nữa thì sao?', [
            ['role' => 'user', 'text' => 'Tuần trước ai đi trễ?'],
            ['role' => 'assistant', 'text' => 'Không có ai đi trễ.'],
        ]);

        $this->assertSame('get_attendance_report', $r['tool']);
        $this->assertSame(1, $r['data']['chi_so']['Đi trễ']);
    }

    public function test_leave_covering_whole_range_is_listed(): void
    {
        $r = app(ChatbotToolRegistry::class)->executeTool('get_leaves_by_range', ['from_date' => '2026-11-16', 'to_date' => '2026-11-22']);

        $this->assertCount(1, $r['data']);
    }

    public function test_every_declared_tool_can_run(): void
    {
        $registry = app(ChatbotToolRegistry::class);
        foreach ($registry->getToolSchemas() as $schema) {
            $result = $registry->executeTool($schema['name'], [
                'query' => 'Lan', 'nhan_vien_id' => $this->lan->nhan_vien_id, 'day_of_week' => 2,
                'date' => '2026-11-16', 'week_monday' => '2026-11-16', 'week1_monday' => '2026-11-16', 'week2_monday' => '2026-11-09',
                'from_date' => '2026-11-01', 'to_date' => '2026-11-30', 'start_date' => '2026-11-16', 'end_date' => '2026-11-22',
                'from_date_1' => '2026-11-01', 'to_date_1' => '2026-11-30', 'from_date_2' => '2026-10-01', 'to_date_2' => '2026-10-31',
            ]);
            $this->assertArrayHasKey('topic', $result, $schema['name']);

            $json = json_encode($result, JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('25000', $json, $schema['name']);

            if ($result['topic'] === 'REPORT') {
                $this->assertNotEmpty(app(AiChatbotService::class)->formatDatabaseResponse($result)['blocks'], $schema['name']);
            }
        }
    }

    public function test_history_questions_pass_guardrails(): void
    {
        $service = app(AiChatbotService::class);
        foreach (['con thang 9?', 'tuần trước nữa thế nào', 'viec can xu ly', 'Hiện có việc gì đang chờ tôi xử lý?'] as $cauHoi) {
            $this->assertFalse($service->isOutOfScopeQuestion($cauHoi), $cauHoi);
        }
        $this->assertFalse($service->isSalaryQuestion('so luong nhan vien thang truoc'));
        $this->assertTrue($service->isSalaryQuestion('luong thang truoc cua Lan'));
        $this->assertTrue($service->isOutOfScopeQuestion('thời tiết hôm qua'));
    }
}
