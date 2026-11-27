<?php
namespace Irbis\Http\Emitters;
use Irbis\Http\Response;
use Irbis\Common\Interfaces\EmitterInterface;
use RuntimeException;


class DownloadEmitter implements EmitterInterface
{
    private string $filename;
    private string $type;
    private int $length;

    public function __construct(
        string $filename = '', 
        string $type = '', 
        int $length = 0
    ) {
        $this->filename = $filename;
        $this->type = $type;
        $this->length = $length;
    }

    public function assert(Response $response): void 
    {
        $file = $response->file;

        if ($file) {
            $filename = $this->filename ?: $file->info('basename');
            $type = $this->type ?: $file->info('mime');
            $length = $this->length ?: $file->info('size');
        } else {
            $filename = $this->filename ?: 'download';
            $type = $this->type ?: 'application/octet-stream';
            $length = $this->length;
        }

        $response->headers['Content-Type'] = $type;
        $response->headers['Content-Disposition'] = 'attachment; filename="' . $filename . '"';
        if ($length > 0) {
            $response->headers['Content-Length'] = $length;
        }
    }

    public function emit(Response $response): void 
    {
        $file = $response->file;
        
        if ($file) {
            echo $file->read();
        } else {
            echo $response->body();
        }
    }
}