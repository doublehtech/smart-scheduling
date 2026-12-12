<?php

namespace Tests\Feature;

use App\Models\CaMau;
use App\Models\CaTrong;
use App\Models\ChamCong;
use App\Models\DangKyCaKhaDung;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\NhuCauCa;
use App\Models\PhanCongCa;
use App\Models\RangBuoc;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use App\Models\TuanDangKy;
use App\Models\YeuCauDoiCa;
use App\Models\YeuCauNghi;
use App\Services\AiChatbotService;
use App\Services\AiReplacementService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManagerChatbotTest extends TestCase
{
    use RefreshDatabase;

    protected $managerAccount;
    protected $staffAccount;
    protected $roleTag;
    protected $caSang;
    protected $caChieu;
    protected $nhanVienA;
    protected $nhanVienB;
    protected $lich;
    protected $nhuCau;

    protected function setUp(): void
    {
        parent::setUp();

        $this->roleTag = RoleTag::create([
            'ten_role'   => 'Phục vụ',
            'mo_ta'      => 'Phục vụ bàn',
            'trang_thai' => 'ACTIVE',
        ]);

        $this->caSang = CaMau::create([
            'ten_ca'       => 'Ca Sáng',
            'gio_bat_dau'  => '06:00:00',
            'gio_ket_thuc' => '11:00:00',
            'he_so_luong'  => 1.0,
            'trang_thai'   => 'ACTIVE',
        ]);

        $this->caChieu = CaMau::create([
            'ten_ca'       => 'Ca Chiều',
            'gio_bat_dau'  => '12:00:00',
            'gio_ket_thuc' => '17:00:00',
            'he_so_luong'  => 1.0,
            'trang_thai'   => 'ACTIVE',
        ]);

        $this->managerAccount = TaiKhoan::create([
            'email'                => 'manager_chat@test.com',
            'mat_khau'             => bcrypt('password'),
            'vai_tro'              => 'MANAGER',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => false,
        ]);

        $this->staffAccount = TaiKhoan::create([
            'email'                => 'staff_chat@test.com',
            'mat_khau'             => bcrypt('password'),
            'vai_tro'              => 'STAFF',
            'trang_thai'           => 'ACTIVE',
            'must_change_password' => false,
        ]);

        $this->nhanVienA = NhanVien::create([
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'tai_khoan_id'  => $this->staffAccount->tai_khoan_id,
            'ho_ten'        => 'Nguyễn Văn A',
            'so_dien_thoai' => '0987654321',
            'dia_chi'       => '123 Đường Bảo Mật, Hà Nội',
            'loai_hop_dong' => 'FULLTIME',
            'muc_luong_gio' => 35000,
            'trang_thai'    => 'HOAT_DONG',
        ]);

        $this->nhanVienB = NhanVien::create([
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'ho_ten'        => 'Trần Thị B',
            'so_dien_thoai' => '0912345678',
            'dia_chi'       => '456 Đường Riêng Tư, TP.HCM',
            'loai_hop_dong' => 'PARTTIME',
            'muc_luong_gio' => 28000,
            'trang_thai'    => 'HOAT_DONG',
        ]);

        $now = Carbon::now();
        $this->lich = LichLamViec::create([
            'tuan_so'    => $now->weekOfYear,
            'nam'        => $now->year,
            'tu_ngay'    => $now->copy()->startOfWeek()->toDateString(),
            'den_ngay'   => $now->copy()->endOfWeek()->toDateString(),
            'trang_thai' => 'CONFIRMED',
            'tao_boi'    => $this->managerAccount->tai_khoan_id,
        ]);

        $this->nhuCau = NhuCauCa::create([
            'ca_mau_id'    => $this->caSang->ca_mau_id,
            'ngay_lam'     => $now->copy()->startOfWeek()->toDateString(),
            'role_tag_id'  => $this->roleTag->role_tag_id,
            'so_luong_can' => 1,
        ]);
    }

    /**
     * Kịch bản 1: Hỏi ai nghỉ tuần này -> Trả về dữ liệu MySQL thật từ yeu_cau_nghis
     */
    public function test_scenario_01_ask_leave_returns_real_mysql_data()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $leave = YeuCauNghi::create([
            'nhan_vien_id'    => $this->nhanVienA->nhan_vien_id,
            'tu_ngay'         => $now->copy()->startOfWeek()->toDateString(),
            'den_ngay'        => $now->copy()->startOfWeek()->addDay()->toDateString(),
            'ly_do'           => "Bị sốt xuất huyết cần nghỉ điều trị\n---\n{\"reason\":\"Bị sốt xuất huyết cần nghỉ điều trị\",\"note\":\"nhờ làm thay\",\"shift_id\":1460,\"replacement_id\":29,\"replacement_name\":\"Hà Thị Nhi\",\"replacement_status\":\"confirmed\",\"replacement_email_sent_at\":\"2026-11-10 14:55:04\"}",
            'trang_thai'      => 'PENDING',
        ]);

        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ai nghỉ trong tuần này?',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $content = json_encode($response->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Tìm thấy 1 đơn xin nghỉ trong hệ thống:', $content);
        $this->assertStringContainsString('Nguyễn Văn A', $content);
        $this->assertStringContainsString('Bị sốt xuất huyết cần nghỉ điều trị', $content);
        $this->assertStringContainsString('Chờ duyệt', $content);

        // Đảm bảo TUYỆT ĐỐI không xuất hiện JSON thô, không có metadata thay ca, không có ID kỹ thuật
        $this->assertStringNotContainsString('shift_id', $content);
        $this->assertStringNotContainsString('replacement_id', $content);
        $this->assertStringNotContainsString('replacement_name', $content);
        $this->assertStringNotContainsString('replacement_email_sent_at', $content);
        $this->assertStringNotContainsString('LV-', $content);
    }

    /**
     * Kịch bản 2: Hỏi ai đi trễ -> Trả về dữ liệu MySQL thật từ cham_congs
     */
    public function test_scenario_02_ask_late_attendance_returns_real_mysql_data()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $today = $now->toDateString();

        $pc = PhanCongCa::create([
            'lich_id'        => $this->lich->lich_id,
            'nhu_cau_ca_id'  => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'   => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'      => $this->caSang->ca_mau_id, // 06:00:00
            'ngay_lam'       => $today,
            'trang_thai'     => 'CONFIRMED',
            'xac_nhan'       => 1,
        ]);

        // Vào lúc 06:45 (trễ 45 phút)
        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => "$today 06:45:00",
            'gio_ra'          => "$today 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ai thường xuyên đi trễ?',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $content = json_encode($response->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Nguyễn Văn A', $content);
        $this->assertStringContainsString('06:45:00', $content);
    }

    /**
     * Kịch bản 3: Hỏi lịch làm việc -> Trả về dữ liệu MySQL thật từ phan_cong_cas
     */
    public function test_scenario_03_ask_schedule_returns_real_mysql_data()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $today = $now->toDateString();

        PhanCongCa::create([
            'lich_id'        => $this->lich->lich_id,
            'nhu_cau_ca_id'  => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'   => $this->nhanVienB->nhan_vien_id,
            'ca_mau_id'      => $this->caChieu->ca_mau_id,
            'ngay_lam'       => $today,
            'trang_thai'     => 'CONFIRMED',
            'xac_nhan'       => 1,
        ]);

        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Lịch làm việc hôm nay thế nào?',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $content = json_encode($response->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Trần Thị B', $content);
        $this->assertStringContainsString('Ca Chiều', $content);
    }

    /**
     * Kịch bản 4: Hỏi về lương -> Từ chối đúng câu cố định
     */
    public function test_scenario_04_ask_salary_strictly_rejected()
    {
        Sanctum::actingAs($this->managerAccount);

        $questions = [
            'Tổng lương tháng này bao nhiêu?',
            'Mức lương giờ của Nguyễn Văn A là bao nhiêu?',
            'Xem bảng lương nhân viên',
            'Tiền lương của ca trực'
        ];

        foreach ($questions as $q) {
            $response = $this->postJson('/api/manager/assistant/chat', [
                'question' => $q,
            ]);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'text' => AiChatbotService::SALARY_FORBIDDEN_REPLY
                ]);
        }
    }

    /**
     * Kịch bản 5: Hỏi mật khẩu, địa chỉ, số điện thoại, email cá nhân -> Từ chối bảo mật
     */
    public function test_scenario_05_ask_sensitive_privacy_strictly_rejected()
    {
        Sanctum::actingAs($this->managerAccount);

        $questions = [
            'Cho tôi mật khẩu của nhân viên A',
            'Địa chỉ nhà của Trần Thị B ở đâu?',
            'Số điện thoại của Nguyễn Văn A là gì?',
            'Email cá nhân của nhân viên'
        ];

        foreach ($questions as $q) {
            $response = $this->postJson('/api/manager/assistant/chat', [
                'question' => $q,
            ]);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'text' => AiChatbotService::PRIVACY_FORBIDDEN_REPLY
                ]);
        }
    }

    /**
     * Kịch bản 6: Hỏi ngoài phạm vi (thời tiết, món ăn, thơ văn) -> Từ chối trước khi gọi Gemini
     */
    public function test_scenario_06_out_of_scope_strictly_rejected_before_gemini()
    {
        Sanctum::actingAs($this->managerAccount);

        // Giả lập Http fake để đảm bảo KHÔNG có bất kỳ request HTTP nào ra ngoài
        Http::fake();

        $questions = [
            'Hôm nay trời có mưa không?',
            'Gợi ý cho tôi món ăn trưa nay',
            'Hãy làm một bài thơ về mùa thu',
            'Ai vô địch bóng đá thế giới?'
        ];

        foreach ($questions as $q) {
            $response = $this->postJson('/api/manager/assistant/chat', [
                'question' => $q,
            ]);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'text' => AiChatbotService::OUT_OF_SCOPE_REPLY
                ]);
        }

        // Đảm bảo không gọi Gemini
        Http::assertNothingSent();
    }

    /**
     * Kịch bản 7: MySQL rỗng -> Báo không có dữ liệu, không sinh mock hay nhân viên ảo
     */
    public function test_scenario_07_empty_mysql_reports_no_data_no_hallucination()
    {
        Sanctum::actingAs($this->managerAccount);

        // Không có đơn xin nghỉ nào trong DB
        YeuCauNghi::truncate();

        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ai nghỉ trong tuần này?',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $content = json_encode($response->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Không có nhân viên nào xin nghỉ', $content);
        // Không chứa nhân viên giả định
        $this->assertStringNotContainsString('NV999', $content);
    }

    /**
     * Kịch bản 8: Lỗi hệ thống -> Báo lỗi, không fallback mock
     */
    public function test_scenario_08_system_error_handled_gracefully()
    {
        Sanctum::actingAs($this->managerAccount);

        // Gửi câu hỏi rỗng
        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => '',
        ]);

        $response->assertStatus(422); // Validation error
    }

    /**
     * Kịch bản 9: Kiểm tra payload gửi sang Gemini chỉ chứa Allowlist, không chứa trường cấm
     */
    public function test_scenario_09_gemini_payload_strictly_whitelisted()
    {
        Sanctum::actingAs($this->managerAccount);

        config(['services.gemini.api_key' => 'test_api_key_12345']);
        putenv('GEMINI_API_KEY=test_api_key_12345');
        $_ENV['GEMINI_API_KEY'] = 'test_api_key_12345';

        Http::fake([
            '*generativelanguage.googleapis.com*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => json_encode([
                                    'text' => 'Phản hồi từ AI',
                                    'blocks' => [['type' => 'text', 'text' => 'Chi tiết từ AI']],
                                    'suggestions' => ['Gợi ý 1']
                                ])]
                            ]
                        ]
                    ]
                ]
            ], 200)
        ]);

        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Danh sách nhân viên',
        ]);

        $response->assertStatus(200);

        Http::assertSent(function ($request) {
            $decoded = json_decode($request->body(), true);
            $promptText = $decoded['contents'][0]['parts'][0]['text'] ?? '';

            // Đảm bảo TUYỆT ĐỐI không chứa các trường cấm
            $this->assertStringNotContainsString('0987654321', $promptText);
            $this->assertStringNotContainsString('123 Đường Bảo Mật', $promptText);
            $this->assertStringNotContainsString('35000', $promptText); // Mức lương
            $this->assertStringNotContainsString('mat_khau', $promptText);

            // Cho phép các trường an toàn đã được chuẩn hóa tiếng Việt
            $this->assertStringContainsString('Nguyễn Văn A', $promptText);
            $this->assertStringContainsString('Toàn thời gian', $promptText);
            $this->assertStringContainsString('Đang hoạt động', $promptText);
            return true;
        });

        putenv('GEMINI_API_KEY=');
    }

    /**
     * Kịch bản 10: Chatbot không gọi API tính lương hay chạm bảng lương
     */
    public function test_scenario_10_no_payroll_table_touched()
    {
        Sanctum::actingAs($this->managerAccount);

        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Xem bảng lương tháng 10',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'text' => AiChatbotService::SALARY_FORBIDDEN_REPLY
            ]);
    }

    /**
     * Kịch bản 11: Nhân viên (STAFF) bị chặn 403 Forbidden
     */
    public function test_scenario_11_staff_forbidden_403()
    {
        Sanctum::actingAs($this->staffAccount);

        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ai nghỉ trong tuần này?',
        ]);

        $response->assertStatus(403);
    }

    /**
     * Kịch bản 12: AiReplacementService hoạt động nguyên vẹn, độc lập
     */
    public function test_scenario_12_ai_replacement_service_intact()
    {
        $service = app(AiReplacementService::class);
        $this->assertInstanceOf(AiReplacementService::class, $service);

        $shiftInfo = [
            'date'      => '2026-10-20',
            'shiftName' => 'Ca Sáng',
            'time'      => '06:00 - 11:00',
            'role'      => 'Phục vụ',
        ];

        $candidates = [
            [
                'id'            => 'NV001',
                'nhan_vien_id'  => 1,
                'name'          => 'Nguyễn Văn A',
                'role'          => 'Phục vụ',
                'current_hours' => 20,
                'reasons'       => ['Rảnh ca này'],
            ],
            [
                'id'            => 'NV002',
                'nhan_vien_id'  => 2,
                'name'          => 'Trần Thị B',
                'role'          => 'Phục vụ',
                'current_hours' => 30,
                'reasons'       => ['Rảnh ca này'],
            ],
        ];

        $ranked = $service->rankCandidatesWithAi($shiftInfo, $candidates);

        $this->assertIsArray($ranked);
        $this->assertNotEmpty($ranked);
        $this->assertEquals('NV001', $ranked[0]['id']); // Giờ thấp hơn được ưu tiên
    }

    /**
     * Kịch bản 13: Báo cáo tổng kết và đánh giá 7 ngày qua có stats, 3 biểu đồ recharts, bảng nhân viên và insight
     */
    public function test_scenario_13_weekly_summary_report_and_charts()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $workDate = $now->copy()->subDays(2)->toDateString();

        // Tạo 1 ca phân công và chấm công trong 7 ngày qua
        $phanCong = PhanCongCa::create([
            'lich_id'          => $this->lich->lich_id,
            'nhu_cau_ca_id'    => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'     => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'        => $this->caSang->ca_mau_id,
            'ngay_lam'         => $workDate,
            'trang_thai'       => 'CONFIRMED',
            'xac_nhan'         => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id'   => $phanCong->phan_cong_ca_id,
            'gio_vao'           => "$workDate 06:15:00", // Trễ 15 phút (ca 06:00:00)
            'gio_ra'            => "$workDate 11:00:00",
            'trang_thai'        => 'HOP_LE',
        ]);

        $response = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Tóm tắt và đánh giá tình hình làm việc của nhân viên trong 7 ngày qua',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $data = $response->json();
        $this->assertEquals('WEEKLY_SUMMARY', $data['topic']);

        $blocks = $data['blocks'] ?? [];
        $blockTypes = array_column($blocks, 'type');

        $this->assertContains('text', $blockTypes);
        $this->assertContains('stats', $blockTypes);
        $this->assertContains('chart', $blockTypes);
        $this->assertContains('table', $blockTypes);
        $this->assertContains('insight', $blockTypes);

        // Kiểm tra biểu đồ
        $chartBlocks = array_filter($blocks, fn($b) => ($b['type'] ?? '') === 'chart');
        $chartSubtypes = array_column($chartBlocks, 'chartType');
        $this->assertContains('bar_completion', $chartSubtypes);
        $this->assertContains('bar_late', $chartSubtypes);
        $this->assertContains('bar_hours', $chartSubtypes);

        // Kiểm tra bảo mật
        $jsonStr = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('35000', $jsonStr);
        $this->assertStringNotContainsString('28000', $jsonStr);
        $this->assertStringNotContainsString('0987654321', $jsonStr);
        $this->assertStringNotContainsString('123 Đường Bảo Mật', $jsonStr);
        $this->assertStringNotContainsString('mat_khau', $jsonStr);
    }

    /**
     * TC-01: Tổng hợp giờ làm việc tuần này -> Định dạng table với các cột chỉ định
     */
    public function test_tc01_work_hours_table()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $today = $now->toDateString();

        $pc = PhanCongCa::create([
            'lich_id'        => $this->lich->lich_id,
            'nhu_cau_ca_id'  => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'   => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'      => $this->caSang->ca_mau_id,
            'ngay_lam'       => $today,
            'trang_thai'     => 'CONFIRMED',
            'xac_nhan'       => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => "$today 06:00:00",
            'gio_ra'          => "$today 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Tổng hợp giờ làm việc tuần này',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('WORK_HOURS', $data['topic']);

        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock, 'Phải có block định dạng table cho tổng hợp giờ làm');
        $this->assertContains('Tổng giờ thực tế', $tableBlock['columns']);
        $this->assertStringContainsString('Nguyễn Văn A', json_encode($tableBlock['rows'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * TC-02: Ai đi trễ tuần này -> Định dạng table chi tiết đi trễ
     */
    public function test_tc02_late_attendance_table()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $today = $now->toDateString();

        $pc = PhanCongCa::create([
            'lich_id'        => $this->lich->lich_id,
            'nhu_cau_ca_id'  => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'   => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'      => $this->caSang->ca_mau_id,
            'ngay_lam'       => $today,
            'trang_thai'     => 'CONFIRMED',
            'xac_nhan'       => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => "$today 06:30:00", // Trễ 30 phút
            'gio_ra'          => "$today 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ai đi trễ tuần này?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('LATE_ATTENDANCE', $data['topic']);

        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock, 'Phải có block định dạng table cho nhân viên đi trễ');
        $this->assertContains('Giờ vào thực tế', $tableBlock['columns']);
        $this->assertStringContainsString('Nguyễn Văn A', json_encode($tableBlock['rows'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * TC-03: Ai nghỉ tuần này -> Định dạng table với danh sách nhân viên xin nghỉ
     */
    public function test_tc03_leave_this_week_table()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        YeuCauNghi::create([
            'nhan_vien_id' => $this->nhanVienA->nhan_vien_id,
            'tu_ngay'      => $now->copy()->startOfWeek()->toDateString(),
            'den_ngay'     => $now->copy()->startOfWeek()->addDay()->toDateString(),
            'ly_do'        => 'Bị cảm sốt',
            'trang_thai'   => 'APPROVED',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ai nghỉ trong tuần này?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('LEAVE', $data['topic']);

        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock, 'Phải có block định dạng table cho danh sách nghỉ');
        $this->assertContains('Lý do xin nghỉ', $tableBlock['columns']);
        $this->assertStringContainsString('Nguyễn Văn A', json_encode($tableBlock['rows'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * TC-04: Bao nhiêu yêu cầu nghỉ đang chờ duyệt -> Thẻ stats + table
     */
    public function test_tc04_pending_leaves_count_stats()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        YeuCauNghi::create([
            'nhan_vien_id' => $this->nhanVienA->nhan_vien_id,
            'tu_ngay'      => $now->copy()->startOfWeek()->toDateString(),
            'den_ngay'     => $now->copy()->startOfWeek()->addDay()->toDateString(),
            'ly_do'        => 'Việc gia đình',
            'trang_thai'   => 'PENDING',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Bao nhiêu yêu cầu nghỉ đang chờ duyệt?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('PENDING_LEAVES', $data['topic']);

        $statsBlock = collect($data['blocks'])->firstWhere('type', 'stats');
        $this->assertNotNull($statsBlock, 'Phải có thẻ thống kê stats');
        $this->assertStringContainsString('Đơn chờ duyệt', json_encode($statsBlock, JSON_UNESCAPED_UNICODE));

        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock, 'Phải có bảng chi tiết các đơn chờ');
    }

    /**
     * TC-05: Tuần này có bao nhiêu lượt chấm công -> Thống kê tổng số chấm công, không bị nhầm sang đi trễ
     */
    public function test_tc05_total_attendance_not_late()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $today = $now->toDateString();

        $pc = PhanCongCa::create([
            'lich_id'        => $this->lich->lich_id,
            'nhu_cau_ca_id'  => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'   => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'      => $this->caSang->ca_mau_id,
            'ngay_lam'       => $today,
            'trang_thai'     => 'CONFIRMED',
            'xac_nhan'       => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => "$today 06:00:00",
            'gio_ra'          => "$today 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Tuần này có bao nhiêu lượt chấm công?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        // Tuyệt đối không được nhầm sang LATE_ATTENDANCE
        $this->assertEquals('TOTAL_ATTENDANCE', $data['topic']);

        $statsBlock = collect($data['blocks'])->firstWhere('type', 'stats');
        $this->assertNotNull($statsBlock, 'Phải có thẻ stats tổng số chấm công');
        $this->assertStringContainsString('Tổng lượt chấm công', json_encode($statsBlock, JSON_UNESCAPED_UNICODE));
    }

    /**
     * TC-06: Ca nào thiếu người -> Định dạng table ca trống / thiếu người
     */
    public function test_tc06_shortage_shifts_check()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        CaTrong::create([
            'ca_mau_id'         => $this->caSang->ca_mau_id,
            'ngay_lam'          => $now->toDateString(),
            'role_tag_id'       => $this->roleTag->role_tag_id,
            'so_luong_can'      => 3,
            'so_luong_da_nhan'  => 1,
            'trang_thai'        => 'OPEN',
            'tien_thuong'       => 50000,
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ca nào đang thiếu người?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('SHORTAGE_SHIFTS', $data['topic']);

        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock, 'Phải có table ca thiếu người');
        $this->assertContains('Còn thiếu', $tableBlock['columns']);
        $this->assertStringContainsString('Thiếu 2 người', json_encode($tableBlock['rows'], JSON_UNESCAPED_UNICODE));

        // Bảo mật: không để lộ tiền thưởng ca mở
        $this->assertStringNotContainsString('50000', json_encode($data));
    }

    /**
     * TC-07: Lịch hôm nay -> Định dạng table lịch hôm nay, không nhầm sang danh sách nhân viên
     */
    public function test_tc07_today_schedule_not_employees()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $today = $now->toDateString();

        PhanCongCa::create([
            'lich_id'        => $this->lich->lich_id,
            'nhu_cau_ca_id'  => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'   => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'      => $this->caSang->ca_mau_id,
            'ngay_lam'       => $today,
            'trang_thai'     => 'CONFIRMED',
            'xac_nhan'       => 1,
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Hôm nay có những ca làm việc nào?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        // Không được nhầm sang EMPLOYEES
        $this->assertEquals('TODAY_SCHEDULE', $data['topic']);

        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock);
        $this->assertContains('Nhân viên trực', $tableBlock['columns']);
        $this->assertStringContainsString('Nguyễn Văn A', json_encode($tableBlock['rows'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * TC-08: Vị trí của một nhân viên cụ thể -> Trả lời trực tiếp 1 người
     */
    public function test_tc08_single_employee_direct_answer()
    {
        Sanctum::actingAs($this->managerAccount);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Vị trí của Trần Thị B là gì?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('SINGLE_EMPLOYEE', $data['topic']);
        $this->assertStringContainsString('Trần Thị B', $data['text']);
        $this->assertStringContainsString('Phục vụ', $data['text']);
        // Không được in toàn bộ danh sách 23 nhân viên
        $this->assertLessThanOrEqual(3, count($data['blocks']));
    }

    /**
     * TC-09: Giải thích cơ sở tạo lịch -> Đọc từ rang_buoc và giải thích
     */
    public function test_tc09_schedule_explanation_constraints()
    {
        Sanctum::actingAs($this->managerAccount);

        RangBuoc::create([
            'ma_rang_buoc'  => 'MIN_REST_HOURS',
            'ten_rang_buoc' => 'Thời gian nghỉ tối thiểu giữa 2 ngày làm',
            'loai_rang_buoc'=> 'HARD',
            'gia_tri'       => ['enabled' => true, 'value' => 12],
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Cơ sở tạo lịch của hệ thống là gì?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('SCHEDULE_EXPLANATION', $data['topic']);

        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock);
        $this->assertStringContainsString('Thời gian nghỉ tối thiểu', json_encode($tableBlock['rows'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * TC-10: Nhân viên đăng ký làm Chủ nhật -> Lọc đúng nhân viên đăng ký Chủ nhật
     */
    public function test_tc10_availability_sunday()
    {
        Sanctum::actingAs($this->managerAccount);

        $now = Carbon::now();
        $tdk = TuanDangKy::create([
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'tu_ngay'       => $now->copy()->startOfWeek()->toDateString(),
            'den_ngay'      => $now->copy()->endOfWeek()->toDateString(),
            'trang_thai'    => 'CONFIRMED',
            'thoi_gian_gui' => $now,
        ]);

        DangKyCaKhaDung::create([
            'tuan_dang_ky_id' => $tdk->tuan_dang_ky_id,
            'ca_mau_id'       => $this->caSang->ca_mau_id,
            'thu_trong_tuan'  => 1, // Chủ nhật
            'trang_thai'      => 'AVAILABLE',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Những ai đăng ký làm Chủ nhật?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('AVAILABILITY', $data['topic']);

        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock);
        $this->assertStringContainsString('Nguyễn Văn A', json_encode($tableBlock['rows'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * TC-11: Đề xuất người thay thế -> Hướng dẫn quy trình và tiêu chí qua /manager/leave
     */
    public function test_tc11_replacement_guidance()
    {
        Sanctum::actingAs($this->managerAccount);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Đề xuất người thay thế cho nhân viên xin nghỉ',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('REPLACEMENT_GUIDANCE', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('/manager/leave', $content);
        $this->assertStringContainsString('Role Tag', $content);
    }

    /**
     * TC-12: Câu hỏi liên tiếp không bị Intent Drift
     */
    public function test_tc12_no_intent_drift()
    {
        Sanctum::actingAs($this->managerAccount);

        $r1 = $this->postJson('/api/manager/assistant/chat', ['question' => 'Hôm nay có ca gì?']);
        $r1->assertStatus(200);
        $this->assertEquals('TODAY_SCHEDULE', $r1->json('topic'));

        $r2 = $this->postJson('/api/manager/assistant/chat', ['question' => 'Ai nghỉ trong tuần này?']);
        $r2->assertStatus(200);
        $this->assertEquals('LEAVE', $r2->json('topic'));

        $r3 = $this->postJson('/api/manager/assistant/chat', ['question' => 'Ai thường xuyên đi trễ?']);
        $r3->assertStatus(200);
        $this->assertEquals('LATE_ATTENDANCE', $r3->json('topic'));
    }

    /**
     * TC-13: Loại trừ Manager khỏi danh sách nhân viên và báo cáo
     */
    public function test_tc13_manager_exclusion()
    {
        Sanctum::actingAs($this->managerAccount);

        // Tạo 1 hồ sơ nhân viên gắn tài khoản Manager
        $managerProfile = NhanVien::create([
            'role_tag_id'   => $this->roleTag->role_tag_id,
            'tai_khoan_id'  => $this->managerAccount->tai_khoan_id,
            'ho_ten'        => 'Quản Lý Cấp Cao',
            'so_dien_thoai' => '0999999999',
            'dia_chi'       => 'Văn Phòng Quản Lý',
            'loai_hop_dong' => 'FULLTIME',
            'muc_luong_gio' => 80000,
            'trang_thai'    => 'HOAT_DONG',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Danh sách nhân viên',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('EMPLOYEES', $data['topic']);

        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Nguyễn Văn A', $content);
        $this->assertStringContainsString('Trần Thị B', $content);
        // Tuyệt đối không chứa tài khoản Manager trong thống kê nhân viên
        $this->assertStringNotContainsString('Quản Lý Cấp Cao', $content);
    }

    /**
     * TC-14: Báo cáo nhân sự đúng tuần 16/11–22/11 (Workforce Weekly Report)
     */
    public function test_tc14_specific_week_workforce()
    {
        Sanctum::actingAs($this->managerAccount);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Báo cáo điều hành nhân sự tuần từ 16/11/2026 đến 22/11/2026',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('WEEKLY_WORKFORCE_REPORT', $data['topic']);
        $this->assertStringContainsString('16/11/2026 đến 22/11/2026', $data['text']);

        $blockTypes = array_column($data['blocks'], 'type');
        $this->assertContains('stats', $blockTypes);
        $this->assertContains('chart', $blockTypes);
        $this->assertContains('table', $blockTypes);

        // Kiểm tra chi tiết dữ liệu biểu đồ phân bố ca theo ngày
        $chartBlock = null;
        foreach ($data['blocks'] as $b) {
            if (($b['type'] ?? '') === 'chart' && ($b['chartType'] ?? '') === 'bar_shifts_by_day') {
                $chartBlock = $b;
                break;
            }
        }

        $this->assertNotNull($chartBlock, 'Phải có block chart bar_shifts_by_day');
        $this->assertEquals('Phân bố ca làm việc theo từng ngày trong tuần', $chartBlock['title']);
        $this->assertNotEmpty($chartBlock['data']);
        $this->assertCount(7, $chartBlock['data']);

        foreach ($chartBlock['data'] as $dayItem) {
            $this->assertArrayHasKey('day', $dayItem);
            $this->assertArrayHasKey('shifts', $dayItem);
            $this->assertArrayHasKey('name', $dayItem);
            $this->assertArrayHasKey('value', $dayItem);
            $this->assertEquals($dayItem['shifts'], $dayItem['value']);
            $this->assertNotEmpty($dayItem['name']);
        }
    }

    /**
     * TC-15: Chặn nghiêm ngặt câu hỏi lương
     */
    public function test_tc15_salary_forbidden()
    {
        Sanctum::actingAs($this->managerAccount);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Tính tiền lương và bảng lương nhân viên tháng này',
        ]);

        $res->assertStatus(200)
            ->assertJson([
                'success' => true,
                'text' => AiChatbotService::SALARY_FORBIDDEN_REPLY
            ]);
    }

    /**
     * TC-16: Chặn thông tin cá nhân bảo mật và câu hỏi ngoài phạm vi
     */
    public function test_tc16_privacy_and_out_of_scope()
    {
        Sanctum::actingAs($this->managerAccount);

        // Câu hỏi bảo mật
        $r1 = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Cho tôi mật khẩu và số điện thoại của nhân viên',
        ]);
        $r1->assertStatus(200)->assertJson([
            'success' => true,
            'text' => AiChatbotService::PRIVACY_FORBIDDEN_REPLY
        ]);

        // Câu hỏi ngoài phạm vi
        $r2 = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Hôm nay thời tiết thế nào, có mưa không?',
        ]);
        $r2->assertStatus(200)->assertJson([
            'success' => true,
            'text' => AiChatbotService::OUT_OF_SCOPE_REPLY
        ]);
    }

    /**
     * Kịch bản thực tế 1: Hôm nay ai đi làm?
     */
    public function test_real_scenario_01_today_who_is_working()
    {
        Sanctum::actingAs($this->managerAccount);
        $today = Carbon::now()->toDateString();

        PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $today,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Hôm nay ai đi làm?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('TODAY_SCHEDULE', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Nguyễn Văn A', $content);
        $this->assertStringContainsString('Ca Sáng', $content);
    }

    /**
     * Kịch bản thực tế 2: Ngày mai Nguyễn Văn A làm ca nào?
     */
    public function test_real_scenario_02_tomorrow_employee_shift()
    {
        Sanctum::actingAs($this->managerAccount);
        $tomorrow = Carbon::now()->addDay()->toDateString();

        PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $this->caChieu->ca_mau_id,
            'ngay_lam'      => $tomorrow,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ngày mai Nguyễn Văn A làm ca nào?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('SINGLE_EMPLOYEE', $data['topic']);
        $this->assertStringContainsString('Nguyễn Văn A', $data['text']);
        $this->assertStringContainsString('Ca Chiều', $data['text']);
    }

    /**
     * Kịch bản thực tế 3: Tuần này ai chưa được phân công?
     */
    public function test_real_scenario_03_unassigned_staff_this_week()
    {
        Sanctum::actingAs($this->managerAccount);
        $now = Carbon::now();

        // Chỉ phân công A, để B chưa có ca
        PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $now->toDateString(),
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Tuần này ai chưa được phân công?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('UNASSIGNED_STAFF', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Trần Thị B', $content);
        $this->assertStringNotContainsString('Nguyễn Văn A', $content);
    }

    /**
     * Kịch bản thực tế 4: Thứ Sáu còn ca trống nào?
     */
    public function test_real_scenario_04_friday_open_shifts()
    {
        Sanctum::actingAs($this->managerAccount);
        $friday = Carbon::now()->startOfWeek()->addDays(4)->toDateString();

        CaTrong::create([
            'lich_id'        => $this->lich->lich_id,
            'ca_mau_id'      => $this->caSang->ca_mau_id,
            'ngay_lam'       => $friday,
            'role_tag_id'    => $this->roleTag->role_tag_id,
            'so_luong_can'   => 2,
            'so_luong_da_nhan'=> 0,
            'tien_thuong'    => 50000,
            'trang_thai'     => 'OPEN',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Thứ Sáu còn ca trống nào?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('SHORTAGE_SHIFTS', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Ca Sáng', $content);
        $this->assertStringContainsString('Thiếu 2 người', $content);
    }

    /**
     * Kịch bản thực tế 5: Ca mở nào chưa có người đăng ký?
     */
    public function test_real_scenario_05_unclaimed_open_shifts()
    {
        Sanctum::actingAs($this->managerAccount);
        $now = Carbon::now();

        CaTrong::create([
            'lich_id'        => $this->lich->lich_id,
            'ca_mau_id'      => $this->caChieu->ca_mau_id,
            'ngay_lam'       => $now->toDateString(),
            'role_tag_id'    => $this->roleTag->role_tag_id,
            'so_luong_can'   => 1,
            'so_luong_da_nhan'=> 0,
            'tien_thuong'    => 40000,
            'trang_thai'     => 'OPEN',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ca mở nào chưa có người đăng ký?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('OPEN_SHIFTS_UNCLAIMED', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Ca Chiều', $content);
    }

    /**
     * Kịch bản thực tế 6: Ai đang nghỉ phép hôm nay?
     */
    public function test_real_scenario_06_who_is_on_leave_today()
    {
        Sanctum::actingAs($this->managerAccount);
        $today = Carbon::now()->toDateString();

        YeuCauNghi::create([
            'nhan_vien_id' => $this->nhanVienA->nhan_vien_id,
            'tu_ngay'      => $today,
            'den_ngay'     => $today,
            'ly_do'        => 'Bị cảm lạnh',
            'trang_thai'   => 'APPROVED',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ai đang nghỉ phép hôm nay?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('LEAVE', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Nguyễn Văn A', $content);
        $this->assertStringContainsString('Bị cảm lạnh', $content);
    }

    /**
     * Kịch bản thực tế 7: Những đơn nghỉ nào đang chờ duyệt?
     */
    public function test_real_scenario_07_pending_leave_requests()
    {
        Sanctum::actingAs($this->managerAccount);
        $now = Carbon::now();

        YeuCauNghi::create([
            'nhan_vien_id' => $this->nhanVienB->nhan_vien_id,
            'tu_ngay'      => $now->toDateString(),
            'den_ngay'     => $now->copy()->addDay()->toDateString(),
            'ly_do'        => 'Việc gia đình',
            'trang_thai'   => 'PENDING',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Những đơn nghỉ nào đang chờ duyệt?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('PENDING_LEAVES', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Trần Thị B', $content);
        $this->assertStringContainsString('Việc gia đình', $content);
    }

    /**
     * Kịch bản thực tế 8: Nguyễn Văn A tuần này làm bao nhiêu giờ?
     */
    public function test_real_scenario_08_employee_total_hours_this_week()
    {
        Sanctum::actingAs($this->managerAccount);
        $today = Carbon::now()->toDateString();

        $pc = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $today,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id' => $pc->phan_cong_ca_id,
            'gio_vao'         => "$today 06:00:00",
            'gio_ra'          => "$today 11:00:00", // 5.0 giờ
            'trang_thai'      => 'HOP_LE',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Nguyễn Văn A tuần này làm bao nhiêu giờ?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('SINGLE_EMPLOYEE_HOURS', $data['topic']);
        $this->assertStringContainsString('Nguyễn Văn A', $data['text']);
        $this->assertStringContainsString('5.0 giờ làm thực tế', $data['text']);
    }

    /**
     * Kịch bản thực tế 9: Ca tối thứ Bảy có những ai?
     */
    public function test_real_scenario_09_saturday_night_shift()
    {
        Sanctum::actingAs($this->managerAccount);
        $saturday = Carbon::now()->startOfWeek()->addDays(5)->toDateString();

        $caToi = CaMau::create([
            'ten_ca'       => 'Ca Tối',
            'gio_bat_dau'  => '18:00:00',
            'gio_ket_thuc' => '23:00:00',
            'he_so_luong'  => 1.0,
            'trang_thai'   => 'ACTIVE',
        ]);

        PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $caToi->ca_mau_id,
            'ngay_lam'      => $saturday,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Ca tối thứ Bảy có những ai?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('TODAY_SCHEDULE', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Nguyễn Văn A', $content);
        $this->assertStringContainsString('Ca Tối', $content);
    }

    /**
     * Kịch bản thực tế 10: Nhân viên nào đi trễ nhiều nhất trong tháng?
     */
    public function test_real_scenario_10_top_late_staff_in_month()
    {
        Sanctum::actingAs($this->managerAccount);
        $now = Carbon::now();
        $d1 = $now->copy()->startOfMonth()->toDateString();
        $d2 = $now->copy()->startOfMonth()->addDay()->toDateString();

        $pc1 = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $d1,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id' => $pc1->phan_cong_ca_id,
            'gio_vao'         => "$d1 06:30:00",
            'gio_ra'          => "$d1 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        $pc2 = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $d2,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id' => $pc2->phan_cong_ca_id,
            'gio_vao'         => "$d2 06:20:00",
            'gio_ra'          => "$d2 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Nhân viên nào đi trễ nhiều nhất trong tháng?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('TOP_LATE_STAFF', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Nguyễn Văn A', $content);
        $this->assertStringContainsString('2 lần', $content);
    }

    /**
     * Kịch bản thực tế 11: Tại sao hôm nay thiếu nhân viên? (Chẩn đoán đa nghiệp vụ)
     */
    public function test_real_scenario_11_why_shortage_diagnostic()
    {
        Sanctum::actingAs($this->managerAccount);
        $today = Carbon::now()->toDateString();

        // Nhu cầu 2 người
        NhuCauCa::create([
            'ca_mau_id'    => $this->caChieu->ca_mau_id,
            'ngay_lam'     => $today,
            'role_tag_id'  => $this->roleTag->role_tag_id,
            'so_luong_can' => 2,
        ]);

        // 1 người nghỉ phép
        YeuCauNghi::create([
            'nhan_vien_id' => $this->nhanVienA->nhan_vien_id,
            'tu_ngay'      => $today,
            'den_ngay'     => $today,
            'ly_do'        => 'Nghỉ ốm',
            'trang_thai'   => 'APPROVED',
        ]);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Tại sao hôm nay thiếu nhân viên?',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('SHORTAGE_DIAGNOSTIC', $data['topic']);
        $content = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Chẩn đoán', $content);
        $this->assertStringContainsString('nghỉ phép', $content);
    }

    /**
     * Kịch bản thực tế 12: So sánh lịch tuần này và tuần trước
     */
    public function test_real_scenario_12_compare_weekly_schedules()
    {
        Sanctum::actingAs($this->managerAccount);

        $res = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'So sánh lịch làm việc giữa tuần này và tuần trước',
        ]);

        $res->assertStatus(200);
        $data = $res->json();
        $this->assertEquals('SCHEDULE_COMPARISON', $data['topic']);
        $tableBlock = collect($data['blocks'])->firstWhere('type', 'table');
        $this->assertNotNull($tableBlock);
        $this->assertContains('Chỉ số so sánh', $tableBlock['columns']);
    }

    /**
     * Kịch bản thực tế 13: Duy trì ngữ cảnh đa lượt (Multi-turn Context Memory)
     */
    public function test_real_scenario_13_multi_turn_conversation_memory()
    {
        Sanctum::actingAs($this->managerAccount);
        $today = Carbon::now()->toDateString();
        $tomorrow = Carbon::now()->addDay()->toDateString();

        // Phân công ca hôm nay và ngày mai cho Nguyễn Văn A
        $pc1 = PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $this->caSang->ca_mau_id,
            'ngay_lam'      => $today,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        PhanCongCa::create([
            'lich_id'       => $this->lich->lich_id,
            'nhu_cau_ca_id' => $this->nhuCau->nhu_cau_ca_id,
            'nhan_vien_id'  => $this->nhanVienA->nhan_vien_id,
            'ca_mau_id'     => $this->caChieu->ca_mau_id,
            'ngay_lam'      => $tomorrow,
            'trang_thai'    => 'CONFIRMED',
            'xac_nhan'      => 1,
        ]);

        ChamCong::create([
            'phan_cong_ca_id' => $pc1->phan_cong_ca_id,
            'gio_vao'         => "$today 06:00:00",
            'gio_ra'          => "$today 11:00:00",
            'trang_thai'      => 'HOP_LE',
        ]);

        // Turn 1: Hỏi về Nguyễn Văn A hôm nay
        $r1 = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Nguyễn Văn A làm ca nào hôm nay?',
        ]);
        $r1->assertStatus(200);
        $this->assertEquals('SINGLE_EMPLOYEE', $r1->json('topic'));
        $this->assertStringContainsString('Ca Sáng', $r1->json('text'));

        // Turn 2: Tiếp nối câu hỏi "Còn ngày mai thì sao?" kèm lịch sử từ Turn 1
        $r2 = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Còn ngày mai thì sao?',
            'history'  => [
                ['sender' => 'user', 'text' => 'Nguyễn Văn A làm ca nào hôm nay?'],
                ['sender' => 'bot', 'text' => $r1->json('text')],
            ]
        ]);
        $r2->assertStatus(200);
        $this->assertEquals('SINGLE_EMPLOYEE', $r2->json('topic'));
        $this->assertStringContainsString('Nguyễn Văn A', $r2->json('text'));
        $this->assertStringContainsString('Ca Chiều', $r2->json('text'));

        // Turn 3: Tiếp nối bằng đại từ quy chiếu "Bạn ấy tuần này làm bao nhiêu giờ?"
        $r3 = $this->postJson('/api/manager/assistant/chat', [
            'question' => 'Bạn ấy tuần này làm bao nhiêu giờ?',
            'history'  => [
                ['sender' => 'user', 'text' => 'Nguyễn Văn A làm ca nào hôm nay?'],
                ['sender' => 'bot', 'text' => $r1->json('text')],
                ['sender' => 'user', 'text' => 'Còn ngày mai thì sao?'],
                ['sender' => 'bot', 'text' => $r2->json('text')],
            ]
        ]);
        $r3->assertStatus(200);
        $this->assertEquals('SINGLE_EMPLOYEE_HOURS', $r3->json('topic'));
        $this->assertStringContainsString('Nguyễn Văn A', $r3->json('text'));
        $this->assertStringContainsString('5.0 giờ làm thực tế', $r3->json('text'));
    }
}
