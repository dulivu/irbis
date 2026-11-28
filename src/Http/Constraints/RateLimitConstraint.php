<?php
namespace Irbis\Http\Constraints;

use Irbis\Common\Interfaces\ConstraintInterface;
use Irbis\Common\Exceptions\HttpException;
use Irbis\Http\Request;
use Irbis\Server;

class RateLimitConstraint implements ConstraintInterface
{
    public function validate(Request $request): ?HttpException
    {
        if (
            !function_exists('apcu_add')
            || !function_exists('apcu_inc')
        ) {
            return new HttpException(503, 'Rate limit unavailable: APCu extension is not available');
        }

        if (function_exists('apcu_enabled') && !apcu_enabled()) {
            return new HttpException(503, 'Rate limit unavailable: APCu is not enabled');
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        if (!is_string($ip) || trim($ip) === '') {
            return new HttpException(500, 'Rate limit unavailable: client IP is missing');
        }

        $rateLimit = Server::state('http.rate_limit_requests_per_minute');
        if (!is_int($rateLimit) || $rateLimit <= 0) {
            return new HttpException(
                500,
                'Rate limit configuration invalid: http.rate_limit_requests_per_minute must be an integer greater than zero'
            );
        }

        $window = intdiv(time(), 60);
        $key = 'rate_limit:' . hash('sha256', $ip) . ':' . $window;

        $ttl = 120;
        if (!apcu_add($key, 1, $ttl)) {
            $count = apcu_inc($key, 1);
            if (!is_int($count)) {
                return new HttpException(503, 'Rate limit unavailable: APCu could not increment the request count');
            }
        } else {
            $count = 1;
        }

        if ($count > $rateLimit) {
            return new HttpException(429, 'Too Many Requests');
        }

        return null;
    }
}
