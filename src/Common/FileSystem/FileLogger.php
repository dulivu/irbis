<?php
namespace Irbis\Common\FileSystem;
use Irbis\Common\Exception\FileSystemException;


class FileLogger extends File
{
    public function log(string $message, string $level = 'INFO'): void 
    {
        $level = strtoupper($level);
        $timestamp = date('Y-m-d H:i:s');
        $entry = "{$timestamp} [{$level}] - {$message}\n";
        $this->write($entry);
    }

    public function info(string $message): void 
    {
        $this->log($message, 'INFO');
    }

    public function error(string $message): void 
    {
        $this->log($message, 'ERROR');
    }

    public function warning(string $message): void 
    {
        $this->log($message, 'WARNING');
    }

    public function tail(int $lines = 50): array
    {
        if (!$this->exists()) {
            return [];
        }

        $handle = fopen($this->getPath(), 'rb');

        if (!$handle) {
            throw new FileSystemException(
                "Unable to open log file: {$this->path}"
            );
        }

        $buffer = '';
        $lineCount = 0;

        fseek($handle, 0, SEEK_END);
        $position = ftell($handle);

        while ($position > 0 && $lineCount <= $lines) {

            $position--;

            fseek($handle, $position);

            $char = fgetc($handle);

            $buffer = $char . $buffer;

            if ($char === "\n") {
                $lineCount++;
            }
        }

        fclose($handle);

        $result = preg_split(
            '/\r\n|\r|\n/',
            trim($buffer)
        );

        return array_slice(
            $result,
            -$lines
        );
    }
}