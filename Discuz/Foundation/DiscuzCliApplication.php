<?php

namespace kernel\Discuz\Foundation;

/**
 * Discuz CLI 应用引导
 *
 * 按 Discuz 前端入口的方式初始化 discuz_application（class_core + C::app()->init()），
 * 让 CLI 拥有与 Web 一致的数据库、设置与插件环境。
 */
final class DiscuzCliApplication
{
  /**
   * 初始化 Discuz 应用
   *
   * @param string|null $projectRoot 站点根目录；不传按插件位置推导
   * @return void
   * @throws \RuntimeException class_core 不存在时抛出
   */
  public static function bootstrap(?string $projectRoot = null): void
  {
    if (defined("IN_DISCUZ") || class_exists("C", false)) {
      return;
    }

    $projectRoot = rtrim($projectRoot ?: dirname(__DIR__, 5), "/\\");
    $coreFile = $projectRoot . "/source/class/class_core.php";
    if (!is_file($coreFile)) {
      throw new \RuntimeException("Discuz core not found: {$coreFile}");
    }

    if (!defined("IN_API")) {
      define("IN_API", true);
    }
    if (!defined("CURSCRIPT")) {
      define("CURSCRIPT", "phpcli");
    }
    if (!defined("APPTYPEID")) {
      define("APPTYPEID", 200);
    }
    if (!defined("DISABLEDEFENSE")) {
      define("DISABLEDEFENSE", true);
    }

    //* class_core 会读取请求相关字段，CLI 下补最小可用的值
    $script = $_SERVER["SCRIPT_FILENAME"] ?? $projectRoot . "/cli";
    $_SERVER["SCRIPT_FILENAME"] = $script;
    $_SERVER["SCRIPT_NAME"] = $_SERVER["SCRIPT_NAME"] ?? "/" . basename($script);
    $_SERVER["PHP_SELF"] = $_SERVER["PHP_SELF"] ?? $_SERVER["SCRIPT_NAME"];
    $_SERVER["HTTP_HOST"] = $_SERVER["HTTP_HOST"] ?? "localhost";
    $_SERVER["REQUEST_SCHEME"] = $_SERVER["REQUEST_SCHEME"] ?? "http";
    $_SERVER["HTTP_USER_AGENT"] = $_SERVER["HTTP_USER_AGENT"] ?? "cli";
    $_SERVER["REQUEST_METHOD"] = $_SERVER["REQUEST_METHOD"] ?? "GET";
    $_SERVER["REMOTE_PORT"] = $_SERVER["REMOTE_PORT"] ?? 0;
    $_SERVER["SERVER_PORT"] = $_SERVER["SERVER_PORT"] ?? 80;
    $_SERVER["REQUEST_URI"] = $_SERVER["REQUEST_URI"] ?? "/";
    $_SERVER["DOCUMENT_ROOT"] = $_SERVER["DOCUMENT_ROOT"] ?? $projectRoot;

    require_once $coreFile;

    $app = \C::app();
    $app->cachelist = [];
    $app->init_db = true;
    $app->init_setting = true;
    $app->init_user = false;
    $app->init_session = false;
    $app->init_cron = false;
    $app->init_misc = false;
    $app->init_mobile = false;
    $app->init();

    //* 核心会开启输出缓冲；CLI 需要即时输出与交互
    while (ob_get_level() > 0) {
      ob_end_clean();
    }
  }
}