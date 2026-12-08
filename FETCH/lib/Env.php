<?php

/**
 * Minimal .env reader (no Laravel / no vlucas/phpdotenv).
 *
 * Values already present in the real environment win over the .env file,
 * mirroring Laravel's behaviour.
 */
class Env
{
    /** @var array<string,string> */
    private static array $values = [];

    public static function load(string $path): void
    {
        self::$values = [];

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Env file not found or unreadable: {$path}");
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException("Unable to read env file: {$path}");
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] === '#') {
                continue;
            }

            if (stripos($line, 'export ') === 0) {
                $line = trim(substr($line, 7));
            }

            $equals = strpos($line, '=');
            if ($equals === false) {
                continue;
            }

            $key = trim(substr($line, 0, $equals));
            if ($key === '' || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }

            self::$values[$key] = self::parseValue(trim(substr($line, $equals + 1)));
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $fromEnvironment = getenv($key);
        if ($fromEnvironment !== false && $fromEnvironment !== '') {
            return $fromEnvironment;
        }

        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }

        return $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key);

        return $value === null || $value === '' ? $default : (int) $value;
    }

    /**
     * @return array<string,string>
     */
    public static function all(): array
    {
        return self::$values;
    }

    private static function parseValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $quote = $value[0];
        if ($quote === '"' || $quote === "'") {
            $closing = strrpos($value, $quote);

            if ($closing !== false && $closing > 0) {
                $inner = substr($value, 1, $closing - 1);

                if ($quote === '"') {
                    return str_replace(
                        ['\\n', '\\r', '\\t', '\\"', '\\\\'],
                        ["\n", "\r", "\t", '"', '\\'],
                        $inner
                    );
                }

                return str_replace(["\\'", '\\\\'], ["'", '\\'], $inner);
            }
        }

        return $value;
    }
}
