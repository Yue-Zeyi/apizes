<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class ApiResponse
{
    public static function success(mixed $data = null, int $status = 200, array $meta = []): JsonResponse
    {
        $requestId = request()->attributes->get('request_id', 'req_'.Str::ulid());

        return response()->json([
            'request_id' => $requestId,
            'code' => 'OK',
            'message' => 'success',
            'data' => $data,
            'meta' => (object) $meta,
        ], $status)->header('X-Request-Id', $requestId);
    }

    public static function error(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        $requestId = request()->attributes->get('request_id', 'req_'.Str::ulid());

        $payload = [
            'request_id' => $requestId,
            'code' => $code,
            'message' => $message,
            'data' => null,
            'meta' => (object) $details,
        ];
        if (isset($details['errors']) && is_array($details['errors'])) {
            $payload['errors'] = $details['errors'];
        }
        return response()->json($payload, $status)->header('X-Request-Id', $requestId);
    }
}
