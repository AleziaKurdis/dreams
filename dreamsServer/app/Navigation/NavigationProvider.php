<?php

declare(strict_types=1);

namespace Dreams\Navigation;

use RuntimeException;

/**
 * Fetches a public serverless-world JSON document and overrides Paths["/"].
 */
final class NavigationProvider
{
    private const RESERVED_NAMES = ['api', 'register', 'login', 'logout', 'placenames', 'account', 'assets', 'public', 'application', 'app', 'config', 'tests', 'docs'];
    private const MAX_RESPONSE_BYTES = 5_242_880;
    private const CONNECT_TIMEOUT_SECONDS = 5;
    private const TOTAL_TIMEOUT_SECONDS = 15;

    /**
     * Parse a clean URL path into a placename and optional canonical destination.
     * The path must be the raw path from REQUEST_URI (before URL decoding).
     */
    public static function parseRequestPath(string $rawPath, callable $canonicalize): ?array
    {
        if ($rawPath === '/' || $rawPath === '') {
            return null;
        }

        $segments = explode('/', trim($rawPath, '/'));
        if (count($segments) < 1 || count($segments) > 3 || in_array('', $segments, true)) {
            throw new RuntimeException('Invalid Dream address.');
        }

        $name = rawurldecode($segments[0]);
        if (preg_match('/\A[A-Za-z0-9._~-]{1,80}\z/D', $name) !== 1) {
            throw new RuntimeException('Invalid placename.');
        }

        if (in_array(strtolower($name), self::RESERVED_NAMES, true)) {
            throw new RuntimeException('Reserved placename.');
        }

        $destination = null;
        if (count($segments) === 2) {
            $position = explode(',', $segments[1]);
            if (count($position) !== 3) {
                throw new RuntimeException('Invalid position.');
            }
            $destination = $canonicalize('/' . $segments[1] . '/0,0,0,1');
        } elseif (count($segments) === 3) {
            $destination = $canonicalize('/' . $segments[1] . '/' . $segments[2]);
        }

        return ['name' => $name, 'destination' => $destination];
    }

    /**
     * Return the transformed document as JSON without persisting or caching it.
     */
    public static function provide(string $sourceUrl, ?string $destination): string
    {
        $json = self::fetchPublicHttpsJson($sourceUrl);
        try {
            $document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('The source did not return valid JSON.', 0, $exception);
        }

        if (!is_array($document)
            || !isset($document['Paths'])
            || !is_array($document['Paths'])
            || !array_key_exists('/', $document['Paths'])
            || !is_string($document['Paths']['/'])) {
            throw new RuntimeException('The source JSON is not a supported Overte serverless-world document.');
        }

        if ($destination !== null) {
            $document['Paths']['/'] = $destination;
        }

        return json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function fetchPublicHttpsJson(string $url): string
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The server does not have the PHP cURL extension enabled.');
        }

        $parts = parse_url($url);
        if (!is_array($parts)
            || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
            || (isset($parts['port']) && (int)$parts['port'] !== 443)) {
            throw new RuntimeException('Only public HTTPS source URLs on port 443 are supported.');
        }

        $host = strtolower(rtrim((string)$parts['host'], '.'));
        if ($host === '' || preg_match('/\A(?=.{1,253}\z)[a-z0-9.-]+\z/D', $host) !== 1) {
            throw new RuntimeException('Invalid source hostname.');
        }

        $addresses = self::resolvePublicAddresses($host);
        $selectedIp = $addresses[0];
        $resolveIp = str_contains($selectedIp, ':') ? '[' . $selectedIp . ']' : $selectedIp;
        $resolveEntry = $host . ':443:' . $resolveIp;

        $body = '';
        $tooLarge = false;
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Unable to initialize the source connection.');
        }

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TOTAL_TIMEOUT_SECONDS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => [$resolveEntry],
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'Dreams-Navigation/1.0',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);

        $success = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($tooLarge) {
            throw new RuntimeException('The source JSON exceeds the 5 MB response limit.');
        }
        if ($success === false || $status !== 200) {
            throw new RuntimeException('Unable to fetch the source JSON (HTTP ' . $status . '). ' . $error);
        }

        return $body;
    }

    /**
     * Resolve every returned A/AAAA address and reject the hostname if any
     * answer is not globally routable. CURLOPT_RESOLVE pins the connection.
     */
    private static function resolvePublicAddresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $records = [$host];
        } else {
            $records = [];
            if (function_exists('dns_get_record')) {
                $dnsRecords = @dns_get_record($host, DNS_A | DNS_AAAA);
                if (is_array($dnsRecords)) {
                    foreach ($dnsRecords as $record) {
                        if (!empty($record['ip'])) {
                            $records[] = $record['ip'];
                        } elseif (!empty($record['ipv6'])) {
                            $records[] = $record['ipv6'];
                        }
                    }
                }
            }
            if ($records === []) {
                $ipv4 = @gethostbynamel($host);
                if (is_array($ipv4)) {
                    $records = $ipv4;
                }
            }
        }

        $records = array_values(array_unique($records));
        if ($records === []) {
            throw new RuntimeException('The source hostname did not resolve.');
        }

        foreach ($records as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('The source hostname resolves to a private or reserved network address.');
            }
        }

        return $records;
    }
}
