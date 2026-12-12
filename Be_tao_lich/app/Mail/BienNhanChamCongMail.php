<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email biên nhận ngắn gửi cho nhân viên sau khi Check-in hoặc Check-out thành công.
 * Không chứa link xác nhận vì nhân viên đã chụp ảnh trực tiếp khi check-in.
 */
class BienNhanChamCongMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Email gửi qua hàng đợi (queue): thử lại tối đa 3 lần, cách nhau 30 giây rồi 2 phút */
    public int $tries = 3;
    public array $backoff = [30, 120];
    public int $timeout = 60;

    public array $thongTin;

    public function __construct(array $thongTin)
    {
        $this->thongTin = $thongTin;
    }

    public function envelope(): Envelope
    {
        $loai = $this->thongTin['loai'] ?? 'Check-in';
        $tenCa = $this->thongTin['ten_ca'] ?? 'Ca làm việc';

        return new Envelope(
            subject: "[Smart Scheduling] Biên nhận {$loai} - {$tenCa}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.cham-cong-bien-nhan',
            with: ['thongTin' => $this->thongTin],
        );
    }
}
