<?php
namespace Irbis\Http\Emitters;
use Irbis\Server;
use Irbis\Http\Response;
use Irbis\Http\Types\Status;
use Irbis\Http\Types\Headers;
use Irbis\Common\Interfaces\EmitterInterface;


class ErrorEmitter implements EmitterInterface
{
    public function assert(Response $response): void 
    {
        $error = $response->error;
        $debug = Server::state('server.debug', false);

        if ($error) {
            // $previous = $error->getPrevious();
            // $trace = $previous ? $previous->getTrace() : $error->getTrace();

            // $trace = array_map(function ($trace) {
            //     return ($trace['file'] ?? $trace['function'])." (".($trace['line'] ?? 0).")";
            // }, $debug ? $trace : []);

            // $response->status = Status::ensure($error->getCode());
            // $response->headers = Headers::ensure($error->getHeaders());
            // $response->data([
            //     'error' => [
            //         'code' => $error->getCode(),
            //         'class' => $previous ? get_class($previous) : get_class($error),
            //         'message' => $previous ? $previous->getMessage() : $error->getMessage(),
            //         'file' => $previous ? $previous->getFile() : $error->getFile(),
            //         'line' => $previous ? $previous->getLine() : $error->getLine(),
            //         'trace' => $trace,
            //     ]
            // ], false);
        }
    }

    public function emit(Response $response): void 
    {
        $error = $response->error;
        $debug = Server::state('server.debug', false);

        if ($error) {
            $previous = $error->getPrevious();
            throw $previous ?: $error;
        }
    }
}