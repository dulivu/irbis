<?php
namespace Irbis\Http\Routing;
use Irbis\Common\Traits\EnsureString;
use InvalidArgumentException;


class Route 
{
    use EnsureString;

    public readonly string $value;
    private array $params = [];

    public function __construct(string $value) 
    {
        $this->value = '/' . trim($value, '/');
    }

    public function param(string $key): string|array
    {
        if ($key === '*') {
            return $this->params;
        }
        return $this->params[$key] ?? '';
    }

    public function __toString(): string 
    {
        return $this->value;
    }

    public function match(string $path): bool 
    {
        return $this->value === $path || static::matching($path, $this->value, $this->params);
    }

    //* --- statics: api de configuración ---

    private static array $patterns = [
        'int'    => '[0-9]+',
        'string' => '[^/]+',
        'all'    => '.*',
    ];

    /**
     * Registra un nuevo patrón de coincidencia para las rutas
     * 
     * @param string $key Nombre del patrón (e.g., 'uuid', 'slug')
     * @param string $regex Expresión regular válida (e.g., '[0-9a-f\-]{36}')
     * @throws InvalidArgumentException si regex no es válida
     * 
     * @example
     * Route::pattern('uuid', '[0-9a-f\-]{36}');
     * Route::pattern('slug', '[a-z0-9\-]+');
     * $route = Route::fromString('/posts/{id:uuid}');
     */
    public static function pattern(string $key, string $regex): void 
    {
        // Validar que sea expresión regular válida
        if (@preg_match("#{$regex}#", '') === false) {
            throw new InvalidArgumentException(
                "Invalid regex pattern for '{$key}': " . (preg_last_error_msg() ?? 'unknown error')
            );
        }
        
        self::$patterns[$key] = $regex;
    }

    /**
     * Convierte una ruta con parámetros en una expresión regular
     * 
     * @param string $route Ruta definida en la acción (e.g., "/users/{id:int}")
     * @return string Expresión regular compilada
     * @throws InvalidArgumentException si tipo de parámetro no existe
     */
    private static function compile(string $route): string 
    {
        return preg_replace_callback(
            '#\{(\w+)(?::(\w+))?\}#',
            function ($matches) use ($route) {
                $name = $matches[1];
                $type = $matches[2] ?? 'string';
                
                // Validar que tipo de parámetro exista
                if (!isset(self::$patterns[$type])) {
                    throw new InvalidArgumentException(
                        "Route pattern type '{$type}' not found in route '{$route}'. " .
                        "Available types: " . implode(', ', array_keys(self::$patterns))
                    );
                }
                
                $regex = self::$patterns[$type];
                return '(?P<' . $name . '>' . $regex . ')';
            },
            $route
        );
    }

    /**
     * Verifica si una ruta solicitada coincide con la ruta definida
     * 
     * @param string $path Ruta solicitada del cliente (e.g., "/users/123")
     * @param string $route Ruta definida en la acción (e.g., "/users/{id:int}")
     * @param array &$params Output: parámetros capturados
     * @return bool true si coincide, false en caso contrario
     */
    public static function matching(string $path, string $route, array &$params = []): bool 
    {
        $regex = self::compile($route);
        
        if (@preg_match('#^' . $regex . '$#', $path, $found)) {
            // Solo extraer parámetros nombrados (filtrar índices numéricos)
            $params = array_filter(
                $found,
                fn($k) => !is_int($k),
                ARRAY_FILTER_USE_KEY
            );
            return true;
        }
        
        return false;
    }
}