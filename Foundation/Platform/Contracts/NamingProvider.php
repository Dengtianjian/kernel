<?php

namespace kernel\Foundation\Platform\Contracts;

/**
 * 命名能力契约
 *
 * 解决「命名空间第一段与应用目录名不一致」的问题：Discuz 插件目录统一带
 * `gstudio_` 前缀，命名空间不带。
 */
interface NamingProvider
{
  /**
   * 应用目录名
   *
   * @param string $appId 命名空间第一段（应用 ID）
   * @return string 实际目录名
   */
  public function appDirectoryName(string $appId): string;
}