<?php
namespace Irbis\App;
use RuntimeException;
use ReflectionClass;
use ReflectionMethod;
use Irbis\Server;
use Irbis\Http\Routing\Action;
use Irbis\Http\Response;
use Irbis\Common\FileSystem\System;


/**
 * clase base para generar controladores de aplicaciones
 * - ayuda a gestionar información de la aplicación
 * - ayuda a gestionar componentes de la aplicación: bloques de código organizados y reutilizables
 * - ayuda a separar lógica de la aplicación en un paquete encapsulado y acoplable
 */
abstract class Controller 
{

    // características del módulo
    public static $name			= ''; 	    # nombre alías del módulo, simple y de una sóla palabra
    public static $version      = '1.0'; 	# versión del módulo
    public static $depends		= []; 		# dependencias de otros modulos namespaces
    public static $unpackable	= false; 	# true, para aplicaciones que no cumplan con PSR-4
    public static $services     = [];       # registro de servicios ofrecidos

    // declara emisores carácterísticos del controlador
    public static $dataEmitter  = null;
    public static $fileEmitter  = null;
    public static $errorEmitter = null;

    // propiedades
    private $_actions = [];                 # cache de acciones [Actions]
    public readonly Directory $directory;   # objeto para gestión de archivos en el controlador

    public function __construct()
    {
        if (!static::$name) {
            throw new RuntimeException(
                "Controller must have a static property 'name' defined"
            );
        }

        $this->directory = new Directory(
            get_class($this), 
            static::$unpackable ? dirname((new ReflectionClass($this))->getFileName()) : ''
        );
        System::setAlias(static::$name, "{$this->directory}/Views");
    }

    // simula una solicitud http dentro del flujo actual
    // para redirecciones internas y reutilización de lógica de rutas
    public function super(): Response
    {
        $router = Server::instance()->router;
        return $router->dispatch();
    }

    public function forward(Request $request): Response
    {
        // TODO: falta implementar esta funcionalidad
        // $router = new Router($request);
        // TODO: agregar acciones de todos los controladores
        // return $router->dispatch();
        return new Response(); // quitar esto
    }

    // fabrica y devuelve los 'Action's definidos en el controlador
    public function actions(): array
    {
        if ($this->_actions) return $this->_actions;

        $klass = new ReflectionClass($this);
        $klass_methods = $klass->getMethods(ReflectionMethod::IS_FINAL);

        foreach ($klass_methods as $method) {
            $action = $method->getAttributes(Action::class);

            if ($action) {
                $action = $action[0]->newInstance();
                $action->action([$this, $method->name]);
                $this->_actions[] = $action;
            }
        }

        return $this->_actions;
    }

    public static function fromNamespace(string $namespace): Controller 
    {
        $namespace = str_replace('/', '\\', $namespace).'\Controller';
        $namespace = '\\'.trim($namespace, '\\');
        return new $namespace();
    }
}
