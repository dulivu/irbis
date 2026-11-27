<?php
namespace Irbis\Http\Types;
use InvalidArgumentException;
use Irbis\Common\Traits\EnsureString;


final class Uri 
{
    use EnsureString;

    public readonly string $scheme;
    public readonly string $host;
    public readonly int $port;
    public readonly string $path;
    public array $query;
    public ?string $fragment;

    public function __construct(string $string_uri) 
    {
        $parts = parse_url($string_uri);

        if ($parts === false) {
            throw new InvalidArgumentException(
                "Invalid URI: {$string_uri}"
            );
        }

        $scheme = $parts['scheme'] ?? 'http';
        $host = $parts['host'] ?? '';
        $port = $parts['port'] ?? null;
        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? self::parseQuery($parts['query']) : [];
        $fragment = $parts['fragment'] ?? null;

        if ($host === '') {
            throw new InvalidArgumentException(
                'URI host is required'
            );
        }

        if (!$port) {
            $port = ($scheme === 'https') ? 443 : 80;
        }

        $this->scheme = $scheme;
        $this->host = $host;
        $this->port = $port;
        $this->path = $path;
        $this->query = $query;
        $this->fragment = $fragment;
    }

    public function __toString(): string 
    {
        $query = $this->query ? '?' . http_build_query($this->query) : '';
        $port = $this->port ? ':' . $this->port : '';
        $fragment = $this->fragment ? "#{$this->fragment}" : '';

        return "{$this->scheme}://{$this->host}{$port}{$this->path}{$query}{$fragment}";
    }

    public function base(): string 
    {
        if ($this->port === 80 && $this->scheme === 'http') {
            $port = '';
        } elseif ($this->port === 443 && $this->scheme === 'https') {
            $port = '';
        } else {
            $port = ":{$this->port}";
        }
        return "{$this->scheme}://{$this->host}{$port}";
    }

    protected static function parseQuery(string $query): array 
    {
        parse_str($query, $output);
        return $output;
    }

    public static function fromGlobals(): self 
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $uri = $scheme . '://' . $host . ($_SERVER['REQUEST_URI'] ?? '/');
        return new self($uri);
    }

    public static function make(
        string $scheme, 
        string $host, 
        ?int $port, 
        string $path, 
        array $query = [], 
        ?string $fragment = null
    ): self 
    {
        $portPart = $port ? ":$port" : '';
        $queryPart = $query ? '?' . http_build_query($query) : '';
        $fragmentPart = $fragment ? "#$fragment" : '';

        return new self("$scheme://$host$portPart$path$queryPart$fragmentPart");
    }
}