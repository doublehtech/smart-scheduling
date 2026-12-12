<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // MaCa giữ cache tĩnh theo request; trong PHPUnit phải xóa để dữ liệu test trước không lọt sang test sau
        (new \ReflectionProperty(\App\Support\MaCa::class, 'bang'))->setValue(null, null);

        // SQLite không có DATEDIFF của MySQL (dùng trong LichLamViec::uuTien) nên khai báo hàm tương đương
        \Illuminate\Support\Facades\DB::connection()->getPdo()->sqliteCreateFunction(
            'datediff',
            fn ($a, $b) => (int) round((strtotime(substr($a, 0, 10) . ' UTC') - strtotime(substr($b, 0, 10) . ' UTC')) / 86400),
            2
        );
    }

    /**
     * Chốt an toàn: test chỉ được chạy trên SQLite trong bộ nhớ.
     * RefreshDatabase gọi migrate:fresh (xóa toàn bộ bảng), nên phải dừng trước đó
     * nếu cấu hình đang trỏ vào database thật (ví dụ do bootstrap/cache/config.php).
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $ketNoi = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$ketNoi}.database");

        if ($ketNoi !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "DỪNG TEST: đang trỏ vào database \"{$database}\" ({$ketNoi}), không phải SQLite :memory:. "
                . 'Hãy chạy "php artisan config:clear" và kiểm tra phpunit.xml.'
            );
        }

        return $app;
    }
}
