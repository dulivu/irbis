<?php
namespace Irbis\Http\Constraints;
use Irbis\Common\Interfaces\ConstraintInterface;
use Irbis\Common\Exceptions\HttpException;
use Irbis\Http\Request;
use Irbis\Http\Routing\Action;


class CsrfConstraint implements ConstraintInterface {
    public function validate(Request $request): ?HttpException {
        $modifyingMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];
        if (!in_array($request->method->value, $modifyingMethods, true)) {
            return null;
        }

        $token = $request->input('_csrf');
        $session_token = $_SESSION['_csrf_token'] ?? null;

        if (!is_string($token) || !is_string($session_token)
            || trim($token) === '' || trim($session_token) === ''
        ) {
            return new HttpException(403, 'CSRF token invalid');
        }

        if (!hash_equals($session_token, $token)) {
            return new HttpException(403, 'CSRF token invalid');
        }

        return null;
    }
}