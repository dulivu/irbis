<?php
namespace Irbis\Common\Tools;
use CurlHandle;
use CURLFile;
use RuntimeException;
use InvalidArgumentException;
use Irbis\Common\FileSystem\File;


/**
 * Cliente HTTP agnóstico basado en cURL.
 * No tiene dependencias de tipos específicos de Irbis.
 * Acepta valores simples (strings, arrays) sin validación de tipos personalizados.
 */
class Curl 
{
    private CurlHandle|false $handle;
    private array $options = [];

    public function __construct(string $url) 
    {
        $this->handle = curl_init();
        
        // Configuraciones básicas predeterminadas
        $this->setOption(CURLOPT_URL, $url);
        $this->setOption(CURLOPT_RETURNTRANSFER, true);
        $this->setOption(CURLOPT_HEADER, true);
        $this->setOption(CURLOPT_FOLLOWLOCATION, true);
        $this->setOption(CURLOPT_MAXREDIRS, 5);
        $this->setOption(CURLOPT_TIMEOUT, 30);
        $this->setOption(CURLOPT_CONNECTTIMEOUT, 10);
        
        // TODO: Para desarrollo: deshabilitar verificación SSL
        // TODO: En producción, configura curl.cainfo en php.ini
        $this->setOption(CURLOPT_SSL_VERIFYPEER, false);
        $this->setOption(CURLOPT_SSL_VERIFYHOST, false);
    }

    public function setOption(int $option, mixed $value): self 
    {
        $this->options[$option] = $value;
        curl_setopt($this->handle, $option, $value);
        return $this;
    }

    /**
     * Establece el método HTTP.
     * 
     * @param string $method Método HTTP: 'GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'
     */
    public function setMethod(string $method): self 
    {
        $method = strtoupper($method);
        
        match ($method) {
            'POST' => $this->setOption(CURLOPT_POST, true),
            'PUT' => $this->setOption(CURLOPT_CUSTOMREQUEST, 'PUT'),
            'DELETE' => $this->setOption(CURLOPT_CUSTOMREQUEST, 'DELETE'),
            'PATCH' => $this->setOption(CURLOPT_CUSTOMREQUEST, 'PATCH'),
            'HEAD' => $this->setOption(CURLOPT_NOBODY, true),
            'OPTIONS' => $this->setOption(CURLOPT_CUSTOMREQUEST, 'OPTIONS'),
            'GET' => $this->setOption(CURLOPT_HTTPGET, true),
            default => throw new InvalidArgumentException("Unsupported HTTP method: {$method}")
        };
        
        return $this;
    }

    /**
     * Establece headers HTTP.
     * 
     * @param array $headers Array asociativo ['key' => 'value']
     */
    public function setHeaders(array $headers): self 
    {
        $prepared = [];
        foreach ($headers as $key => $value) {
            $prepared[] = ucwords($key, '-') . ': ' . $value;
        }
        
        if (!empty($prepared)) {
            $this->setOption(CURLOPT_HTTPHEADER, $prepared);
        }
        
        return $this;
    }

    public function setBody(mixed $data): self 
    {
        $this->setOption(CURLOPT_POSTFIELDS, $data);
        return $this;
    }

    public function setFiles(array $files, array $inputData = []): void 
    {
        $postData = [];
            
        foreach ($inputData as $key => $value) {
            $postData[$key] = $value;
        }
        
        foreach ($files as $key => $fileGroup) {
            // Archivo individual
            if (isset($fileGroup['path'])) {
                $postData[$key] = new CURLFile(
                    $fileGroup['path'],
                    $fileGroup['mime'],
                    $fileGroup['basename'] ?? basename($fileGroup['path'])
                );
            }
            // Array de múltiples archivos
            else {
                foreach ($fileGroup as $idx => $file) {
                    $fieldName = $key . "[$idx]";
                    $postData[$fieldName] = new CURLFile(
                        $file['path'],
                        $file['mime'],
                        $file['basename'] ?? basename($file['path'])
                    );
                }
            }
        }

        $this->setBody($postData);
    }

    public function execute(): array 
    {
        $response = curl_exec($this->handle);
        
        // Verificar errores de cURL
        if ($response === false) {
            $error = curl_error($this->handle);
            $errno = curl_errno($this->handle);
            $this->close();
            throw new RuntimeException("cURL Error ({$errno}): {$error}");
        }

        // Obtener información de la respuesta
        $httpCode = curl_getinfo($this->handle, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($this->handle, CURLINFO_HEADER_SIZE);
        
        $this->close();

        // Separar headers y body
        $headers = substr($response, 0, $headerSize);
        $body = substr($response, $headerSize);

        return [
            'code' => $httpCode,
            'headers' => $this->parseHeaders($headers),
            'body' => $body
        ];
    }

    private function parseHeaders(string $raw_headers): array 
    {
        $headers = [];
        $lines = explode("\r\n", $raw_headers);
        foreach ($lines as $line) {
            if (strpos($line, ':') !== false) {
                [$key, $value] = explode(':', $line, 2);
                $headers[trim($key)] = trim($value);
            }
        }
        return $headers;
    }

    public function getInfo(int $option): mixed 
    {
        return curl_getinfo($this->handle, $option);
    }

    private function close(): void 
    {
        // curl_close() es deprecated desde PHP 8.5
        // El handle se limpia automáticamente al destruir el objeto
        $this->handle = false;
    }

    public function __destruct() 
    {
        $this->close();
    }
}
