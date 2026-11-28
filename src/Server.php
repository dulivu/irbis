<?php 
namespace Irbis;

include 'Common/Tools/Constants.php';
include 'Common/Tools/Functions.php';

// autocargador de clases
// no se cruza con vendor/autoload.php
irbis_loader();

use Closure;
use InvalidArgumentException;
use Irbis\Common\Traits\Singleton;
use Irbis\Common\Traits\Events;
use Irbis\Common\FileSystem\FileConfig;
use Irbis\Http\Request;
use Irbis\Http\Response;
use Irbis\Http\Routing\Router;
use Irbis\App\Controller;
use Irbis\App\Services;
use Irbis\App\Hooks;
use Irbis\Orm\Connector;
use Irbis\Terminal\Controller as TerminalController;


/**
 * Punto de entrada de la aplicación
 *
 * TODO:
 * i18n
 * Cron Jobs
 * 
 * @package 	irbis
 * @author		Jorge Luis Quico C. <jorge.quico@cavia.io>
 * @version		3.0
 */
final class Server 
{
    use Singleton, Events;
    public const VERSION = '3.0';

    public readonly FileConfig $state;
    public readonly Request $request;
    public readonly Router $router;

    # mapeo de controladores registrados
    private array $controllers = [];
    private array $controllers_map = [];
    private array $controllers_post = [];
    
    private function __construct () 
    {
        $this->state = $this->configFileWithDefaults();
        $this->request = Request::fromGlobals();
        $this->router = new Router($this->request);

        $applications = $this->state->get('applications') ?: [];

        foreach ($applications as $alias => $namespace) {
            $ctrl = $this->addController($namespace);
        }
    }

    public function addController(string|Controller $controller, string $name = ''): Controller
    {
        if (is_string($controller)) {
            $controller = Controller::fromNamespace($controller);
        }

        $name = $name ?: $controller::$name;
        $key = $controller->directory->namespace();
        
        if (array_key_exists($name, $this->controllers_map))
            throw new InvalidArgumentException("Controller name '$name' already in use");
        if (array_key_exists($key, $this->controllers))
            throw new InvalidArgumentException("Controller '$key' already registered");

        $this->controllers_map[$name] = $key;
        $this->controllers[$key] = $controller;

        return $controller;
    }

    public function getController(string $name) : ?Controller
    {
        if (array_key_exists($name, $this->controllers_map))
            $name = $this->controllers_map[$name];
        return $this->controllers[$name] ?? null;
    }

    public function walkControllers(callable $fn): void 
    {
        $fn = Closure::fromCallable($fn);
        foreach ($this->controllers as $key => $controller) 
            $fn($controller, $key);
    }

    public static function state(string $key) 
    {
        return self::instance()->state->get($key);
    }

    /**
     * @shortcut
     * encaupsula operaciones necesarias para el arranque
     */
    public static function dispatch (): void
    {
        $self = self::instance();

        // registrar servicios
        $self->walkControllers(function($controller) use ($self) {
            foreach ($controller::$services as $name => $klass) {
                Services::register($name, new $klass());
            }
        });

        // registrar rutas de cada controlador
        $self->walkControllers(function ($controller) use ($self) {
            foreach ($controller->actions() as $action) {
                $self->router->add($action);
            }
        });

        // inicializar controladores, funciones de arranque
        $self->walkControllers(function($controller) use ($self) {
            if (method_exists($controller, 'init'))
                $controller->init($self->request);
        });

        // iniciar transacción
        $connector = Connector::instance();
        $connector->beginTransaction();

        // despachar la petición y obtener la respuesta
        $response = $self->router->dispatch();
        $self->fire('dispatch', response: $response, request: $self->request);

        if ($response->error) {
            $connector->rollBack();
            $connector->resetSchema();
        } else {
            $connector->commit();
            $self->state->save();
            $connector->resetSchema();
        }

        self::exit($response);
    }

    public static function emit(Response $response): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $response->send();
    }

    public static function exit(Response $response): void
    {
        self::emit($response);
        exit;
    }

    private function configFileWithDefaults(): FileConfig
    {
        $state = new FileConfig(STATE_FILE);
        if ($state->isEmpty()) {
            $defaults = [
                'applications' => [],
                'server' => [
                    'debug' => 'on'
                ],
                'database' => [
                    'dsn' => DATABASE_DSN,
                    'user' => DATABASE_USER,
                    'pass' => DATABASE_PASS
                ]
            ];
            foreach ($defaults as $section => $values)
                foreach ($values as $k => $v)
                    $state->set("{$section}.{$k}", $v);
        }

        if ($state->get('http.rate_limit_requests_per_minute') === null) {
            $state->set('http.rate_limit_requests_per_minute', 60);
        }

        $rateLimit = $state->get('http.rate_limit_requests_per_minute');
        if (!is_int($rateLimit) || $rateLimit <= 0) {
            throw new InvalidArgumentException(
                'Invalid http.rate_limit_requests_per_minute: expected an integer greater than zero'
            );
        }

        return $state;
    }
}
