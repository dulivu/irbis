<?php
namespace Irbis\Http\Constraints;
use Irbis\Common\Interfaces\ConstraintInterface;
use Irbis\Http\Request;
use Irbis\Common\Exceptions\HttpException;
use Irbis\Http\Routing\Action;
use Irbis\Http\Types\Method;


class MethodConstraint implements ConstraintInterface 
{
    private array $methods; // métodos HTTP permitidos

    public function __construct(string|array $methods = [])
    {
        // Normalizar métodos: strings → Method enums
        $this->methods = array_map(
            fn($str) => Method::ensure($str),
            (array) $methods
        );
    }

    public function validate(Request $request): ?HttpException 
    {
        $allowed = array_map(fn($method) => $method->value, $this->methods);
        if ($allowed && !in_array($request->method->value, $allowed)) {
            return new HttpException(405, "Method {$request->method->value} Not Allowed");
        }
        return null;
    }
}