<?php

namespace App\Mail;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ThongBaoMail extends Mailable implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    /** Email gửi qua hàng đợi (queue): thử lại tối đa 3 lần, cách nhau 30 giây rồi 2 phút */
    public int $tries = 3;
    public array $backoff = [30, 120];
    public int $timeout = 60;

    public function __construct(
        public string $tieuDe,
        public string $noiDung,
        public ?string $duongDan = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Smart Scheduling] ' . $this->tieuDe);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.thong-bao', with: [
            'tieuDe' => $this->tieuDe,
            'noiDung' => $this->noiDung,
            'url' => $this->duongDan
                ? rtrim(config('services.frontend_url', 'http://localhost:5173'), '/') . $this->duongDan
                : null,
        ]);
    }
}
