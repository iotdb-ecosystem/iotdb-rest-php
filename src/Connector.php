<?php

declare(strict_types=1);

namespace IoTDB\RestConnector;

use InvalidArgumentException;
use JsonException;
use Throwable;

final class Connector
{
    private readonly string $baseUrl;
    private readonly Transport $transport;

    public function __construct(
        string $baseUrl,
        private readonly string $username,
        private readonly string $password,
        private readonly ApiModel $model = ApiModel::TREE,
        private readonly int $treeApiVersion = 2,
        private readonly ?string $database = null,
        private readonly int $timeoutSeconds = 10,
        ?Transport $transport = null,
    ) {
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('baseUrl must be an absolute HTTP URL without credentials or query parameters.');
        }
        if ($username === '' || $timeoutSeconds < 1 || $timeoutSeconds > 300) {
            throw new InvalidArgumentException('username and a timeout between 1 and 300 seconds are required.');
        }
        if ($model === ApiModel::TREE && !in_array($treeApiVersion, [1, 2], true)) {
            throw new InvalidArgumentException('Tree REST version must be 1 or 2.');
        }
        if ($database === '') {
            throw new InvalidArgumentException('database cannot be empty.');
        }
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = $transport ?? new NativeTransport();
    }

    public function query(string $sql, int $rowLimit = 1000): QueryResult
    {
        if ($sql === '' || trim($sql) !== $sql || $rowLimit < 1 || $rowLimit > 100000) {
            throw new InvalidArgumentException('sql must be non-empty and rowLimit must be between 1 and 100000.');
        }
        $payload = ['sql' => $sql];
        if ($this->model === ApiModel::TABLE) {
            if ($this->database !== null) {
                $payload['database'] = $this->database;
            }
            $payload['row_limit'] = $rowLimit;
        } else {
            $payload[$this->treeApiVersion === 1 ? 'rowLimit' : 'row_limit'] = $rowLimit;
        }

        return ResponseMapper::map($this->post($this->route('query'), $payload), $this->model);
    }

    public function execute(string $sql): array
    {
        if ($sql === '' || trim($sql) !== $sql) {
            throw new InvalidArgumentException('sql must be non-empty and have no surrounding whitespace.');
        }
        $payload = ['sql' => $sql];
        if ($this->model === ApiModel::TABLE && $this->database !== null) {
            $payload['database'] = $this->database;
        }

        return $this->post($this->route('nonQuery'), $payload);
    }

    private function route(string $operation): string
    {
        return $this->model === ApiModel::TABLE
            ? '/rest/table/v1/' . $operation
            : '/rest/v' . $this->treeApiVersion . '/' . $operation;
    }

    private function post(string $route, array $payload): array
    {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new ConnectorException('Request data could not be encoded.', previous: $exception);
        }
        try {
            $response = $this->transport->send($this->baseUrl . $route, [
                'Accept' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($this->username . ':' . $this->password),
                'Content-Type' => 'application/json',
            ], $body, $this->timeoutSeconds);
        } catch (Throwable $exception) {
            throw new ConnectorException('The REST request failed.', previous: $exception);
        }
        try {
            $decoded = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ConnectorException('The REST response was not valid JSON.', $response->status, previous: $exception);
        }
        if (!is_array($decoded)) {
            throw new ConnectorException('The REST response must be a JSON object.', $response->status);
        }
        $serverCode = isset($decoded['code']) && is_numeric($decoded['code']) ? (int) $decoded['code'] : null;
        if ($response->status < 200 || $response->status >= 300 || ($serverCode !== null && !in_array($serverCode, [0, 200], true))) {
            throw new ConnectorException((string) ($decoded['message'] ?? 'The server rejected the request.'), $response->status, $serverCode);
        }

        return $decoded;
    }
}
