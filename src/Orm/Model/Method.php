<?php
namespace Irbis\Orm\Model;
use Closure;
use Irbis\Orm\Record;


class Method
{
	/** @var list<Closure>, pila de closures a ejecutar */
	private array $stacked = [];


	public function __construct (public readonly string $name) {}

	public function stack (callable $fn): void
	{
		$this->stacked[] = Closure::fromCallable($fn);
	}

	// Ejecuta el último Closure de la pila y lo quita
	public function call (Record $bind, array $args): mixed
	{
		$fn = array_pop($this->stacked);
		if (!$fn) return null;

		return $fn($bind, ...$args);
	}
}