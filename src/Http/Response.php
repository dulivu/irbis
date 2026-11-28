<?php
namespace Irbis\Http;
use Throwable;
use Closure;
use DOMdocument;
use DOMXPath;
use Irbis\Http\Types\Status;
use Irbis\Http\Types\Headers;
use Irbis\Common\FileSystem\File;
use Irbis\Common\FileSystem\Directory;
use Irbis\Common\Tools\Json;
use Irbis\Common\Tools\Xml;
use Irbis\Common\Interfaces\EmitterInterface;
use Irbis\Common\Exceptions\HttpException;


class Response 
{
    public Status $status;
    public Headers $headers;
    public ?EmitterInterface $emitter = null;
    public ?Request $origin = null;
    public ?File $file = null; // envío
    public ?HttpException $error = null; // envío
    public bool $terminal = false; // envío terminal, por ejemplo redirección

    private string $body; // recepción
    private array $data = []; // envío

    public function __construct (
        int|Status $status = 200, 
        array|Headers $headers = [],
        string $body = ''
    ) {
        $this->status = is_int($status) ? Status::ensure($status) : $status;
        $this->headers = is_array($headers) ? new Headers($headers) : $headers;
        $this->body = $body;
    }

    //* --- api pública ---

    public function data(mixed $data, mixed $merge = false): void
    {
        if (is_assoc($data)) {
            if ($merge === true) { $merge = 'array_merge'; }
            if ($merge) { $merge = Closure::fromCallable($merge); }

            $this->data = $merge ? $merge($this->data, $data) : $data;
        } else {
            if (is_array($data)) {
                $data = implode(',', $data);
            }

            if ($merge === true) { $merge = 'str_concat'; }
            if ($merge) { $merge = Closure::fromCallable($merge); }

            $this->body = $merge ? $merge($this->body, (string) $data) : (string) $data;
        }
    }

    public function file(string|File $path): void 
    {
        $this->file = File::ensure($path);
    }

    public function send(): void
    {
        $emitter = $this->emitter;
        if (!$emitter) {
            $emitter = new Emitters\BaseEmitter();
        }

        $emitter->assert($this);

        http_response_code($this->status->value);
        foreach ($this->headers as $key => $value) {
            header("$key: $value");
        }

        $emitter->emit($this);
    }

    public function redirect(string $url, int|Status $status = 302): self 
    {
        $this->status = Status::ensure($status);
        $this->headers = new Headers(['Location' => $url]);
        $this->body = '';
        $this->data = [];
        $this->file = null;
        $this->terminal = true;
        return $this;
    }

    public function isTerminal(): bool
    {
        return $this->terminal;
    }

    public function body(): string 
    {
        $body = $this->body;
        $is_json = $this->headers->contains('Content-Type', 'application/json');
        $is_xml = $this->headers->contains('Content-Type', 'application/xml') || 
            $this->headers->contains('Content-Type', 'text/xml');

        //* en este contexto 'data' tiene preferencia sobre 'body'
        //* contruyendo un nuevo 'body' en caso 'data' tenga algún valor

        if ($this->data) {
            $body = $is_json ? 
                Json::encode($this->data) : (
                $is_xml ? 
                    Xml::encode($this->data) : 
                    http_build_query($this->data) // por defecto formato http
                );
        }

        return $body;
    }

    public function json(): array 
    {
        return Json::decode($this->body());
    }

    public function xml(): array 
    {
        return Xml::decode($this->body());
    }

    public function html(): DOMDocument
    {
        $doc = new DOMDocument();

        libxml_use_internal_errors(true);
        $doc->loadHTML($this->body());
        libxml_clear_errors();

        return $doc;
    }

    public function xpath(): DOMXPath
    {
        $doc = $this->html();
        return new DOMXPath($doc);
    }

    public function save(string|Directory $destination): File 
    {
        # determinar nombre del archivo
        if ($this->origin) {
            $file_name = $this->getSaveFileName();
        } else {
            $file_name = 'response.' . $this->inferFileExtension();
        }

        # determinar instancia File de destino
        if ($destination instanceof Directory) {
            $file = $destination->getFile($file_name);
        } else {
            $destination = str_replace(['{filename}', '*'], $file_name, $destination);
            $file = new File($destination);
        }

        # escribir contenido
        if ($file->exists()) {
            $file->truncate();
        }
        $file->write($this->body());
        
        return $file;
    }

    //* --- api interna ---

    public function isAssoc() 
    {
        return is_assoc($this->data);
    }

    public function getAssoc(): array 
    {
        if (!$this->data) {
            try { $assoc = Json::decode($this->body); }
            catch (Throwable $e) {
                $assoc = ['data' => $this->body];
            }
            return $assoc;
        }

        return $this->data;
    }

    //* --- privados ---

    private function getSaveFileName(): string 
    {
        $disposition = $this->headers['content-disposition'] ?? null;

        if ($disposition) {
            // filename*=UTF-8''
            if (preg_match('/filename\*\s*=\s*UTF-8\'\'(.+)/i', $disposition, $matches)) {
                return urldecode($matches[1]);
            }

            // filename="..."
            if (preg_match('/filename\s*=\s*"([^"]+)"/i', $disposition, $matches)) {
                return $matches[1];
            }
        }

        $fileName = basename($this->origin->uri->path);
        if ($fileName && str_contains($fileName, '.')) {
            return $fileName;
        }

        return 'download.' . $this->inferFileExtension();
    }

    private function inferFileExtension(): string 
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->buffer($this->body());
        if (!$mimeType) {
            return 'bin';
        }

        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
            'application/zip' => 'zip',
            'application/json' => 'json',
            'text/plain' => 'txt',
            'text/html' => 'html',
            'application/xml' => 'xml',
            'text/xml' => 'xml'
        ];

        return $mimeMap[$mimeType] 
            ?? explode('/', $mimeType)[1] 
            ?? 'bin';
    }
}
