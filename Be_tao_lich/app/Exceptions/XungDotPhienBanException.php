<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Optimistic Locking: bản ghi đã bị người khác thay đổi sau khi mình đọc (HTTP 409).
 */
class XungDotPhienBanException extends RuntimeException
{
    public function __construct(string $message = 'Ca này vừa được cập nhật, vui lòng tải lại danh sách rồi thử lại.')
    {
        parent::__construct($message);
    }
}
