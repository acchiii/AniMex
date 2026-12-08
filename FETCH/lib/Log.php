<?php

class Log
{
    public static function info(string $message): void
    {
        self::write('INFO', $message, STDOUT);
    }

    public static function warn(string $message): void
    {
        self::write('WARN', $message, STDOUT);
    }

    public static function error(string $message): void
    {
        self::write('ERROR', $message, STDERR);
    }

    private static function write(string $level, string $message, $stream): void
    {
        $timestamp = gmdate('H:i:s');
        fwrite($stream, "[{$timestamp}] {$level} {$message}\n");
    }
}
