<?php

declare(strict_types=1);

use IoTDB\RestConnector\ApiModel;
use IoTDB\RestConnector\Connector;
use IoTDB\RestConnector\ConnectorException;
use IoTDB\RestConnector\HttpResponse;
use IoTDB\RestConnector\Transport;

require __DIR__ . '/../src/ApiModel.php';
require __DIR__ . '/../src/HttpResponse.php';
require __DIR__ . '/../src/Transport.php';
require __DIR__ . '/../src/NativeTransport.php';
require __DIR__ . '/../src/ConnectorException.php';
require __DIR__ . '/../src/QueryResult.php';
require __DIR__ . '/../src/ResponseMapper.php';
require __DIR__ . '/../src/Connector.php';

final class FakeTransport implements Transport
{
    public array $calls = [];

    public function __construct(private array $responses = [])
    {
    }

    public function send(string $url, array $headers, string $body, int $timeout): HttpResponse
    {
        $this->calls[] = compact('url', 'headers', 'body', 'timeout');
        return array_shift($this->responses) ?? new HttpResponse(200, '{"code":200,"values":[]}');
    }
}

function expectSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
    }
}

function expectThrows(callable $callback, string $class): void
{
    try {
        $callback();
    } catch (Throwable $exception) {
        if ($exception instanceof $class) {
            return;
        }
        throw $exception;
    }

    throw new RuntimeException('Expected exception: ' . $class);
}

