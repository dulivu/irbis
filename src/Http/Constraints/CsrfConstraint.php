<?php
namespace Irbis\Http\Constraints;
use Irbis\Common\Interfaces\ConstraintInterface;
use Irbis\Common\Exceptions\HttpException;
use Irbis\Http\Request;
use Irbis\Http\Routing\Action;


class CsrfConstraint implements ConstraintInterface {
    public function validate(Request $request): ?HttpException {
        // Solo validar métodos modificadores
        $modifyingMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];
        // Si el método de la request no es modificador, no validar CSRF
        if (empty(array_intersect($modifyingMethods, [$request->method->value]))) {
            return null;
        }
        
        $token = $request->input('_csrf');
        $session_token = $_SESSION['_csrf_token'] ?? null;
        if (!hash_equals($token ?? '', $session_token ?? '')) {
            return new HttpException(403, 'CSRF token invalid');
        }
        return null;
    }
}