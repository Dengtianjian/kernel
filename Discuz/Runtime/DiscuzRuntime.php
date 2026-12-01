<?php

namespace kernel\Discuz\Runtime;

use kernel\Foundation\Application\Application;
use kernel\Foundation\Database\RDB\Drivers\Connections;
use kernel\Foundation\Database\RDB\Drivers\Mysqli\MysqliDriver;
use kernel\Foundation\FileSystem\FileSystem;
use kernel\Foundation\FileSystem\Path;
use kernel\Foundation\Runtime\AppRuntime;
use kernel\Foundation\Runtime\Runtime;

/**
 * Discuz 运行时兼容
 *
 * 只实现与独立部署不同的部分：站点目录、插件表前缀、插件入口、认证中间件、
 * 插件版本与卸载目录。Runtime 门面在 Discuz 下把对应调用转发到这里。
 */
class DiscuzRuntime
{
  /**
   * 所属应用运行时
   *
   * @var AppRuntime
   */
  protected $runtime;

  public function __construct(AppRuntime $runtime)
  {
    $this->runtime = $runtime;
  }

  /**
   * 项目根目录
   *
   * @return string|null
   */
  public function project(): ?string
  {
    return defined("DISCUZ_ROOT") ? rtrim(\DISCUZ_ROOT, "/\\") : null;
  }

  /**
   * 插件目录名
   *
   * @return string
   */
  public function appDirectory(): string
  {
    return "gstudio_" . $this->runtime->appId();
  }

  /**
   * 插件数据目录
   *
   * @return string|null
   */
  public function dataRoot(): ?string
  {
    $project = $this->project();

    return $project === null ? null : Path::join($project, "data", "plugindata", $this->appDirectory());
  }

  /**
   * 插件存储目录
   *
   * @return string|null
   */
  public function storageRoot(): ?string
  {
    $dataRoot = $this->dataRoot();

    return $dataRoot === null ? null : Path::join($dataRoot, "Storage");
  }

  /**
   * 限定插件表名
   *
   * @param string $tableName 裸表名
   * @return string
   */
  public function tableName(string $tableName): string
  {
    if (strpos($tableName, "gstudio") === false) {
      $tableName = "gstudio_" . $this->runtime->appId() . "_" . $tableName;
    }

    return \DB::table($tableName);
  }

  /**
   * 插件入口
   *
   * @param string $pathName 应用内路径
   * @return array{pathName:string,query:array}
   */
  public function route(string $pathName): array
  {
    return [
      "pathName" => "plugin.php",
      "query" => [
        "id" => $this->appDirectory(),
        "uri" => $pathName,
      ],
    ];
  }

  /**
   * 站点认证中间件
   *
   * @return string
   */
  public function authMiddleware(): string
  {
    return \kernel\Discuz\Middlewares\GlobalDiscuzAuthMiddleware::class;
  }

  /**
   * 插件已安装版本
   *
   * @return string|null
   */
  public function deploymentVersion()
  {
    $app = $this->runtime->application();
    if ($app !== null && $app->appId() === $this->runtime->appId()) {
      try {
        $request = $app->request();
        if ($request->query->has("fromversion")) {
          $version = trim((string) $request->query->get("fromversion"));
          if ($version !== "") {
            return $version;
          }
        }
      } catch (\Throwable $th) {
        //* CLI / 安装脚本没有请求上下文
      }
    }

    if (function_exists("getglobal")) {
      $version = \getglobal("setting/plugins/version/" . $this->appDirectory());
      if (is_string($version) && $version !== "") {
        return $version;
      }
    }

    return null;
  }

  /**
   * Discuz 版本由插件管理器维护
   *
   * @param string $version 版本号
   * @return void
   */
  public function persistVersion(string $version): void
  {
  }

  /**
   * 卸载时删除插件数据目录
   *
   * @return void
   */
  public function uninstallData(): void
  {
    $dataRoot = $this->dataRoot();
    if ($dataRoot !== null && is_dir($dataRoot)) {
      FileSystem::deleteDirectory($dataRoot);
    }
  }

  /**
   * 启动前准备：注册 Discuz 数据库连接、写入请求 URI
   *
   * 后台安装/升级/卸载脚本只构造 App、不跑应用 Bootstrap，因此这里统一把
   * Discuz 已建好的 mysqli 连接桥接进内核 RDB。
   *
   * @param Application $app 应用实例
   * @return void
   */
  public function prepareApplication(Application $app): void
  {
    $this->prepareDatabase();

    if (!Runtime::isWeb()) {
      return;
    }

    $uri = isset($_GET["uri"]) ? trim((string) $_GET["uri"]) : "/";
    if ($uri !== "" && function_exists("daddslashes")) {
      $uri = \daddslashes($uri);
    }

    $app->request()->uri($uri);
  }

  /**
   * 用 Discuz 已有连接注册内核数据库驱动
   *
   * @return void
   */
  protected function prepareDatabase(): void
  {
    if (!empty(Connections::getDrivers()) || !class_exists("DB")) {
      return;
    }

    try {
      $curlink = \DB::object()->curlink ?? null;
    } catch (\Throwable $th) {
      return;
    }

    if (!$curlink instanceof \mysqli) {
      return;
    }

    Connections::addDriver(new MysqliDriver($curlink), "default", true);
  }
}