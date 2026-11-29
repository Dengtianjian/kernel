<?php

namespace kernel\Discuz\Platform;

use kernel\Foundation\Platform\Contracts;
use kernel\Foundation\Platform\Platform;

/**
 * Discuz 平台能力绑定
 *
 * 由 Discuz 入口在构造应用之前调用；内核不反向 import 本类。
 * 重复调用只会用新实例覆盖旧实例，结果一致。
 */
final class PlatformBootstrap
{
  public static function register(): void
  {
    Platform::bind(Contracts\PathProvider::class, new PathProvider());
    Platform::bind(Contracts\NamingProvider::class, new NamingProvider());
    Platform::bind(Contracts\TableNameProvider::class, new TableNameProvider());
    Platform::bind(Contracts\UrlProvider::class, new UrlProvider());
    Platform::bind(Contracts\AuthMiddlewareProvider::class, new AuthMiddlewareProvider());
  }
}