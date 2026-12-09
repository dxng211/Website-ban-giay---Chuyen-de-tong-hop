<?php

namespace App\Exceptions;

use Exception;

class InsufficientException extends Exception
{
    public function __construct(string $message = 'Sản phẩm trong giỏ hàng không đủ số lượng tồn kho.')
    {
        parent::__construct($message);
    }
}