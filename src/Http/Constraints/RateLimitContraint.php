<?php
namespace Irbis\Http\Constraints;
use Irbis\Common\Interfaces\ConstraintInterface;
use Irbis\Common\Exceptions\HttpException;
use Irbis\Http\Request;
use Irbis\Http\Routing\Action;


class RateLimitConstraint implements ConstraintInterface {
    public function validate(Request $request): ?HttpException {
        $ip = $request->headers->get('X-Forwarded-For') ?? $_SERVER['REMOTE_ADDR'];
        $key = "rate_limit:$ip";
        $count = apcu_fetch($key) ?: 0;
        if ($count >= 60) {  // 60 requests por minuto
            return new HttpException(429, 'Too Many Requests');
        }
        apcu_store($key, $count + 1, 60);
        return null;
    }
}