<?php

namespace kernel\Setup\Console;

use kernel\Foundation\Console\Console;
use kernel\Foundation\Object\AbilityBaseObject;
use kernel\Commands\Make\MakeAppCommand;
use kernel\Commands\Make\MakeControllerCommand;
use kernel\Commands\Make\MakeModelCommand;
use kernel\Commands\Make\MakeMigrationCommand;
use kernel\Commands\Make\MakeMiddlewareCommand;
use kernel\Commands\InstallCommand;
use kernel\Commands\MigrateCommand;
use kernel\Commands\ScheduleRunCommand;
use kernel\Commands\UninstallCommand;
use kernel\Commands\PackageCommand;
use kernel\Commands\UnpackCommand;

/**
 * 内核 CLI 装配类
 *
 * 在 kernel/console 入口通过 `new Console(Bootstrap::class)` 装配。
 * 构造不接收 Console 实例：Console 就是当前应用，用继承的 app() 回落取到，
 * 再调用其 addCommand() 注册内核命令。
 */
class Bootstrap extends AbilityBaseObject
{
  public function __construct()
  {
    //* 注册内核命令（app() 返回的是 Console 实例，command() 是 Console 的方法）
    $console = $this->app();

    $commands = [
      ["make:app", MakeAppCommand::class, "Create a new application skeleton"],
      ["make:controller", MakeControllerCommand::class, "Create a new controller class"],
      ["make:model", MakeModelCommand::class, "Create a new model class"],
      ["make:middleware", MakeMiddlewareCommand::class, "Create a new middleware class"],
      ["make:migration", MakeMigrationCommand::class, "Create a new migration file"],
      ["migrate", MigrateCommand::class, "Run pending migrations"],
      ["upgrade", MigrateCommand::class, "Apply pending migrations to the current version"],
      ["install", InstallCommand::class, "Install the current application"],
      ["uninstall", UninstallCommand::class, "Uninstall the current application"],
      ["schedule:run", ScheduleRunCommand::class, "Run scheduled tasks (Crons/)"],
      ["package", PackageCommand::class, "Package app and kernel into zip archives"],
      ["unpack", UnpackCommand::class, "Unpack app.zip and kernel.zip into directories"],
    ];

    foreach ($commands as $command) {
      if (class_exists($command[1])) {
        $console->addCommand($command[0], $command[1], $command[2]);
      }
    }
  }
}
