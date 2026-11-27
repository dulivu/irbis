<?php
namespace Irbis\Http\Emitters;
use Irbis\Http\Response;
use Irbis\Common\Interfaces\EmitterInterface;
use RuntimeException;


class StreamEmitter implements EmitterInterface
{
    public int $chunk_size = 8192; // 8KB por lectura

    public function assert(Response $response): void 
    {
        $file = $response->file;

        if (!$file) {
            throw new RuntimeException("Response does not contain a valid file");
        }

        $file_name = $file->info('basename');

        $response->headers['Content-Type'] = $file->info('mime');
        $response->headers['Content-Length'] = $file->info('size');
        $response->headers['Content-Disposition'] = 'inline; filename="' . $file_name . '"';
        $response->headers['Cache-Control'] = 'private, max-age=0, must-revalidate';
        $response->headers['Pragma'] = 'public';
    }

    public function emit(Response $response): void 
    {
        $file_path = $response->file->getPath();

        $handle = $this->open($file_path);
        $this->cleanBuffers();

        set_time_limit(0);

        while (!feof($handle)) {
            echo fread($handle, $this->chunk_size);
            flush();
        }

        fclose($handle);
    }

    public function open($file_path, $mode = 'rb') 
    {
        $handle = fopen($file_path, $mode);

        if ($handle === false) {
            throw new RuntimeException("cannot open file '{$file_path}'");
        }

        return $handle;
    }

    public function cleanBuffers(): void 
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
    }
}