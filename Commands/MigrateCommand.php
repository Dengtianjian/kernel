<?php

namespace kernel\Commands;

use kernel\Foundation\Deployment\Deployment;
use kernel\Foundation\FileSystem\Path;
use kernel\Foundation\Runtime\Runtime;

/**
 * 执行迁移命令
 *
 * 命令名 migrate 在 Setup/Console/Bootstrap 中注册（Console::addCommand）。
 *
 * 用法（在目标应用的 console 下执行）：
 *   php {appDirectory}/console migrate
 *   php {appDirectory}/console migrate --to=1.3.3
 *
 * 执行本应用 `Deployment/Migrations` 下尚未记录的迁移；首次没有记录文件时，
 * 按当前版本建立基线（Discuz 读插件设置，独立部署读 .version，最后回退 manifest）。
 */
class MigrateCommand
{
  /**
   * 命令处理器
   *
   * @param \kernel\Foundation\Console\Console $console 控制台实例
   * @param array $args 位置参数（未使用）
   * @param array $options 选项参数：to 目标版本
   * @return integer 退出码，0 表示成功
   */
  public function handle($console, $args, $options): int
  {
    $appId = Runtime::normalizeAppId($console->appId());
    if ($appId === "" || !preg_match("/^[A-Za-z][A-Za-z0-9_]*$/", $appId)) {
      $console->error("App id \"{$appId}\" is invalid.");
      return 1;
    }

    $root = Path::root($appId);
    $data = Path::data($appId);
    if ($root === null || !is_dir($root)) {
      $console->error("App directory not found: {$appId}");
      return 1;
    }
    if ($data === null) {
      $console->error("App data directory not found: {$appId}");
      return 1;
    }

    $migrationsDir = Path::join($root, "Deployment", "Migrations");
    if (!is_dir($migrationsDir)) {
      //* kernel 等基础插件没有迁移目录，按“无待执行迁移”处理
      $console->success("Nothing to migrate.");
      return 0;
    }

    $to = trim((string) ($options["to"] ?? ""));
    $to = $to === "" ? null : $to;

    try {
      $deployment = new Deployment($appId);

      $pending = $deployment->pending($to);
      if (empty($pending)) {
        $console->success("Nothing to migrate.");
        return 0;
      }

      $console->info("Pending migrations:");
      foreach ($pending as $id) {
        $console->line("  - {$id}");
      }

      $executed = $deployment->upgrade($to);
    } catch (\Throwable $th) {
      $console->error($th->getMessage());
      return 1;
    }

    foreach ($executed as $id) {
      $console->success("Applied: {$id}");
    }

    $console->success("Migrated " . count($executed) . " migration(s).");
    return 0;
  }
}