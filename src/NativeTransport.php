<?php

declare(strict_types=1);

namespace IoTDB\RestConnector;

use RuntimeException;

final class NativeTransport implements Transport
{
    public function send(string $url, array $headers, string $body, int $timeout): HttpResponse
    {
        $formattedHeaders = [];
        foreach ($headers as $name => $value) {
            $formattedHeaders[] = $name . ': ' . $value;
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $formattedHeaders),
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]);
        $responseBody = @file_get_contents($url, false, $context);
        if ($responseBody === false) {
            throw new RuntimeException('The REST endpoint could not be reached.');
        }
        $statusLine = $http_response_header[0] ?? '';
        if (!preg_match('/\s(\d{3})\s/', $statusLine, $matches)) {
            throw new RuntimeException('The REST response has no HTTP status.');
        }

        return new HttpResponse((int) $matches[1], $responseBody);
    }
}
