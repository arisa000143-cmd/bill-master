<?php

declare(strict_types=1);

namespace BillMaster\Middleware;

use BillMaster\Core\Env;
use BillMaster\Core\Request;
use BillMaster\Core\Response;

final class RateLimitMiddleware
{
    public static function check(Request $request, ?int $maxRequests = null, ?int $windowSeconds = null): ?Response
    {
        if (Env::get('APP_ENV', 'development') === 'testing') {
            return null;
        }

        $limit = $maxRequests ?? Env::getInt('RATE_LIMIT_MAX_REQUESTS', 120);
        $window = $windowSeconds ?? Env::getInt('RATE_LIMIT_WINDOW_SECONDS', 60);

        $dir = dirname(__DIR__, 2) . '/storage/ratelimit';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $key = hash('sha256', $request->ip() . '|' . $request->path());
        $file = $dir . '/' . $key . '.json';
        $now = time();

        $data = ['count' => 0, 'reset_at' => $now + $window];
        if (is_file($file)) {
            $raw = file_get_contents($file);
            $decoded = $raw ? json_decode($raw, true) : null;
            if (is_array($decoded) && ($decoded['reset_at'] ?? 0) > $now) {
                $data = $decoded;
            }
        }

        $data['count']++;
        file_put_contents($file, json_encode($data), LOCK_EX);

        if ($data['count'] > $limit) {
            return Response::error('Too many requests. Please try again later.', 429, 'rate_limit_exceeded', [
                'retry_after' => max(1, (int) $data['reset_at'] - $now),
            ]);
        }

        return null;
    }
}
