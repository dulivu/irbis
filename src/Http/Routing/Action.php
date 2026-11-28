<?php
namespace Irbis\Http\Routing;
use Throwable;
use Attribute;
use Closure;
use InvalidArgumentException;
use Irbis\Common\Interfaces\ConstraintInterface;
use Irbis\Common\Interfaces\EmitterInterface;
use Irbis\Common\Exceptions\HttpException;
use Irbis\Http\Constraints\MethodConstraint;
use Irbis\Http\Request;
use Irbis\Http\Response;
use Irbis\App\Controller;


#[Attribute(Attribute::TARGET_METHOD)]
final class Action
{
    public readonly array $routes;
    public readonly array $constraints;
    public readonly int $priority;

    public ?EmitterInterface $dataEmitter = null; // para emisor de datos
    public ?EmitterInterface $fileEmitter = null; // para emisor de archivos
    public ?EmitterInterface $errorEmitter = null; // para emisor de errores
    
    private ?Controller $controller;
    private Closure $action;

    public function __construct (
        string|array $routes, 
        string|array $constraints = [],
        string $dataEmitter = '',
        string $fileEmitter = '',
        string $errorEmitter = '',
        int $priority = 100
    ) {
        $this->priority = $priority;

        // emisores personalizados para el Action específico
        // se asociarán al Response cuando este sea ejecutado
        if ($dataEmitter) $this->dataEmitter = new $dataEmitter();
        if ($fileEmitter) $this->fileEmitter = new $fileEmitter();
        if ($errorEmitter) $this->errorEmitter = new $errorEmitter();

        // Normalizar rutas: strings → Route objects
        $this->routes = array_map(
            fn($str) => Route::ensure($str),
            (array) $routes
        );

        $this->constraints = $this->ensureConstraints($constraints);
    }

    /**
     * asigna el closure que se ejecutará cuando este Action sea despachado
     * no se incluye en el constructor, por necesidad de:
     * - poder declarar el atributo sin pasar un callable
     */
    public function action (callable $fn): self 
    {
        $this->controller = is_array($fn) ? $fn[0] : null;
        $this->action = Closure::fromCallable($fn);
        return $this;
    }

    public function emitter(Response $response): ?EmitterInterface
    {
        if ($response->isTerminal()) return null;

        $iErrorEmitter = $this->controller::$errorEmitter;
        $iFileEmitter = $this->controller::$fileEmitter;
        $iDataEmitter = $this->controller::$dataEmitter;

        if ($response->error) return $this->errorEmitter ?? ($iErrorEmitter ? new $iErrorEmitter : null);
        if ($response->file) return $this->fileEmitter ?? ($iFileEmitter ? new $iFileEmitter : null);
        return $this->dataEmitter ?? ($iDataEmitter ? new $iDataEmitter : null);
    }

    private function ensureConstraints(array|string $constraints): array
    {
        $constraints = (array) $constraints;

        return array_map(
            function ($classOrInstance) {
                // Si ya es instancia de ConstraintInterface, usar directamente
                if ($classOrInstance instanceof ConstraintInterface) {
                    return $classOrInstance;
                }
                
                // Si es string (nombre de clase), instanciar con validaciones
                if (is_string($classOrInstance)) {
                    // Validar que clase exista
                    if (!class_exists($classOrInstance)) {
                        throw new InvalidArgumentException(
                            "Constraint class '{$classOrInstance}' not found"
                        );
                    }
                    
                    // Validar que implemente ConstraintInterface
                    if (!in_array(ConstraintInterface::class, class_implements($classOrInstance) ?: [])) {
                        throw new InvalidArgumentException(
                            "Constraint '{$classOrInstance}' must implement " . ConstraintInterface::class
                        );
                    }
                    
                    // Instanciar la clase
                    return new $classOrInstance();
                }
                
                // Tipo inválido
                throw new InvalidArgumentException(
                    "Constraint must be string class name or ConstraintInterface instance, " .
                    "got " . gettype($classOrInstance)
                );
            },
            $constraints
        );
    }

    // valida si responde a una ruta especifica
    public function route(string $path): ?Route
    {
        foreach ($this->routes as $route) {
            if ($route->match($path)) return $route;
        }
        return null;
    }

    // valida si cumple con los constraints registrados
    public function constraint(Request $request): ?HttpException
    {
        foreach ($this->constraints as $constraint) {
            $error = $constraint->validate($request);
            if ($error) return $error;
        }
        return null;
    }

    // llama a la acción asociada con la request y response dadas
    private function call(Request $request, Response $response): mixed 
    {
        if (!isset($this->action)) {
            // ponytail: no-op si no hay callable (Attribute sin action asignado aún)
            $this->action = fn($req, $res) => $res;
        }

        return ($this->action)($request, $response);
    }

    // asegura que un valor entregado siempre sea una instancia Response
    public function response(mixed $next, Response $previous): Response 
    {
        if ($previous->isTerminal()) {
            return $previous;
        }

        if ($next === null) {
            return $previous;
        }

        if ($next instanceof Response) {
            return $next;
        }
        
        if (is_string($next) && str_ends_with($next, '.html')) {
            $previous->file($next);
        }
        elseif (
            is_array($next) &&
            is_string($next[0] ?? null) &&
            str_ends_with($next[0], '.html')
        ) {
            $previous->data($next[1] ?? []);
            $previous->file($next[0]);
        } else {
            $previous->data($next);
        }

        return $previous;
    }

    public function __invoke(Request $request, ?Response $response = null): Response 
    {
        // TODO: en Router::add, ya se valida que path hizo match, aqui se vuelve a validar
        $route = $this->route($request->uri->path);
        $error = $route ? $this->constraint($request) : new HttpException(404);
        $response = $response ?: new Response();

        // si no hay route, retornar error 404 ó
        // un constraint puede devolver un HttpException
        // si la condición se cumple impide la ejecución de la acción
        if ($route === null || $error instanceof HttpException) {
            $response->error = $error;
            $response->emitter ??= $this->emitter($response);
            return $response;
        }

        // reestablecer cualquier estado de error y asociar route
        $response->error = null;
        $request->route = $route;

        // ejecutar la acción correspondiente al route, o lanzar error
        try {
            $return = $this->call($request, $response);
            $response = $this->response($return, $response);
        } catch (HttpException $error) {
            $response->error = $error;
        } catch (Throwable $error) {
            $response->error = new HttpException(500, $error->getMessage(), $error);
        } finally {
            $response->emitter ??= $this->emitter($response);
        }

        return $response;
    }

    //* --- shortcuts, api pública recomendada ---

    private static function makeAction(
        string|array $routes,
        callable $fn,
        array|string $constraints = [],
        int $priority = 50
    ): Action {
        // TODO: no está considerando los nuevos parametros: data, file, error
        // estos son para interceptar la forma de emitir una respuesta
        $action = new Action(
            routes: $routes,
            constraints: $constraints,
            priority: $priority
        );

        $action->action($fn);

        return $action;
    }

    public static function get(...$params): Action
    {
        return self::makeAction(...$params, constraints: new MethodConstraint('GET'));
    }

    public static function post(...$params): Action
    {
        return self::makeAction(...$params, constraints: new MethodConstraint('POST'));
    }

    public static function put(...$params): Action
    {
        return self::makeAction(...$params, constraints: new MethodConstraint('PUT'));
    }

    public static function patch(...$params): Action
    {
        return self::makeAction(...$params, constraints: new MethodConstraint('PATCH'));
    }

    public static function delete(...$params): Action
    {
        return self::makeAction(...$params, constraints: new MethodConstraint('DELETE'));
    }
}