<?php

declare(strict_types=1);

namespace Deploy\Plan;

enum EnvironmentKind: string
{
    case Test = 'test';
    case Production = 'production';

    public static function fromString(string $value): self
    {
        return match (strtolower($value)) {
            'test', 'testing', 'dev', 'development' => self::Test,
            'production', 'prod', 'live' => self::Production,
            default => throw new \InvalidArgumentException("Neznámé prostředí: {$value}"),
        };
    }
}
