> **Archived.** Superseded by [`iotdb-php-client`](https://github.com/iotdb-ecosystem/iotdb-php-client), the maintained PHP client for Apache IoTDB.

# PHP REST Connector

A dependency-free PHP connector for tree-shaped and table-oriented REST query APIs.

## Requirements

- PHP 8.1 or newer
- JSON extension

## Usage

Create a `Connector` with the service URL and credentials, then select `ApiModel::TREE` or `ApiModel::TABLE`. Tree requests can use REST version 1 or 2; table requests use the table endpoint. An optional default catalog is supported for table requests.

Call `query($sql, $rowLimit)` to receive a `QueryResult`, or `execute($sql)` for a non-query statement. Query results expose `columns`, `types`, `rows`, and the original response through `raw`; `first()` and `toAssociativeRows()` provide common access patterns.

Tree result vectors and timestamps are combined into rows. Table results retain their row-oriented values. A custom `Transport` can be injected for alternate HTTP stacks or deterministic tests.

## Tests

Run the protocol and result-mapping tests with:

```sh
php tests/run.php
```

## Provenance

This project is the Apache IoTDB counterpart of [`Yurunsoft/tdengine-restful-connector`](https://github.com/Yurunsoft/tdengine-restful-connector), a TDengine connector integration. Upstream is licensed under MIT; any upstream code adapted for IoTDB remains under that license. Attribution is recorded in [NOTICE](NOTICE).