$treeTransport = new FakeTransport([
    new HttpResponse(200, json_encode([
        'code' => 200,
        'expressions' => ['root.plant.unit.temperature', 'root.plant.unit.humidity'],
        'dataTypes' => ['FLOAT', 'FLOAT'],
        'timestamps' => [1000, 2000],
        'values' => [[21.5, 22.0], [48.0, 49.5]],
    ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)),
]);
$treeConnector = new Connector('http://localhost:18080', 'reader', 'secret', ApiModel::TREE, transport: $treeTransport);
$treeResult = $treeConnector->query('SELECT * FROM root.plant.unit', 20);
expectSame('/rest/v2/query', parse_url($treeTransport->calls[0]['url'], PHP_URL_PATH), 'Tree endpoint');
expectSame(20, json_decode($treeTransport->calls[0]['body'], true, 512, JSON_THROW_ON_ERROR)['row_limit'], 'Tree row limit');
expectSame('Basic ' . base64_encode('reader:secret'), $treeTransport->calls[0]['headers']['Authorization'], 'Basic authentication');
expectSame(['Time', 'root.plant.unit.temperature', 'root.plant.unit.humidity'], $treeResult->columns, 'Tree column names');
expectSame(['TIMESTAMP', 'FLOAT', 'FLOAT'], $treeResult->types, 'Tree column types');
expectSame([[1000, 21.5, 48.0], [2000, 22.0, 49.5]], $treeResult->rows, 'Tree timestamp and column vectors');
expectSame([['Time' => 1000, 'root.plant.unit.temperature' => 21.5, 'root.plant.unit.humidity' => 48.0]], [$treeResult->toAssociativeRows()[0]], 'Tree associative result');

$treeV1Transport = new FakeTransport([
    new HttpResponse(200, '{"code":200,"columnNames":["name","ttl"],"values":[["root.plant.sensor","root.weather.sensor"],["INF","INF"]]}'),
]);
$treeV1Connector = new Connector('http://localhost:18080', 'reader', 'secret', ApiModel::TREE, 1, transport: $treeV1Transport);
$treeV1Result = $treeV1Connector->query('SHOW TIMESERIES', 15);
expectSame('/rest/v1/query', parse_url($treeV1Transport->calls[0]['url'], PHP_URL_PATH), 'Tree v1 endpoint');
expectSame(15, json_decode($treeV1Transport->calls[0]['body'], true, 512, JSON_THROW_ON_ERROR)['rowLimit'], 'Tree v1 row limit');
expectSame([['root.plant.sensor', 'INF'], ['root.weather.sensor', 'INF']], $treeV1Result->rows, 'Tree v1 metadata columns');

$aggregateResult = IoTDB\RestConnector\ResponseMapper::map([
    'expressions' => ['count(root.plant.unit.temperature)', 'avg(root.plant.unit.temperature)'],
    'dataTypeList' => ['INT64', 'DOUBLE'],
    'values' => [[3], [22.5]],
], ApiModel::TREE);
expectSame(['count(root.plant.unit.temperature)', 'avg(root.plant.unit.temperature)'], $aggregateResult->columns, 'Aggregate names');
expectSame([[3, 22.5]], $aggregateResult->rows, 'Aggregate values without timestamps');

$showResult = IoTDB\RestConnector\ResponseMapper::map([
    'columnNames' => ['database', 'ttl'],
    'values' => [['root.plant', 'root.weather'], ['INF', 'INF']],
], ApiModel::TREE);
expectSame([['root.plant', 'INF'], ['root.weather', 'INF']], $showResult->rows, 'Metadata values are column vectors');

$existingTimeResult = IoTDB\RestConnector\ResponseMapper::map([
    'column_names' => ['Time', 'temperature'],
    'data_types' => ['TIMESTAMP', 'FLOAT'],
    'timestamps' => [3000, 4000],
    'values' => [[19.5, 20.0]],
], ApiModel::TREE);
expectSame(['Time', 'temperature'], $existingTimeResult->columns, 'Existing time name');
expectSame([[3000, 19.5], [4000, 20.0]], $existingTimeResult->rows, 'Existing time name uses separate timestamps once');

$embeddedTimeResult = IoTDB\RestConnector\ResponseMapper::map([
    'column_names' => ['time', 'temperature'],
    'data_types' => ['TIMESTAMP', 'FLOAT'],
    'timestamps' => [5000, 6000],
    'values' => [[5000, 6000], [20.5, 21.0]],
], ApiModel::TREE);
expectSame([[5000, 20.5], [6000, 21.0]], $embeddedTimeResult->rows, 'Existing time values are not duplicated');

$emptyTreeResult = IoTDB\RestConnector\ResponseMapper::map([
    'expressions' => ['root.plant.unit.temperature'],
    'dataTypes' => ['FLOAT'],
    'timestamps' => [],
    'values' => [],
], ApiModel::TREE);
expectSame([], $emptyTreeResult->rows, 'Empty Tree query');

$tableTransport = new FakeTransport([
    new HttpResponse(200, json_encode([
        'code' => 200,
        'column_names' => ['time', 'site', 'temperature'],
        'data_types' => ['TIMESTAMP', 'STRING', 'DOUBLE'],
        'values' => [[5000, 'north', 22.5], [6000, 'south', 18.25]],
    ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)),
    new HttpResponse(200, json_encode([
        'code' => 200,
        'data' => [
            'column_names' => ['time', 'temperature'],
            'data_types' => ['TIMESTAMP', 'DOUBLE'],
            'values' => [[7000, 24.5]],
        ],
    ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)),
]);
$tableConnector = new Connector('http://localhost:18080', 'reader', 'secret', ApiModel::TABLE, database: 'telemetry', transport: $tableTransport);
$tableResult = $tableConnector->query('SELECT time, site, temperature FROM readings');
expectSame('/rest/table/v1/query', parse_url($tableTransport->calls[0]['url'], PHP_URL_PATH), 'Table endpoint');
expectSame('telemetry', json_decode($tableTransport->calls[0]['body'], true, 512, JSON_THROW_ON_ERROR)['database'], 'Table database selection');
expectSame(['time', 'site', 'temperature'], $tableResult->columns, 'Table column names');
expectSame([[5000, 'north', 22.5], [6000, 'south', 18.25]], $tableResult->rows, 'Table row values');
$nestedResult = $tableConnector->query('SELECT time, temperature FROM readings');
expectSame([[7000, 24.5]], $nestedResult->rows, 'Nested Table result envelope');

$namedRows = IoTDB\RestConnector\ResponseMapper::map([
    'column_names' => ['time', 'temperature'],
    'rows' => [['time' => 8000, 'temperature' => 25.0]],
], ApiModel::TABLE);
expectSame([[8000, 25.0]], $namedRows->rows, 'Named Table rows');

$errorConnector = new Connector('http://localhost:18080', 'reader', 'secret', transport: new FakeTransport([
    new HttpResponse(200, '{"code":509,"message":"request rejected"}'),
]));
expectThrows(fn () => $errorConnector->query('SELECT * FROM root.plant.unit'), ConnectorException::class);

echo "PASS: Tree and Table protocol mapping, routing, and errors\n";
