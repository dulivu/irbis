<?php
namespace Irbis\Common\Exceptions;
use Exception;
use Throwable;


class HttpException extends Exception {

    private array $headers = [];
    private array $status_txt = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
    ];
    
    public function __construct(
        int $code = 500, 
        string $message = '',
        ?Throwable $previous = null,
        array $headers = [],
    ) {
        $this->headers = $headers;
        $message = $message ?: ($this->status_txt[$code] ?? 'Unknown Error');
        parent::__construct($message, $code, $previous);
    }

    public function getHeaders(): array {
        return $this->headers;
    }
}