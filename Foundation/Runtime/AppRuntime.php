<?php

namespace kernel\Foundation\Runtime;

use kernel\Foundation\Application\Application;
use kernel\Foundation\Application\Applications;
use kernel\Foundation\Exception\Error;
use kernel\Foundation\FileSystem\Path;

/**
 * 单个应用的运行时视图
 *
 * 持有 appId 与可选的 Discuz 兼容驱动。所有与应用相关的路径、表名、URL、
 * 认证与部署版本都从这里取，调用方不再重复传 appId。
 */
class AppRuntime
{
  /**
   * 所属应用实例（骨架运行时可能为 null）
   *
   * @var Application|null
   */
  protected $app;
  /**
   * 项目名（不带 gstudio_ 前缀）
   *
   * @var string
   */
  protected $appId;
  /**
   * Discuz 兼容驱动；独立部署为 null
   *
   * @var object|null
   */
  protected $driver;

  /**
   * @param Application|string|null $app 应用实例或 appId；null 取当前应用
   * @throws Error 无法确定 appId 时抛出
   */
  public function __construct($app = null)
  {
    if ($app instanceof Application) {
      $this->app = $app;
      $this->appId = Runtime::normalizeAppId($app->appId());
    } else {
      $appId = $app ?? Applications::currentId();
      $this->appId = Runtime::normalizeAppId((string) $appId);
    }

    if ($this->appId === "") {
      throw new Error("无法确定运行时应用", 500, "500:AppNotRegistered");
    }

    $this->driver = Runtime::createDriver($this);
  }

  /**
   * 所属应用
   *
   * @return Application|null
   */
  public function application()
  {
    return $this->app;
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
   * 应用目录名
   *
   * Discuz 下带 `gstudio_`，独立部署下与项目名一致。
   *
   * @return string
   */
  public function appDirectory(): string
  {
    if ($this->driver) {
      return $this->driver->appDirectory();
    }

    $project = $this->project();
    if ($project !== null) {
      if (is_dir(Path::join($project, $this->appId))) {
        return $this->appId;
      }

      $prefixed = "gstudio_" . $this->appId;
      if (is_dir(Path::join($project, $prefixed))) {
        return $prefixed;
      }
    }

    return $this->appId;
  }

  /**
   * 应用命名空间根
   *
   * 内核仍是 `kernel`；业务应用沿用 `gstudio_` 命名空间。
   *
   * @return string
   */
  public function namespaceRoot(): string
  {
    if ($this->appId === "kernel") {
      return "kernel";
    }

    $prefixed = "gstudio_" . $this->appId;
    if (class_exists($prefixed . "\\Setup\\Bootstrap") || class_exists($prefixed . "\\Deployment\\Provisioner")) {
      return $prefixed;
    }

    return $this->appId;
  }

  /**
   * 项目根目录
   *
   * @return string|null
   */
  public function project(): ?string
  {
    return $this->driver ? $this->driver->project() : Runtime::project();
  }

  /**
   * 应用根目录
   *
   * @return string|null
   */
  public function appRoot(): ?string
  {
    //* Discuz：插件源码在 kernel 同级目录，不在站点根下
    if ($this->driver) {
      return Path::join(dirname(Path::kernel()), $this->appDirectory());
    }

    $project = $this->project();
    if ($project === null) {
      return null;
    }

    return Path::join($project, $this->appDirectory());
  }

  /**
   * 应用数据目录
   *
   * @return string|null
   */
  public function dataRoot(): ?string
  {
    if ($this->driver) {
      return $this->driver->dataRoot();
    }

    $appRoot = $this->appRoot();

    return $appRoot === null ? null : Path::join($appRoot, "Data");
  }

  /**
   * 应用存储目录
   *
   * @return string|null
   */
  public function storageRoot(): ?string
  {
    if ($this->driver) {
      return $this->driver->storageRoot();
    }

    $appRoot = $this->appRoot();

    return $appRoot === null ? null : Path::join($appRoot, "Storage");
  }

  /**
   * 迁移目录
   *
   * @return string|null
   */
  public function migrationsDirectory(): ?string
  {
    $appRoot = $this->appRoot();

    return $appRoot === null ? null : Path::join($appRoot, "Deployment", "Migrations");
  }

  /**
   * 迁移记录文件
   *
   * @return string|null
   */
  public function migrationsLedger(): ?string
  {
    $dataRoot = $this->dataRoot();

    return $dataRoot === null ? null : Path::join($dataRoot, "migrations.json");
  }

  /**
   * 限定表名
   *
   * @param string $tableName 裸表名
   * @return string
   */
  public function tableName(string $tableName): string
  {
    return $this->driver ? $this->driver->tableName($tableName) : $tableName;
  }

  /**
   * 应用内路径解析为实际入口
   *
   * @param string $pathName 应用内路径
   * @return array{pathName:string,query:array}
   */
  public function route(string $pathName): array
  {
    if ($this->driver) {
      return $this->driver->route($pathName);
    }

    return [
      "pathName" => $pathName,
      "query" => [],
    ];
  }

  /**
   * 全局认证中间件类名
   *
   * @return string
   */
  public function authMiddleware(): string
  {
    if ($this->driver) {
      return $this->driver->authMiddleware();
    }

    return \kernel\Middlewares\GlobalAuthMiddleware::class;
  }

  /**
   * 平台记录的已安装版本
   *
   * @return string|null
   */
  public function deploymentVersion()
  {
    if ($this->driver) {
      return $this->driver->deploymentVersion();
    }

    $dataRoot = $this->dataRoot();
    if ($dataRoot === null) {
      return null;
    }

    $file = Path::join($dataRoot, ".version");
    if (!is_file($file)) {
      return null;
    }

    $version = trim((string) file_get_contents($file));

    return $version !== "" ? $version : null;
  }

  /**
   * 持久化版本号
   *
   * @param string $version 版本号
   * @return void
   */
  public function persistVersion(string $version): void
  {
    if ($this->driver) {
      $this->driver->persistVersion($version);
      return;
    }

    $dataRoot = $this->dataRoot();
    if ($dataRoot === null) {
      throw new Error("无法确定应用数据目录: {$this->appId}", 500, "500:PathNotResolved");
    }

    if (!is_dir($dataRoot) && !mkdir($dataRoot, 0755, true) && !is_dir($dataRoot)) {
      throw new Error("无法创建目录: {$dataRoot}", 500, "500:DirectoryNotWritable");
    }

    if (file_put_contents(Path::join($dataRoot, ".version"), $version) === false) {
      throw new Error("版本记录写入失败: {$this->appId}", 500, "500:VersionWriteFailed");
    }
  }

  /**
   * 卸载时清理平台侧持久化数据
   *
   * @return void
   */
  public function uninstallData(): void
  {
    if ($this->driver) {
      $this->driver->uninstallData();
      return;
    }

    $dataRoot = $this->dataRoot();
    if ($dataRoot === null) {
      return;
    }

    $versionFile = Path::join($dataRoot, ".version");
    if (is_file($versionFile)) {
      unlink($versionFile);
    }
  }

  /**
   * 应用启动前的运行时准备
   *
   * @return void
   */
  public function prepareApplication(): void
  {
    if ($this->driver && $this->app !== null) {
      $this->driver->prepareApplication($this->app);
    }
  }
}