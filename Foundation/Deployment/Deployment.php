<?php

namespace kernel\Foundation\Deployment;

use kernel\Foundation\Application\Application;
use kernel\Foundation\Application\Applications;
use kernel\Foundation\Builtin\Migrator;
use kernel\Foundation\Exception\Error;
use kernel\Foundation\FileSystem\Path;
use kernel\Foundation\Runtime\AppRuntime;
use kernel\Foundation\Runtime\Runtime;

/**
 * 应用部署
 *
 * 安装、升级、卸载与 CLI 迁移共用一个入口；平台差异由 {@see AppRuntime} 收敛，
 * 应用私有步骤由 `{namespaceRoot}\Deployment\Provisioner` 提供。
 */
class Deployment
{
  /**
   * 项目名
   *
   * @var string
   */
  protected $appId;
  /**
   * 应用运行时
   *
   * @var AppRuntime
   */
  protected $runtime;

  /**
   * @param Application|string|null $app 应用实例、项目名；null 取当前应用
   * @throws Error 无法确定应用时抛出
   */
  public function __construct($app = null)
  {
    if ($app instanceof Application) {
      $this->appId = Runtime::normalizeAppId($app->appId());
      $this->runtime = new AppRuntime($app);
    } else {
      $appId = $app ?? Applications::currentId();
      $appId = Runtime::normalizeAppId((string) $appId);
      if ($appId === "") {
        throw new Error("无法确定部署目标应用", 500, "500:AppNotRegistered");
      }

      $this->appId = $appId;
      $this->runtime = Runtime::for($appId);
    }

    if ($this->appId === "") {
      throw new Error("无法确定部署目标应用", 500, "500:AppNotRegistered");
    }
  }

  /**
   * 项目名
   *
   * @return string
   */
  public function appId(): string
  {
    return $this->appId;
  }

  /**
   * 应用运行时
   *
   * @return AppRuntime
   */
  public function runtime(): AppRuntime
  {
    return $this->runtime;
  }

  /**
   * 安装应用
   *
   * @return $this
   */
  public function install()
  {
    $this->ensureDirectories();

    $this->runProvisioner("install");

    $this->migrator()->markAllApplied();

    $version = $this->manifestVersion();
    if ($version === "0.0.0") {
      $version = $this->configVersion() ?: "0.0.0";
    }
    if ($version !== "0.0.0") {
      $this->runtime->persistVersion($version);
    }

    return $this;
  }

  /**
   * 执行升级
   *
   * @param string|null $targetVersion 目标版本；null 取应用配置版本
   * @return string[] 本次执行的迁移 ID
   */
  public function upgrade($targetVersion = null)
  {
    $targetVersion = $targetVersion ?: $this->configVersion();

    $executed = $this->migrator()->run($targetVersion);

    $version = $targetVersion ?: $this->manifestVersion();
    if ($version !== "0.0.0") {
      $this->runtime->persistVersion($version);
    }

    return $executed;
  }

  /**
   * 回滚迁移
   *
   * @param string|null $targetVersion 回滚目标；null 回滚最后一个 batch
   * @return string[] 本次回滚的迁移 ID
   */
  public function rollback($targetVersion = null)
  {
    $rolledBack = $this->migrator()->rollback($targetVersion);

    if ($targetVersion) {
      $this->runtime->persistVersion($targetVersion);
    }

    return $rolledBack;
  }

  /**
   * 卸载应用
   *
   * @return $this
   */
  public function uninstall()
  {
    $this->runProvisioner("uninstall");

    $ledger = $this->runtime->migrationsLedger();
    if ($ledger !== null && is_file($ledger)) {
      unlink($ledger);
    }

    $this->runtime->uninstallData();

    return $this;
  }

  /**
   * 待执行迁移 ID
   *
   * @param string|null $targetVersion 目标版本；null 表示全部
   * @return string[]
   */
  public function pending($targetVersion = null): array
  {
    return $this->migrator()->pending($targetVersion);
  }

