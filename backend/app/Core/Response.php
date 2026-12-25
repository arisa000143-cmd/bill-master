<?php

declare(strict_types=1);

namespace BillMaster\Core;

final class Response
{
    public function __construct(
        private readonly int $status = 200,
        private readonly mixed $body = null,
        private readonly array $headers = ['Content-Type' => 'application/json; charset=utf-8'],
        private readonly bool $isRaw = false
    ) {
    }

    public static function success(mixed $data = null, string $message = 'OK', int $status = 200, array $meta = []): self
    {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }
        return new self($status, $payload);
    }

    public static function paginated(array $items, int $total, int $page, int $perPage, string $message = 'OK'): self
    {
        return self::success($items, $message, 200, [
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 1,
            ],
        ]);
    }

    public static function error(string $message, int $status = 400, string $code = 'bad_request', array $errors = []): self
    {
        $payload = [
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => $code,
                'details' => $errors,
            ],
        ];
        return new self($status, $payload);
    }

    public static function raw(string $content, string $contentType, int $status = 200, array $extraHeaders = []): self
    {
        return new self(
            $status,
            $content,
            array_merge(['Content-Type' => $contentType], $extraHeaders),
            true
        );
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): mixed
    {
        return $this->body;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        if ($this->isRaw) {
            echo (string) $this->body;
            return;
        }
        echo json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
