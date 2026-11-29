<?php

namespace kernel\Discuz\Platform;

use kernel\Foundation\Platform\Contracts\NamingProvider as NamingProviderContract;

/**
 * Discuz 平台的命名实现
 *
 * 插件目录统一带 `gstudio_` 前缀，命名空间不带；已带前缀时原样返回。
 */
class NamingProvider implements NamingProviderContract
{
  public function appDirectoryName(string $appId): string
  {
    $prefix = "gstudio_";

    if ($appId === "" || str_starts_with($appId, $prefix)) {
      return $appId;
    }

    return $prefix . $appId;
  }
}