<?php

class Db
{
    public static function connect(): PDO
    {
        $driver = (string) Env::get('DB_CONNECTION', 'pgsql');

        if ($driver !== 'pgsql') {
            throw new RuntimeException("FETCH only supports the pgsql driver, got \"{$driver}\".");
        }

        $host = (string) Env::get('DB_HOST', '127.0.0.1');
        $port = (string) Env::get('DB_PORT', '5432');
        $database = (string) Env::get('DB_DATABASE', '');

        if ($database === '') {
            throw new RuntimeException('DB_DATABASE is empty in .env.');
        }

        $username = (string) Env::get('DB_USERNAME', '');
        $password = (string) Env::get('DB_PASSWORD', '');
        $sslmode = (string) Env::get('DB_SSLMODE', 'prefer');

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s;connect_timeout=10',
            $host,
            $port,
            $database,
            $sslmode
        );

        $attributes = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, $username, $password, $attributes);
        } catch (PDOException $exception) {
            $message = $exception->getMessage();
            $needsEndpoint = str_contains($host, '.neon.tech')
                && (str_contains($message, 'Endpoint ID is not specified') || str_contains($message, 'SNI'));

            if (! $needsEndpoint) {
                throw $exception;
            }

            // Older libpq builds (e.g. XAMPP's PHP 8.0) cannot resolve Neon's
            // SNI endpoint, so pass it explicitly like Neon recommends.
            $endpoint = (string) Env::get('DB_NEON_ENDPOINT', '');
            if ($endpoint === '') {
                $endpoint = explode('.', $host)[0];
            }

            $pdo = new PDO($dsn.';options=endpoint='.$endpoint, $username, $password, $attributes);
        }

        $schema = (string) Env::get('DB_SCHEMA', '');

        if ($schema !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $schema)) {
            $pdo->exec('SET search_path TO "'.$schema.'"');
        }

        return $pdo;
    }
}
