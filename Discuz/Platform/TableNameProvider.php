<?php

namespace kernel\Discuz\Platform;

use kernel\Foundation\Platform\Contracts\TableNameProvider as TableNameProviderContract;

/**
 * Discuz 平台的表名实现
 *
 * 插件表名由「应用 ID + 裸表名」组成，再交给 `DB::table()` 加站点表前缀。
 * 表名里已含 `gstudio` 时视为完整表名，不重复拼接。
 */
class TableNameProvider implements TableNameProviderContract
{
  public function qualify(string $tableName, callable $appIdResolver): string
  {
    if (strpos($tableName, "gstudio") === false) {
      $tableName = implode("_", [$appIdResolver(), $tableName]);
    }

    return \DB::table($tableName);
  }
}