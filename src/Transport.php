<?php

declare(strict_types=1);

namespace IoTDB\RestConnector;

interface Transport
{
    public function send(string $url, array $headers, string $body, int $timeout): HttpResponse;
}
