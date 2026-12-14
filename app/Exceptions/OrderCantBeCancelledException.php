<?php

namespace App\Exceptions;

use Exception;

class OrderCantBeCancelledException extends Exception
{
    public function __construct(string $message = 'Không thể hủy đơn hàng ở trạng thái hiện tại.')
    {
        parent::__construct($message);
    }
}