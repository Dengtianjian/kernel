<?php

namespace kernel\Foundation\Runtime;

use kernel\Foundation\Application\Application;
use kernel\Foundation\Application\Applications;
use kernel\Foundation\Exception\Error;

/**
 * 运行时门面
 *
 * 指向当前应用的 {@see AppRuntime}；环境判断直接读宿主常量。
 * 不持有业务状态，也不做多平台抽象。
 */
final class Runtime
{
  /**
   * Discuz 兼容驱动的工厂
   *
   * @var callable|null
   */
  private static $driverFactory = null;

  /**
   * 当前是否为 Discuz
   *
   * @return bool
   */
  public static function isDiscuz(): bool
  {
    return defined("IN_DISCUZ");
  }

  /**
   * 当前是否为 CLI
   *
   * @return bool
   */
  public static function isCli(): bool
  {
    return PHP_SAPI === "cli";
  }

  /**
   * 当前是否为 Web
   *
   * @return bool
   */
  public static function isWeb(): bool
  {
    return !self::isCli();
  }

  /**
   * 当前是否为 Discuz 后台
   *
   * @return bool
   */
  public static function isAdmin(): bool
  {
    return defined("IN_ADMINCP");
  }

  /**
   * 项目名归一化：统一去掉 `gstudio_` 前缀
   *
   * @param string $appId 项目名、目录名或带命名空间的类名
   * @return string
   */
  public static function normalizeAppId($appId): string
  {
    $appId = trim((string) $appId, "\\/ ");
    if ($appId === "") {
      return "";
    }

    if (strpos($appId, "\\") !== false) {
      $appId = explode("\\", $appId)[0];
    }

    $prefix = "gstudio_";
    if (str_starts_with($appId, $prefix)) {
      return substr($appId, strlen($prefix));
    }

    return $appId;
  }

  /**
   * 项目根目录
   *
   * @return string|null
   */
  public static function project(): ?string
  {
    if (self::isDiscuz()) {
      return defined("DISCUZ_ROOT") ? rtrim(\DISCUZ_ROOT, "/\\") : null;
    }

    return dirname(__DIR__, 3);
  }

  /**
   * 注册 Discuz 兼容驱动工厂
   *
   * @param callable|null $factory function (AppRuntime $runtime): object
   * @return void
   */
  public static function driverFactory($factory): void
  {
    self::$driverFactory = $factory;
  }

  /**
   * 为单个应用创建兼容驱动
   *
   * @param AppRuntime $runtime 应用运行时
   * @return object|null
   */
  public static function createDriver(AppRuntime $runtime)
  {
    return self::$driverFactory ? (self::$driverFactory)($runtime) : null;
  }

  /**
   * 当前应用的运行时
   *
   * @return AppRuntime
   * @throws Error 当前没有应用时抛出
   */
  public static function current(): AppRuntime
  {
    $app = Applications::current();
    if ($app === null) {
      throw new Error("当前没有已登记的应用", 500, "500:AppNotRegistered");
    }

    return $app->runtime();
  }

  /**
   * 指定项目的运行时
   *
   * @param string $appId 项目名或目录名
   * @return AppRuntime
   */
  public static function for($appId): AppRuntime
  {
    return new AppRuntime($appId);
  }

  /**
   * 应用根目录
   *
   * @param string|null $appId 项目名；null 取当前应用
   * @return string|null
   */
  public static function appRoot($appId = null)
  {
    return $appId === null ? self::current()->appRoot() : self::for($appId)->appRoot();
  }

  /**
   * 应用目录名
   *
   * @param string|null $appId 项目名；null 取当前应用
   * @return string
   */
  public static function appDirectory($appId = null): string
  {
    return $appId === null ? self::current()->appDirectory() : self::for($appId)->appDirectory();
  }

  /**
   * 应用命名空间根
   *
   * @param string|null $appId 项目名；null 取当前应用
   * @return string
   */
  public static function namespaceRoot($appId = null): string
  {
    return $appId === null ? self::current()->namespaceRoot() : self::for($appId)->namespaceRoot();
  }

  /**
   * 数据目录
   *
   * @param string|null $appId 项目名；null 取当前应用
   * @return string|null
   */
  public static function dataRoot($appId = null)
  {
    return $appId === null ? self::current()->dataRoot() : self::for($appId)->dataRoot();
  }

  /**
   * 存储目录
   *
   * @param string|null $appId 项目名；null 取当前应用
   * @return string|null
   */
  public static function storageRoot($appId = null)
  {
    return $appId === null ? self::current()->storageRoot() : self::for($appId)->storageRoot();
  }

  /**
   * 限定表名
   *
   * @param string $tableName 裸表名
   * @param string|null $appId 项目名；null 取当前应用
   * @return string
   */
  public static function tableName(string $tableName, $appId = null): string
  {
    return $appId === null ? self::current()->tableName($tableName) : self::for($appId)->tableName($tableName);
  }

  /**
   * 应用内路径解析为实际入口
   *
   * @param string $pathName 应用内路径
   * @param string|null $appId 项目名；null 取当前应用
   * @return array{pathName:string,query:array}
   */
  public static function route(string $pathName, $appId = null): array
  {
    return $appId === null ? self::current()->route($pathName) : self::for($appId)->route($pathName);
  }

  /**
   * 全局认证中间件
   *
   * @param string|null $appId 项目名；null 取当前应用
   * @return string
   */
  public static function authMiddleware($appId = null): string
  {
    return $appId === null ? self::current()->authMiddleware() : self::for($appId)->authMiddleware();
  }

  /**
   * 平台记录的已安装版本
   *
   * @param string|null $appId 项目名；null 取当前应用
   * @return string|null
   */
  public static function deploymentVersion($appId = null)
  {
    return $appId === null ? self::current()->deploymentVersion() : self::for($appId)->deploymentVersion();
  }

  /**
   * 持久化版本号
   *
   * @param string $version 版本号
   * @param string|null $appId 项目名；null 取当前应用
   * @return void
   */
  public static function persistVersion(string $version, $appId = null): void
  {
    if ($appId === null) {
      self::current()->persistVersion($version);
      return;
    }

    self::for($appId)->persistVersion($version);
  }

  /**
   * 清理平台侧持久化数据
   *
   * @param string|null $appId 项目名；null 取当前应用
   * @return void
   */
  public static function uninstallData($appId = null): void
  {
    if ($appId === null) {
      self::current()->uninstallData();
      return;
    }

    self::for($appId)->uninstallData();
  }

  /**
   * 应用启动前的运行时准备
   *
   * @param Application $app 应用实例
   * @return void
   */
  public static function prepareApplication(Application $app): void
  {
    $app->runtime()->prepareApplication();
  }
}