<?php

namespace kernel\Foundation\Platform\Contracts;

/**
 * 表名能力契约
 *
 * 只决定「裸表名是否要加平台前缀」；查询构造、字段映射等仍由模型自己负责。
 */
interface TableNameProvider
{
  /**
   * 限定表名
   *
   * @param string $tableName 模型声明的裸表名
   * @param callable $appIdResolver 需要应用 ID 时才调用，返回应用 ID
   * @return string 可直接用于查询的表名
   */
  public function qualify(string $tableName, callable $appIdResolver): string;
}