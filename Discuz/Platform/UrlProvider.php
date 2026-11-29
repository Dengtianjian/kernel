<?php

namespace kernel\Discuz\Platform;

use kernel\Foundation\Application\Applications;
use kernel\Foundation\Exception\Error;
use kernel\Foundation\Platform\Contracts\UrlProvider as UrlProviderContract;

/**
 * Discuz 平台的路由实现
 *
 * 应用内路径统一走插件入口：`plugin.php?id={appId}&uri={pathName}`。
 */
class UrlProvider implements UrlProviderContract
{
  public function route(string $pathName): array
  {
    $appId = Applications::currentId();
    if ($appId === null || $appId === "") {
      throw new Error("无法生成插件路由：当前没有应用", 500, "500:AppNotRegistered");
    }

    return [
      "pathName" => "plugin.php",
      "query" => [
        "id" => $appId,
        "uri" => $pathName,
      ],
    ];
  }
}