<?php
namespace Irbis\Http;
use RuntimeException;
use Closure;
use Exception;
use Irbis\Http\Types\Uri;
use Irbis\Http\Types\Method;
use Irbis\Http\Types\Headers;
use Irbis\Http\Routing\Route;
use Irbis\Common\Tools\Curl;
use Irbis\Common\FileSystem\File;
use Irbis\Common\FileSystem\Upload;
use Irbis\Common\Tools\Json;
use Irbis\Common\Tools\Xml;
use Irbis\Orm\Record;


class Request 
{
    public Uri $uri;
    public Method $method;
    public Headers $headers;

    private string $body = '';
    private array $input = [];
    private array $files = []; // Upload[] || File[]

    // ruta coíncidente, establecida en el manejador de la acción
    public ?Route $route = null;
    public ?Record $user = null;

    public static function fromGlobals(): static 
    {
        $request = new static(
            Uri::fromGlobals(), 
            Method::fromGlobals(),
            Headers::fromGlobals()
        );

        $request->body = file_get_contents('php://input') ?: '';
        $request->input = $_POST;
        $request->files = Upload::fromGlobals();

        return $request;
    }

    public function __construct(
        string|Uri $uri, 
        string|Method $method = 'GET', 
        array|Headers $headers = []
    ) {
        $this->uri = Uri::ensure($uri);
        $this->method = Method::ensure($method);
        $this->headers = Headers::ensure($headers);
    }

    public function isGet(): bool 
    { 
        return $this->method === Method::GET;
    }

    public function isPost(): bool 
    { 
        return $this->method === Method::POST; 
    }

    public function isPut(): bool 
    { 
        return $this->method === Method::PUT; 
    }

    public function isPatch(): bool 
    { 
        return $this->method === Method::PATCH; 
    }

    public function isDelete(): bool 
    { 
        return $this->method === Method::DELETE; 
    }

    public function isOptions(): bool 
    { 
        return $this->method === Method::OPTIONS; 
    }

    public function isHead(): bool 
    { 
        return $this->method === Method::HEAD; 
    }

    public function isJson(): bool 
    { 
        return $this->headers->contains('Content-Type', 'application/json'); 
    }

    public function isXml(): bool 
    { 
        return $this->headers->contains('Content-Type', 'application/xml') || 
            $this->headers->contains('Content-Type', 'text/xml'); // legacy
    }

    public function auth(string $type = 'Bearer'): string 
    {
        $auth = $this->headers->get('Authorization');
        if ($auth && str_starts_with($auth, $type . ' ')) {
            return substr($auth, strlen($type) + 1);
        }
        return '';
    }

    public function accept(string $accept_type): bool 
    {
        $accept = $this->headers->get('Accept');
        if ($accept == '*/*' || !$accept) {
            return true;
        }

        if (!str_contains($accept, $accept_type)) {
            return false;
        }
        return true;
    }

    public function query(string $key, $value = null): mixed
    {
        // setter
        if ($value !== null) {
            $this->uri->query[$key] = $value;
            return undefined;
        }
        
        // getter
        if ($key === '*') {
            return $this->uri->query;
        }
        return $this->uri->query[$key] ?? null;
    }

    public function input(string $key, $value = null): mixed
    {
        // setter
        if ($value !== null) {
            $this->input[$key] = $value;
            return undefined;
        }

        // se no hay inputs se intentará decodificar 
        // el body según el content-type
        if ($this->body && !$this->input) {
            if ($this->isJson()) {
                $this->input = Json::decode($this->body);
            } elseif ($this->isXml()) {
                $this->input = Xml::decode($this->body);
            } elseif (preg_match('/^([^=&]+=[^&]*)(?:&[^=&]+=[^&]*)*$/', $this->body)) {
                parse_str($this->body, $this->input);
            }
        }

        // getter
        if ($key === '*') {
            return $this->input ?: $this->body;
        }
        return $this->input[$key] ?? null;
    }

    public function upload(string $key): ?Upload
    {
        // getter
        if (!isset($this->files[$key])) return null;
        return array_shift($this->files[$key]);
    }

    public function param (string $key): ?string 
    {
        if (!$this->route) {
            return null;
        }
        return $this->route->param($key) ?? null;
    }

