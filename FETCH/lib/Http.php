<?php

/**
 * Tiny cURL helper used by the FETCH clients.
 *
 * Every method returns an array shaped like:
 *   ['ok' => bool, 'status' => int, 'error' => ?string, 'json' => ?array, 'raw' => ?string]
 */
class Http
{
    private const USER_AGENT = 'AnimeHell-FETCH/1.0 (+https://animehell.onrender.com)';

    public static function getJson(string $url, array $headers = [], int $connectTimeout = 3, int $timeout = 10): array
    {
        return self::request('GET', $url, null, $headers, $connectTimeout, $timeout);
    }

    public static function postJson(string $url, string $body, array $headers = [], int $connectTimeout = 3, int $timeout = 10): array
    {
        return self::request('POST', $url, $body, $headers, $connectTimeout, $timeout);
    }

    public static function request(string $method, string $url, ?string $body, array $headers, int $connectTimeout, int $timeout): array
    {
        $handle = curl_init($url);

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_USERAGENT      => self::USER_AGENT,
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($handle, $options);

        $raw = curl_exec($handle);
        $errno = curl_errno($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);

        curl_close($handle);

        if ($raw === false || $errno !== 0) {
            return [
                'ok'     => false,
                'status' => 0,
                'error'  => $error !== '' ? $error : 'curl error '.$errno,
                'json'   => null,
                'raw'    => null,
            ];
        }

        $decoded = json_decode((string) $raw, true);

        return [
            'ok'     => $status >= 200 && $status < 300,
            'status' => $status,
            'error'  => null,
            'json'   => is_array($decoded) ? $decoded : null,
            'raw'    => (string) $raw,
        ];
    }

    /**
     * Fetch many URLs concurrently.
     *
     * @param array<int|string,string> $urls keyed by an identifier
     * @return array<int|string,array> same keys as $urls
     */
    public static function multiGet(array $urls, int $connectTimeout = 3, int $timeout = 15, array $headers = []): array
    {
        if ($urls === []) {
            return [];
        }

        $multi = curl_multi_init();
        $handles = [];

        foreach ($urls as $key => $url) {
            $handle = curl_init($url);

            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_ENCODING       => '',
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_USERAGENT      => self::USER_AGENT,
            ]);

            curl_multi_add_handle($multi, $handle);
            $handles[(string) $key] = $handle;
        }

        $running = null;

        do {
            $status = curl_multi_exec($multi, $running);

            if ($running) {
                if (curl_multi_select($multi, 1.0) === -1) {
                    usleep(1000);
                }
            }
        } while ($running > 0 && $status === CURLM_OK);

        $results = [];

        foreach ($handles as $key => $handle) {
            $raw = curl_multi_getcontent($handle);
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            $httpStatus = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);

            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);

            if ($raw === false || $errno !== 0) {
                $results[$key] = [
                    'ok'     => false,
                    'status' => 0,
                    'error'  => $error !== '' ? $error : 'curl error '.$errno,
                    'json'   => null,
                ];

                continue;
            }

            $decoded = json_decode((string) $raw, true);

            $results[$key] = [
                'ok'     => $httpStatus >= 200 && $httpStatus < 300,
                'status' => $httpStatus,
                'error'  => null,
                'json'   => is_array($decoded) ? $decoded : null,
            ];
        }

        curl_multi_close($multi);

        return $results;
    }
}
