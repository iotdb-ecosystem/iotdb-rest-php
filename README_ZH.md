> **已归档。** 由 [`iotdb-php-client`](https://github.com/iotdb-ecosystem/iotdb-php-client) 取代，后者是持续维护的 PHP 客户端。

# PHP REST 连接器

一个无第三方依赖的 PHP 连接器，可访问树形与表格化 REST 查询接口。

## 环境要求

- PHP 8.1 或更高版本
- JSON 扩展

## 使用方式

使用服务地址和凭据创建 `Connector`，并选择 `ApiModel::TREE` 或 `ApiModel::TABLE`。树模型请求可选择 REST v1 或 v2；表模型请求使用表接口。表请求可选传入默认目录名。

调用 `query($sql, $rowLimit)` 获取 `QueryResult`，或调用 `execute($sql)` 执行非查询语句。查询结果提供 `columns`、`types`、`rows` 和原始响应 `raw`；常见读取方式包括 `first()` 与 `toAssociativeRows()`。

树模型的列向量与时间戳会组合为行；表模型结果保留按行排列的数据。可注入自定义 `Transport`，以接入其他 HTTP 客户端或运行确定性测试。

## 测试

运行协议和结果映射测试：

```sh
php tests/run.php
```

## 上游来源

本项目是 [`Yurunsoft/tdengine-restful-connector`](https://github.com/Yurunsoft/tdengine-restful-connector) 的 Apache IoTDB 对应实现，该上游是面向 TDengine 的数据管道集成。上游采用 MIT 协议，本项目改编自上游的部分沿用该协议，署名见 [NOTICE](NOTICE)。
