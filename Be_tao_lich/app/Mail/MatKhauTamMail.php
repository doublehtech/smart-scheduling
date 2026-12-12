<?php

namespace App\Mail;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Email gửi mật khẩu tạm thời (tài khoản mới / quản lý đặt lại / quên mật khẩu).
 * Người dùng bắt buộc đổi mật khẩu ở lần đăng nhập đầu tiên.
 */
class MatKhauTamMail extends Mailable implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    /** Email gửi qua hàng đợi (queue): thử lại tối đa 3 lần, cách nhau 30 giây rồi 2 phút */
    public int $tries = 3;
    public array $backoff = [30, 120];
    public int $timeout = 60;

    public function __construct(
        public string $hoTen,
        public string $email,
        public string $matKhauTam,
        public string $lyDo = 'tao_moi',
    ) {}

    public function envelope(): Envelope
    {
        $tieuDe = match ($this->lyDo) {
            'quen_mat_khau' => 'Mật khẩu tạm thời để đăng nhập lại',
            'dat_lai' => 'Quản lý đã đặt lại mật khẩu của bạn',
            default => 'Tài khoản của bạn đã được tạo',
        };
        return new Envelope(subject: '[Smart Scheduling] ' . $tieuDe);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.mat-khau-tam', with: [
            'hoTen' => $this->hoTen,
            'email' => $this->email,
            'matKhauTam' => $this->matKhauTam,
            'lyDo' => $this->lyDo,
            'loginUrl' => rtrim(config('services.frontend_url', 'http://localhost:5173'), '/') . '/login',
        ]);
    }
}
