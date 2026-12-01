<?php

namespace kernel\Commands;

use kernel\Commands\Support\DiscuzReleaseBuilder;
use kernel\Foundation\FileSystem\FileSystem;
use kernel\Foundation\FileSystem\Path;
use kernel\Foundation\FileSystem\Zip;
use kernel\Foundation\Runtime\Runtime;

/**
 * 打包命令（基础插件内置）：将业务应用与内核目录分别打包为 zip
 *
 * 用法：
 *   php app/console package                    # 应用名取 $console->appId()，内核名取 $console->kernelId()
 *   php kernel/console package app             # 从内核控制台运行：位置参数指定应用名
 *   php kernel/console package app kernel      # 同时指定应用名与内核名
 *   php kernel/console package --app=app --kernel=kernel
 *
 * - 应用名默认取 `$console->appId()`，再解析为实际应用目录（Discuz 下带 gstudio_ 前缀）
 * - 内核名默认取内核实际目录名
 * - 两者均可由位置参数（[app] [kernel]）或选项（--app / --kernel）覆盖
 * - `--profile`：打包形态（默认 `x5`）。`x5` = Discuz! X5.0 插件版（manifest version
 *   自动声明为 X5.0）；`framework` = 纯框架版（剔除 Discuz/ 与 X5 品类适配目录 oss/、pay/
 *   及两份插件 manifest，version 独立管理）；`discuz` = Discuz 裁剪版，只打包 kernel，
 *   并按内置排除清单排除文件
 * - 输出到项目根 `.package/`：`.package/{app}.zip` / `.package/{kernel}.zip`；打包前删除旧 zip
 * - 按内置忽略名单排除 .git、vendor、Data、Storage、Secrets 等
 */
class PackageCommand
{
  /** @var string 命令名 */
  protected $name = "package";
  /** @var string 命令说明，用于帮助列表 */
  protected $description = "Package the application and kernel into zip archives";

  /**
   * 打包形态（profile）→ 追加忽略名单 / manifest version 覆写
   *
   * - x5：Discuz! X5.0 插件版（默认）——全量内容，manifest version 声明为 X5.0
   * - framework：纯框架版——剔除 Discuz/、X5 品类适配目录（oss/、pay/）与插件 manifest
   * - discuz：Discuz 裁剪版——只打 kernel，按内置排除清单复制后压缩
   *
   * @var array<string,array{ignore:string[],manifests:array<string,string>,kernelOnly?:bool}>
   */
  const PROFILES = [
    "x5" => [
      "ignore" => [
        "Commands",
        "Console",
        "console",
        "composer.json"
      ],
      "manifests" => [
        "discuz_plugin_gstudio_kernel.json" => "X5.0"
      ]
    ],
    "framework" => [
      "ignore" => [
        "/Discuz",
        "/oss",
        "/pay",
        "discuz_plugin_gstudio_kernel.json"
      ],
      "manifests" => []
    ],
    "discuz" => [
      "ignore" => [
        "/vendor/",
        "/Storage/",
        "/Data/",

        "/Commands/Make/",
        "/Commands/PackageCommand.php",
        "/Commands/UnpackCommand.php",
        "/Commands/Support/",

        "/index.php",
        "/Routes/index.php",
        "/Controllers/Main/IndexController.php",

        "/Modules/Aliyun/",
        "/Discuz/Foundation/DiscuzOssAdapterTrait.php",

        "/Foundation/Database/MongoDB/",
        "/Foundation/Database/RDB/Drivers/PDO/",

        "/Assets/",
        "/Configs/Config.example.php",
        "/Configs/Config.local.php",
        "/.github/",
        "/README.md",
        "/composer.json",
        "/composer.lock",
        "/docs/"
      ],
      "manifests" => [
        "discuz_plugin_gstudio_kernel.json" => "X5.0"
      ],
      "kernelOnly" => true
    ]
  ];

  /**
   * 打包忽略名单（追加进 Zip 的 ignore 列表）
   * @var array<int,string>
   */
  const IGNORE = [
    ".git",
    ".github",
    ".gitattributes",
    ".gitignore",
    "Config.local.php",
    "Config.development.php",
    "Config.example.php",
    "/vendor",
    "/Data",
    "/Storage",
    "/Secrets",
    "404.html",
    "composer.lock"
  ];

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

    $outputDirectory = $this->prepareOutputDirectory($project, $console);
    if ($outputDirectory === null) {
      return 1;
    }

    //* 打包形态：--profile=x5（默认）/ framework / discuz
    $profile = strtolower((string) ($options["profile"] ?? "x5"));
    if (!isset(self::PROFILES[$profile])) {
      $console->error("Unknown profile \"{$profile}\". Available: " . implode(", ", array_keys(self::PROFILES)));
      return 1;
    }

    //* Discuz 裁剪版只打包 kernel，按内置排除清单复制后压缩
    if ($profile === "discuz") {
      $kernelName = basename(trim((string) ($options["kernel"] ?? $args[1] ?? $args[0] ?? basename(Path::kernel()))));
      if ($kernelName === "" || $kernelName === ".") {
        $kernelName = basename(Path::kernel());
      }

      return $this->packageDiscuz($console, $outputDirectory, $kernelName);
    }

