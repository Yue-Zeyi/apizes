<?php

namespace App\Services\Gateway;

/**
 * Small, deliberately bounded JSON-Schema subset used at the gateway edge.
 * Product authors can describe nested request objects without introducing a
 * heavyweight validator into every request. Unsupported keywords are ignored.
 */
class RequestSchemaValidator
{
    public function validate(array $payload, ?array $schema): void
    {
        $this->validateLimits($payload);
        if (! is_array($schema) || $schema === []) {
            return;
        }

        $errors = [];
        $this->validateNode($payload, $schema, '$', $errors);
        if ($errors !== []) {
            throw new GatewayException('REQUEST_INVALID', 422, '请求参数校验失败：'.implode('；', array_slice($errors, 0, 8)));
        }
    }

    private function validateLimits(array $payload): void
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $bytes = is_string($encoded) ? strlen($encoded) : 0;
        $limits = config('apizes.payload_limits', []);
        if ($bytes > (int) ($limits['bytes'] ?? 65536)) {
            throw new GatewayException('REQUEST_INVALID', 422, '请求体超过大小限制');
        }

        $stats = ['fields' => 0, 'max_array_items' => 0, 'depth' => 0];
        $this->collectComplexity($payload, 0, $stats);
        if ($stats['fields'] > (int) ($limits['fields'] ?? 100)) {
            throw new GatewayException('REQUEST_INVALID', 422, '请求体字段数量超过限制');
        }
        if ($stats['max_array_items'] > (int) ($limits['array_items'] ?? 100)) {
            throw new GatewayException('REQUEST_INVALID', 422, '请求体数组项数量超过限制');
        }
        if ($stats['depth'] > (int) ($limits['depth'] ?? 8)) {
            throw new GatewayException('REQUEST_INVALID', 422, '请求体嵌套层级过深');
        }
    }

    private function collectComplexity(mixed $value, int $depth, array &$stats): void
    {
        $stats['depth'] = max($stats['depth'], $depth);
        if (! is_array($value)) {
            return;
        }
        $stats['fields'] += count($value);
        if (! $this->isAssociative($value)) {
            $stats['max_array_items'] = max($stats['max_array_items'], count($value));
        }
        foreach ($value as $child) {
            $this->collectComplexity($child, $depth + 1, $stats);
        }
    }

    private function validateNode(mixed $value, array $schema, string $path, array &$errors): void
    {
        $type = $schema['type'] ?? null;
        if ($type !== null && ! $this->matchesType($value, (string) $type)) {
            $errors[] = $path.' 类型应为 '.$type;
            return;
        }
        if (isset($schema['enum']) && is_array($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $errors[] = $path.' 不在允许范围内';
        }
        if (is_string($value)) {
            if (isset($schema['minLength']) && mb_strlen($value) < (int) $schema['minLength']) {
                $errors[] = $path.' 长度不能小于 '.(int) $schema['minLength'];
            }
            if (isset($schema['maxLength']) && mb_strlen($value) > (int) $schema['maxLength']) {
                $errors[] = $path.' 长度不能超过 '.(int) $schema['maxLength'];
            }
        }
        if (is_array($value) && ($type === 'object' || $this->isAssociative($value))) {
            $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
            foreach (($schema['required'] ?? []) as $required) {
                if (is_string($required) && (! array_key_exists($required, $value) || $value[$required] === null)) {
                    $errors[] = $path.'.'.$required.' 为必填项';
                }
            }
            if (($schema['additionalProperties'] ?? true) === false) {
                foreach ($value as $key => $_item) {
                    if (! array_key_exists((string) $key, $properties)) {
                        $errors[] = $path.'.'.$key.' 不是允许字段';
                    }
                }
            }
            foreach ($properties as $key => $childSchema) {
                if (array_key_exists($key, $value) && is_array($childSchema)) {
                    $this->validateNode($value[$key], $childSchema, $path.'.'.$key, $errors);
                }
            }
        }
        if (is_array($value) && isset($schema['items']) && is_array($schema['items']) && ! $this->isAssociative($value)) {
            foreach ($value as $index => $item) {
                $this->validateNode($item, $schema['items'], $path.'.'.$index, $errors);
            }
        }
    }

    private function matchesType(mixed $value, string $type): bool
    {
        return match ($type) {
            'object' => is_array($value),
            'array' => is_array($value) && ! $this->isAssociative($value),
            'string' => is_string($value),
            'integer' => is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1),
            'number' => is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)),
            'boolean' => is_bool($value),
            'null' => $value === null,
            default => true,
        };
    }

    private function isAssociative(array $value): bool
    {
        return $value !== [] && array_keys($value) !== range(0, count($value) - 1);
    }
}
