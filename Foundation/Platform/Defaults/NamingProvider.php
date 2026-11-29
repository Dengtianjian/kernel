<?php

namespace kernel\Foundation\Platform\Defaults;

use kernel\Foundation\Platform\Contracts\NamingProvider as NamingProviderContract;

/**
 * 独立部署的命名实现：应用目录名与命名空间第一段一致。
 */
class NamingProvider implements NamingProviderContract
{
  public function appDirectoryName(string $appId): string
  {
    return $appId;
  }
}