    //* 应用名：位置参数 > --app 选项 > $console->appId()；再解析为实际目录名
    $appId = Runtime::normalizeAppId(trim((string) ($args[0] ?? $options["app"] ?? $console->appId())));
    if ($appId === "") {
      $console->error("Cannot determine application name. Pass it as an argument: package <app> [kernel]");
      return 1;
    }
    $appName = Runtime::for($appId)->appDirectory();
    //* 内核名默认取内核实际目录名
    $kernelName = trim((string) ($args[1] ?? $options["kernel"] ?? basename(Path::kernel())));
    if ($appName === $kernelName) {
      $console->error("Application and kernel resolve to the same name \"{$appName}\"; pass the application name explicitly (e.g. package app).");
      return 1;
    }

    $profileIgnore = self::PROFILES[$profile]["ignore"];
    $manifestVersions = self::PROFILES[$profile]["manifests"];

    $zip = new Zip();
    $zip->exclude(array_merge(self::IGNORE, $profileIgnore));

    $targets = [
      $appName => $appName . ".zip",
      $kernelName => $kernelName . ".zip",
    ];

    $failed = false;
    foreach ($targets as $dir => $out) {
      $source = $project . "/" . $dir;
      $output = Path::join($outputDirectory, $out);

      if (!is_dir($source)) {
        $console->warning("Skip: directory not found: {$source}");
        continue;
      }
      if (is_file($output)) {
        unlink($output);
      }

      //* profile 的 manifest version 覆写（仅 kernel 打包；x5 形态声明 X5.0，幂等）
      foreach ($manifestVersions as $manifestFile => $version) {
        $manifestPath = $source . "/" . $manifestFile;
        if (is_file($manifestPath)) {
          $manifest = json_decode((string) file_get_contents($manifestPath), true);
          if (is_array($manifest) && (($manifest["Data"]["version"] ?? null) !== $version)) {
            $manifest["Data"]["version"] = $version;
            file_put_contents(
              $manifestPath,
              json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
            $console->success("Manifest version set to {$version}: {$manifestFile}");
          }
        }
      }

      if ($zip->zipDirectory($source, $output)) {
        $console->success("Packed {$dir} -> .package/{$out} (profile: {$profile})");
      } else {
        $console->error("Failed to pack {$dir}: " . ($zip->lastError() ?? "unknown error"));
        $failed = true;
      }
    }

    return $failed ? 1 : 0;
  }

  /**
   * 打包 Discuz 裁剪版 kernel
   *
   * @param \kernel\Foundation\Console\Console $console 控制台
   * @param string $outputDirectory 输出目录
   * @param string $kernelName 输出 zip 名称
   * @return integer 退出码
   */
  private function packageDiscuz($console, string $outputDirectory, string $kernelName): int
  {
    $sourceRoot = Path::kernel();
    $staging = Path::join(sys_get_temp_dir(), "discuz_kernel_" . bin2hex(random_bytes(6)));
    $output = Path::join($outputDirectory, $kernelName . ".zip");

    try {
      $builder = new DiscuzReleaseBuilder(
        $sourceRoot,
        $staging,
        self::PROFILES["discuz"]["ignore"],
        false
      );
      $stats = $builder->build();

      $this->applyManifestVersions($staging, self::PROFILES["discuz"]["manifests"], $console);

      if (is_file($output) && !unlink($output)) {
        throw new \RuntimeException("Unable to remove old package: {$output}");
      }

      $zip = new Zip();
      $zip->exclude(self::IGNORE);
      if (!$zip->zipDirectory($staging, $output)) {
        throw new \RuntimeException("Failed to pack {$kernelName}: " . ($zip->lastError() ?? "unknown error"));
      }
    } catch (\Throwable $th) {
      $console->error($th->getMessage());
      return 1;
    } finally {
      FileSystem::deleteDirectory($staging);
    }

    $console->success("Packed {$kernelName} -> .package/{$kernelName}.zip (profile: discuz)");
    $console->info("Files: {$stats["files"]}, directories: {$stats["directories"]}, skipped: {$stats["skipped"]}");
    return 0;
  }

  /**
   * 准备输出目录
   *
   * @param string $project 项目根
   * @param \kernel\Foundation\Console\Console $console 控制台
   * @return string|null
   */
  private function prepareOutputDirectory(string $project, $console): ?string
  {
    $directory = Path::join($project, ".package");
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
      $console->error("Cannot create output directory: {$directory}");
      return null;
    }

    return $directory;
  }

  /**
   * 在暂存目录中覆写 manifest 版本
   *
   * @param string $directory 暂存目录
   * @param array<string,string> $manifests 文件名 => 版本
   * @param \kernel\Foundation\Console\Console $console 控制台
   * @return void
   */
  private function applyManifestVersions(string $directory, array $manifests, $console): void
  {
    foreach ($manifests as $manifestFile => $version) {
      $manifestPath = Path::join($directory, $manifestFile);
      if (!is_file($manifestPath)) {
        continue;
      }

      $manifest = json_decode((string) file_get_contents($manifestPath), true);
      if (!is_array($manifest) || ($manifest["Data"]["version"] ?? null) === $version) {
        continue;
      }

      $manifest["Data"]["version"] = $version;
      file_put_contents(
        $manifestPath,
        json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
      );
      $console->success("Manifest version set to {$version}: {$manifestFile}");
    }
  }
}
