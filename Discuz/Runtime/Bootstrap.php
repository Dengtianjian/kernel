<?php

namespace kernel\Discuz\Runtime;

use kernel\Foundation\Runtime\AppRuntime;
use kernel\Foundation\Runtime\Runtime;

/**
 * Discuz 运行时绑定
 *
 * 自动加载器就绪后调用；只注册 Discuz 兼容驱动，不做契约绑定。
 */
final class Bootstrap
{
  public static function register(): void
  {
    Runtime::driverFactory(function (AppRuntime $runtime) {
      return new DiscuzRuntime($runtime);
    });
  }
}