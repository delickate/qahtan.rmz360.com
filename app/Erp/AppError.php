<?php

namespace App\Erp;

/** Business error returned to the UI with a code (e.g. NEGATIVE_STOCK, FORBIDDEN) and optional data. */
class AppError extends \RuntimeException
{
    public string $errCode;
    public $data;

    public function __construct(string $message, string $code = 'APP_ERROR', $data = null)
    {
        parent::__construct($message);
        $this->errCode = $code;
        $this->data = $data;
    }
}
