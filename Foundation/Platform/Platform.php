<?php

namespace kernel\Foundation\Platform;

use kernel\Foundation\Platform\Contracts;
use kernel\Foundation\Platform\Defaults;

/**
 * 平台能力门面
 *
 * 内核代码只通过本门面取平台能力；只在「独立部署与 Discuz 行为不同」的叶子上分发，
 * 通用逻辑仍留在内核。平台实现由各平台启动代码 {@see PlatformManager::bind()} 绑定，
 * 未绑定时走 {@see Defaults} 下的内核默认实现。
 *
 * 业务与控制器代码不应直接调用本门面——它属于内核内部接缝。
 */
final class Platform
{
  /**
   * 路径能力（项目根、数据目录、存储目录）
   *
   * @return Contracts\PathProvider
   */
  public static function path(): Contracts\PathProvider
  {
    return PlatformManager::resolve(Contracts\PathProvider::class, Defaults\PathProvider::class);
  }

  /**
   * 命名能力（应用目录名）
   *
   * @return Contracts\NamingProvider
   */
  public static function naming(): Contracts\NamingProvider
  {
    return PlatformManager::resolve(Contracts\NamingProvider::class, Defaults\NamingProvider::class);
  }

  /**
   * 表名能力（数据库表名限定）
   *
   * @return Contracts\TableNameProvider
   */
  public static function tables(): Contracts\TableNameProvider
  {
    return PlatformManager::resolve(Contracts\TableNameProvider::class, Defaults\TableNameProvider::class);
  }

  /**
   * 路由能力（应用内路径落到哪个入口）
   *
   * @return Contracts\UrlProvider
   */
  public static function url(): Contracts\UrlProvider
  {
    return PlatformManager::resolve(Contracts\UrlProvider::class, Defaults\UrlProvider::class);
  }

  /**
   * 认证中间件选型
   *
   * @return Contracts\AuthMiddlewareProvider
   */
  public static function authMiddleware(): Contracts\AuthMiddlewareProvider
  {
    return PlatformManager::resolve(Contracts\AuthMiddlewareProvider::class, Defaults\AuthMiddlewareProvider::class);
  }

  /**
   * 绑定平台实现
   *
   * @param class-string $contract 契约接口
   * @param object $instance 实现实例
   * @return object
   */
  public static function bind(string $contract, object $instance): object
  {
    return PlatformManager::bind($contract, $instance);
  }
}