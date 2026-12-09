<?php

declare(strict_types=1);

namespace IoTDB\RestConnector;

enum ApiModel: string
{
    case TREE = 'tree';
    case TABLE = 'table';
}
