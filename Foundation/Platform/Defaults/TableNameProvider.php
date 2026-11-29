<?php

namespace kernel\Foundation\Platform\Defaults;

use kernel\Foundation\Platform\Contracts\TableNameProvider as TableNameProviderContract;

/**
 * 独立部署的表名实现：表名原样返回，不解析应用。
 */
class TableNameProvider implements TableNameProviderContract
{
  public function qualify(string $tableName, callable $appIdResolver): string
  {
    return $tableName;
  }
}