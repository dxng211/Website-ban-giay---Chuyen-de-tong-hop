<?php

namespace App\Exceptions;

use Exception;

class TransactionFailedException extends Exception
{
    public function __construct(string $message = 'Giao dịch thất bại, vui lòng thử lại.')
    {
        parent::__construct($message);
    }
}