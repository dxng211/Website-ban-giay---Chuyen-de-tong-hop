<?php

namespace App\Exceptions;

use Exception;

class PaymentException extends Exception
{
    public function __construct(string $message = 'Không thể khởi tạo mã thanh toán VietQR.')
    {
        parent::__construct($message);
    }
}