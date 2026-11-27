<?php
namespace Irbis\Common\Exceptions;
use Exception;
use Throwable;


class FileSystemException extends Exception
{
    public function __construct(string $message, int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}