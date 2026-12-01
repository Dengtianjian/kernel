<?php

namespace kernel\Commands;

use kernel\Foundation\FileSystem\Path;
use kernel\Foundation\FileSystem\Zip;
use kernel\Foundation\Runtime\Runtime;

/**
 * 解包命令（基础插件内置）：将应用与内核的 zip 解压回对应目录
 *
 * 用法：
 *   php app/console unpack                    # 应用名取 $console->appId()，内核名取 $console->kernelId()
 *   php kernel/console unpack app             # 从内核控制台运行：位置参数指定应用名
 *   php kernel/console unpack app kernel      # 同时指定应用名与内核名
 *   php kernel/console unpack --app=app --kernel=kernel
 *
 * - 应用名默认取 `$console->appId()`，再解析为实际应用目录；内核名默认取内核实际目录名
 * - 两者均可由位置参数（[app] [kernel]）或选项（--app / --kernel）覆盖
 * - 读取应用根父目录 `.package/`（Discuz: `source/plugin/.package`，独立部署: 项目根 `.package`）下的 {app}.zip / {kernel}.zip，解压回同级 {app} / {kernel} 目录
 * - 归档文件不存在时跳过该目标并告警，不中断其余目标
 */
class UnpackCommand
{
  /** @var string 命令名 */
  protected $name = "unpack";
  /** @var string 命令说明，用于帮助列表 */
  protected $description = "Unpack application and kernel zip archives into directories";

  /**
   * 命令处理器
   *
   * @param \kernel\Foundation\Console\Console $console 控制台实例
   * @param array $args 位置参数：[0] 应用名（可选）、[1] 内核名（可选）
   * @param array $options 选项：app / kernel（可选）
   * @return integer 退出码，0 表示成功
   */
  public function handle($console, $args, $options): int
  {
    $project = Path::project();
    if ($project === null) {
      $console->error("Cannot resolve project root.");
      return 1;
    }

    //* 应用名：位置参数 > --app 选项 > $console->appId()
    $appId = Runtime::normalizeAppId(trim((string) ($args[0] ?? $options["app"] ?? $console->appId())));
    if ($appId === "") {
      $console->error("Cannot determine application name. Pass it as an argument: unpack <app> [kernel]");
      return 1;
    }
    $kernelId = Runtime::normalizeAppId(trim((string) ($args[1] ?? $options["kernel"] ?? basename(Path::kernel()))));
    if ($kernelId === "") {
      $kernelId = Runtime::normalizeAppId(basename(Path::kernel()));
    }
    if ($appId === $kernelId) {
      $console->error("Application and kernel resolve to the same name \"{$appId}\"; pass the application name explicitly (e.g. unpack app).");
      return 1;
    }

    $zip = new Zip();
    $appRoot = Path::root();
    $deployBase = $appRoot === null ? $project : dirname($appRoot);
    $packageDirectory = Path::join($deployBase, ".package");

    $failed = false;
    foreach ([$appId, $kernelId] as $id) {
      $source = $this->findArchive($packageDirectory, $id);
      if ($source === null) {
        $console->warning("Skip: archive not found for \"{$id}\" in {$packageDirectory}");
        continue;
      }

      //* 归档名决定解包目录：gstudio_x.zip → gstudio_x，x.zip → x
      $dir = pathinfo($source, PATHINFO_FILENAME);
      //* 新包顶层自带 identifier 目录，直接解到部署根；旧包仍解到同名目录
      $dest = $this->hasTopLevelDirectory($source, $dir)
        ? $deployBase
        : Path::join($deployBase, $dir);

      if ($zip->unzip($source, $dest)) {
        $console->success("Unpacked {$dir}.zip -> {$dest}");
      } else {
        $console->error("Failed to unpack {$dir}.zip: " . ($zip->lastError() ?? "unknown error"));
        $failed = true;
      }
    }

    return $failed ? 1 : 0;
  }

  /**
   * 查找项目对应的归档
   *
   * 优先 Discuz 形态 `gstudio_{id}.zip`，其次独立部署形态 `{id}.zip`。
   *
   * @param string $directory 归档目录
   * @param string $id 项目名
   * @return string|null
   */
  private function findArchive(string $directory, string $id): ?string
  {
    foreach (["gstudio_" . $id . ".zip", $id . ".zip"] as $file) {
      $path = Path::join($directory, $file);
      if (is_file($path)) {
        return $path;
      }
    }

    return null;
  }

  /**
   * 归档是否自带与归档同名的顶层目录
   *
   * 应用中心包要求 `gstudio_x/` 作为顶层目录；旧包是文件直接位于根目录。
   *
   * @param string $archive 归档路径
   * @param string $directory 顶层目录名
   * @return boolean
   */
  private function hasTopLevelDirectory(string $archive, string $directory): bool
  {
    $zip = new \ZipArchive();
    if ($zip->open($archive) !== true) {
      return false;
    }

    $prefix = $directory . "/";
    $found = false;
    for ($i = 0; $i < $zip->numFiles; $i++) {
      if (str_starts_with($zip->getNameIndex($i), $prefix)) {
        $found = true;
        break;
      }
    }

    $zip->close();

    return $found;
  }
}
