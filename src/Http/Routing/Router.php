<?php
namespace Irbis\Http\Routing;
use Throwable;
use Irbis\Server;
use Irbis\Common\Exceptions\HttpException;
use Irbis\Http\Request;
use Irbis\Http\Response;


class Router
{
    private Request $request;
    private Response $response;
    private bool $sorted = false;
    private array $queue = [];

    // @param $queue -> [Action, ...] // cola de candidatos en ejecución
    public function __construct (Request $request, array $queue = [])
    {
        $this->request = $request;
        $this->response = new Response();
        foreach ($queue as $action) {
            $this->add($action);
        }
    }

    // agrega actions que coincidan con la ruta
    public function add(Action $action): void
    {
        if ($action->route($this->request->uri->path)) {
            $this->queue[] = $action;
        }
    }

    // order la cola de actions por prioridad
    public function sort(): void 
    {
        usort($this->queue, fn($a, $b) => $a->priority <=> $b->priority);
        $this->sorted = true;
    }

    // ejecuta la cola de actions
    public function dispatch(): Response 
    {
        if (!$this->sorted) {
            $this->sort();
        }

        $action = array_pop($this->queue);

        if (!$action) {
            $this->response->error = new HttpException(404);
            return $this->response;
        }

        return $this->response = $action($this->request, $this->response);
    }
}