    public function data($data): void
    {
        if (is_assoc($data)) {
            $this->input = $data;
        } else {
            if (is_array($data))
                $data = implode(',', $data);
            $this->body = (string) $data;
        }
    }

    public function json(array $data): void 
    {
        $this->headers['content-type'] = 'application/json; charset=utf-8';
        $this->body = Json::encode($data);
    }

    public function xml(array $data): void
    {
        $this->headers['content-type'] = 'application/xml; charset=utf-8';
        $this->body = Xml::encode($data);
    }

    // enviar archivos a servicio
    public function file(string|File $file, string $key = 'file'): void
    {
        $this->headers['content-type'] = 'multipart/form-data';

        $file = File::ensure($file);
        $current_file = $this->files[$key] ?? null;

        // convertir a: ['file' => File]
        if ($current_file === null) {
            $this->files[$key] = $file;
        }

        // convertir a: ['file' => [File, File]]
        elseif ($current_file instanceof File) {
            $this->files[$key] = [$current_file, $file];
        }

        // añadir a: ['file' => [File, File, ...]]
        else {
            $this->files[$key][] = $file;
        }
    }

    public function send(): Response 
    {
        $url = $this->uri->__toString();

        // Inicializar y configurar Curl
        $curl = new Curl($url);
        $curl->setMethod($this->method->value);

        // validar tipos de metodo y contenido
        // Nota: DELETE y OPTIONS SÍ pueden tener body en REST (RFC 7231)
        if (
            (
                $this->method === Method::GET ||
                $this->method === Method::HEAD
            ) &&
            ($this->body || $this->input)
        ) {
            throw new RuntimeException("GET and HEAD requests should not have a body.");
        }

        // input, tiene prioridad sobre body
        // preparar body y headers según contenido
        if ($this->input) {
            if (!isset($this->headers['content-type'])) {
                $this->headers['content-type'] = 'application/x-www-form-urlencoded';
            }

            if ($this->isJson()) {
                $this->body = Json::encode($this->input);
            } elseif ($this->isXml()) {
                $this->body = Xml::encode($this->input);
            } else {
                $this->body = http_build_query($this->input);
            }
        }

        if (!isset($this->headers['content-type'])) {
            $this->headers['content-type'] = 'text/plain';
        }

        if ($this->files) {
            // Convertir File objects a arrays simples para Curl
            $files = [];
            foreach ($this->files as $key => $file_group) {
                if ($file_group instanceof File) {
                    $files[$key] = [
                        'path' => (string) $file_group,
                        'mime' => $file_group->info('mime')
                    ];
                } elseif (is_array($file_group)) {
                    foreach ($file_group as $idx => $file) {
                        $files[$key][$idx] = [
                            'path' => (string) $file,
                            'mime' => $file->info('mime')
                        ];
                    }
                }
            }
            $curl->setFiles($files, $this->input);
        } elseif ($this->body) {
            $curl->setBody($this->body);
        }

        $curl->setHeaders((array)$this->headers);
        $result = $curl->execute();

        $response = new Response(
            $result['code'], 
            $result['headers'],
            $result['body']
        );

        $response->origin = $this;

        return $response;
    }

    private static function makeRequest(
        Method $method,
        string $url, 
        array $query = [], 
        array|string $data = '', 
        array $json = [],
        array $xml = [],
        array $files = [],
        array $headers = []
    ) {
        $request = new self($url, $method, $headers);

        foreach ($query as $key => $value) {
            $request->query($key, $value);
        }

        // por orden de prioridad: data > json > xml
        if ($data) {
            $request->data($data);
        } elseif ($json) {
            $request->json($json);
        } elseif ($xml) {
            $request->xml($xml);
        }
        
        foreach ($files as $key => $file) {
            $request->file($file, is_string($key) ? $key : 'file');
        }

        return $request->send();
    }

    public static function get(...$params): Response {
        return self::makeRequest(Method::GET, ...$params);
    }

    public static function post(...$params): Response {
        return self::makeRequest(Method::POST, ...$params);
    }

    public static function put(...$params): Response {
        return self::makeRequest(Method::PUT, ...$params);
    }

    public static function delete(...$params): Response {
        return self::makeRequest(Method::DELETE, ...$params);
    }
}
