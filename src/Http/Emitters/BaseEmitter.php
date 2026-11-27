<?php
namespace Irbis\Http\Emitters;
use Irbis\Http\Response;
use Irbis\Http\Types\Headers;
use Irbis\Http\Types\Status;
use Irbis\Common\Interfaces\EmitterInterface;


class BaseEmitter implements EmitterInterface
{
    public function assert(Response $response): void 
    {
        if ($response->error) {
            $response->status = Status::ensure($response->error->getCode());
            $response->headers = Headers::ensure($response->error->getHeaders());
        } else if ($response->file) {
            if ($response->file->info('extension') === 'html') {
                $response->headers['Content-Type'] = 'text/html';
            } else {
                $response->headers['Content-Type'] = $response->file->info('mime');
                $response->headers['Content-Length'] = $response->file->info('size');
            }
        } else {
            # tratar de forzar JSON como respuesta
            if ($response->isAssoc()) {
                if (!isset($response->headers['Content-Type'])) {
                    $response->headers['Content-Type'] = 'application/json';
                }
            } else {
                if (!isset($response->headers['Content-Type'])) {
                    $response->headers['Content-Type'] = 'text/plain';
                }
            }
        }
    }

    public function emit(Response $response): void 
    {
        if ($response->error) {
            throw $response->error;
        } else if ($response->file) {
            if ($response->file->info('extension') === 'html') {
                $this->template(
                    $response->file->getPath(), 
                    $response->getAssoc()
                );
            } else {
                echo $response->file->read();
            }
        } else {
            echo $response->body();
        }
    }

    public function template($file, $data): void 
    {
        extract($data);
        include($file);
    }
}