<?php

namespace kernel\Foundation\Platform\Defaults;

use kernel\Foundation\Platform\Contracts\UrlProvider as UrlProviderContract;

/**
 * 独立部署的路由实现：应用内路径直接作为访问路径。
 */
class UrlProvider implements UrlProviderContract
{
  public function route(string $pathName): array
  {
    return [
      "pathName" => $pathName,
      "query" => [],
    ];
  }
}