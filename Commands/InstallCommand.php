<?php

namespace kernel\Commands;

use kernel\Discuz\Foundation\DiscuzCliDatabase;
use kernel\Foundation\Deployment\Deployment;
use kernel\Foundation\Runtime\Runtime;

/**
 * 应用安装命令
 *
 * 命令名 install 在 Setup/Console/Bootstrap 中注册。
 * 在目标应用的 console 下执行：php {appDirectory}/console install
 */
class InstallCommand
{
  /**
   * 命令处理器
   *
   * @param \kernel\Foundation\Console\Console $console 控制台实例
   * @param array $args 位置参数（无）
   * @param array $options 选项参数（无）
   * @return integer 退出码，0 表示成功
   */
  public function handle($console, $args, $options): int
  {
    DiscuzCliDatabase::bootstrap();

    $appId = Runtime::normalizeAppId($console->appId());

    try {
      (new Deployment($appId))->install();
    } catch (\Throwable $th) {
      $console->error($th->getMessage());
      return 1;
    }

    $console->success("Installed: {$appId}");
    return 0;
  }
}