  /**
   * 部署状态快照
   *
   * @return array{app_id:string,current_version:string,latest_version:string|null,migrations_dir:string|null,pending:string[]}
   */
  public function status(): array
  {
    return [
      "app_id" => $this->appId,
      "current_version" => self::parseVersion($this->baselineVersion()),
      "latest_version" => $this->runtime->deploymentVersion(),
      "migrations_dir" => $this->runtime->migrationsDirectory(),
      "pending" => $this->pending(),
    ];
  }

  /**
   * 创建数据与存储目录
   *
   * @return void
   * @throws Error 目录创建失败时抛出
   */
  protected function ensureDirectories(): void
  {
    foreach ([$this->runtime->dataRoot(), $this->runtime->storageRoot()] as $directory) {
      if ($directory !== null && !is_dir($directory)) {
        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
          throw new Error("无法创建目录: {$directory}", 500, "500:DirectoryNotWritable");
        }
      }
    }
  }

  /**
   * 调用应用私有部署步骤
   *
   * @param string $method install / uninstall
   * @return void
   */
  protected function runProvisioner(string $method): void
  {
    $class = $this->runtime->namespaceRoot() . "\\Deployment\\Provisioner";
    if (!class_exists($class)) {
      return;
    }

    if (!is_subclass_of($class, AppProvisioner::class)) {
      throw new Error("应用部署类未实现 " . AppProvisioner::class, 500, "500:InvalidProvisioner", $class);
    }

    $app = Applications::get($this->appId);
    if ($app === null) {
      throw new Error("应用 {$this->appId} 尚未登记，无法执行部署", 500, "500:AppNotRegistered");
    }

    $app->call(function (Application $app) use ($class, $method) {
      (new $class())->{$method}($app);
    });
  }

  /**
   * 迁移执行器
   *
   * @return Migrator
   */
  protected function migrator(): Migrator
  {
    $directory = $this->runtime->migrationsDirectory();
    $ledger = $this->runtime->migrationsLedger();
    if ($directory === null || $ledger === null) {
      throw new Error("无法确定迁移目录: {$this->appId}", 500, "500:PathNotResolved");
    }

    return new Migrator(
      $directory,
      $ledger,
      self::parseVersion($this->baselineVersion())
    );
  }

  /**
   * 迁移基线版本
   *
   * @return string
   */
  protected function baselineVersion(): string
  {
    return $this->runtime->deploymentVersion() ?: $this->manifestVersion();
  }

  /**
   * 应用配置版本
   *
   * @return string|null
   */
  protected function configVersion()
  {
    $app = Applications::get($this->appId);
    if ($app === null) {
      return null;
    }

    try {
      $version = $app->config()->get("version");
    } catch (\Throwable $th) {
      return null;
    }

    return is_string($version) && $version !== "" ? $version : null;
  }

  /**
   * 插件 manifest 版本
   *
   * @return string
   */
  protected function manifestVersion(): string
  {
    $appRoot = $this->runtime->appRoot();
    if ($appRoot === null) {
      return "0.0.0";
    }

    $candidates = [
      Path::join($appRoot, "discuz_plugin_" . $this->runtime->appDirectory() . ".json"),
      Path::join($appRoot, "discuz_plugin_gstudio_" . $this->appId . ".json"),
    ];

    foreach ($candidates as $file) {
      if (!is_file($file)) {
        continue;
      }

      $data = json_decode((string) file_get_contents($file), true);
      $version = $data["Data"]["plugin"]["version"] ?? $data["data"]["plugin"]["version"] ?? null;
      if (is_string($version) && $version !== "") {
        return $version;
      }
    }

    return "0.0.0";
  }

  /**
   * 提取三段基础版本号
   *
   * @param string $version 完整版本号
   * @return string
   */
  protected static function parseVersion($version): string
  {
    $parts = explode(".", (string) $version);

    return count($parts) >= 3 ? implode(".", array_slice($parts, 0, 3)) : (string) $version;
  }
}