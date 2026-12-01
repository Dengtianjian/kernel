<?php

namespace kernel\Commands;

use kernel\Discuz\Foundation\DiscuzCliDatabase;
use kernel\Foundation\Deployment\Deployment;
use kernel\Foundation\Runtime\Runtime;

/**
 * 应用卸载命令
 *
 * 命令名 uninstall 在 Setup/Console/Bootstrap 中注册。
 * 在目标应用的 console 下执行：php {appDirectory}/console uninstall --force
 */
class UninstallCommand
{
  /**
   * 命令处理器
   *
   * @param \kernel\Foundation\Console\Console $console 控制台实例
   * @param array $args 位置参数（无）
   * @param array $options 选项参数：force 跳过确认
   * @return integer 退出码，0 表示成功
   */
  public function handle($console, $args, $options): int
  {
    DiscuzCliDatabase::bootstrap();

    $appId = Runtime::normalizeAppId($console->appId());

    if (empty($options["force"]) && !$console->confirm("Uninstall \"{$appId}\" and delete its data?", false)) {
      $console->info("Cancelled.");
      return 0;
    }

    try {
      (new Deployment($appId))->uninstall();
    } catch (\Throwable $th) {
      $console->error($th->getMessage());
      return 1;
    }

    $console->success("Uninstalled: {$appId}");
    return 0;
  }
}