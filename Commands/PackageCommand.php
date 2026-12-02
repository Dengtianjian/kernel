<?php

namespace kernel\Commands;

use kernel\Commands\Support\DiscuzReleaseBuilder;
use kernel\Foundation\FileSystem\FileSystem;
use kernel\Foundation\FileSystem\Path;
use kernel\Foundation\FileSystem\Zip;
use kernel\Foundation\Runtime\Runtime;

/**
 * 打包命令（基础插件内置）：业务 console 打当前应用 + kernel，kernel console 只打 kernel
 *
 * 用法：
 *   php {appDirectory}/console package         # 应用名取 $console->appId()，同时打包 kernel
 *   php kernel/console package                 # 只打 kernel
 *   php kernel/console package app             # 位置参数指定应用名
 *   php kernel/console package app kernel      # 同时指定应用名与内核名
 *
 * - 应用名默认取 `$console->appId()`，再解析为实际应用目录（Discuz 下带 gstudio_ 前缀）
 * - 内核名默认取内核实际目录名
 * - 两者均可由位置参数（[app] [kernel]）或选项（--app / --kernel）覆盖
 * - 打包形态按环境自动判断：Discuz 下业务应用用全量规则、kernel 用裁剪规则；
 *   独立部署打应用与内核，剔除 Discuz/ 与 X5 品类适配目录 oss/、pay/ 及插件 manifest
 * - 输出到应用根父目录 `.package/`（Discuz: `source/plugin/.package`，独立部署: 项目根 `.package`）：Discuz 形态为 `gstudio_{app}.zip` / `gstudio_{kernel}.zip`，
 *   独立部署形态为 `{app}.zip` / `{kernel}.zip`；打包前删除旧 zip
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
   * - framework：纯框架版——剔除 Discuz/、X5 品类适配目录（oss/、pay/）与插件 manifest
   * - discuz：Discuz 裁剪版——只打 kernel，按内置排除清单复制后压缩
   *
   * @var array<string,array{ignore:string[],manifests:array<string,string>,kernelOnly?:bool}>
   */
  const PROFILES = [
    "framework" => [
      "ignore" => [
        "/Discuz",
        "/oss",
        "/pay",
        "discuz_plugin_gstudio_kernel.json",
        "cli"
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

        "/console",
        "/index.php",
        "/Routes/index.php",
        "/Controllers/Main/IndexController.php",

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
   * Discuz 业务应用包的追加忽略名单
   *
   * Commands / Console / console 必须随应用发布，部署后才能执行运维命令。
   *
   * @var array<int,string>
   */
  const APP_IGNORE = [
    "composer.json",
    "console"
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

    //* 应用名：位置参数 > --app 选项 > $console->appId()
    $appId = $this->packageId(trim((string) ($args[0] ?? $options["app"] ?? $console->appId())));
    if ($appId === "") {
      $console->error("Cannot determine application name. Pass it as an argument: package <app> [kernel]");
      return 1;
    }
    $kernelId = $this->packageId(trim((string) ($args[1] ?? $options["kernel"] ?? basename(Path::kernel()))));
    if ($kernelId === "") {
      $kernelId = $this->packageId(basename(Path::kernel()));
    }

    //* kernel console：只打 kernel
    if ($appId === $kernelId) {
      return $this->isDiscuzLayout()
        ? $this->packageDiscuz($console, $outputDirectory, $this->packageName($kernelId, "discuz"))
        : $this->packageApplication($console, $project, $outputDirectory, $kernelId, $this->packageName($kernelId, "framework"), self::PROFILES["framework"]["ignore"]);
    }

    //* 业务 console：Discuz 打应用 + 裁剪 kernel；独立部署打应用 + 内核
    if ($this->isDiscuzLayout()) {
      $failed = $this->packageApplication($console, $project, $outputDirectory, $appId, $this->packageName($appId, "discuz"), self::APP_IGNORE, true);
      $failed |= $this->packageDiscuz($console, $outputDirectory, $this->packageName($kernelId, "discuz"));

      return $failed ? 1 : 0;
    }

    $frameworkIgnore = self::PROFILES["framework"]["ignore"];
    $failed = $this->packageApplication($console, $project, $outputDirectory, $appId, $this->packageName($appId, "framework"), $frameworkIgnore);
    $failed |= $this->packageApplication($console, $project, $outputDirectory, $kernelId, $this->packageName($kernelId, "framework"), $frameworkIgnore);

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
    //* 应用中心要求 zip 顶层存在与 identifier 同名的目录
    $stagingRoot = Path::join(sys_get_temp_dir(), "discuz_kernel_" . bin2hex(random_bytes(6)));
    $staging = Path::join($stagingRoot, $kernelName);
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
      if (!$zip->zipDirectory($stagingRoot, $output)) {
        throw new \RuntimeException("Failed to pack {$kernelName}: " . ($zip->lastError() ?? "unknown error"));
      }
    } catch (\Throwable $th) {
      $console->error($th->getMessage());
      return 1;
    } finally {
      FileSystem::deleteDirectory($stagingRoot);
    }

    $console->success("Packed {$kernelName} -> {$output} (Discuz)");
    $console->info("Files: {$stats["files"]}, directories: {$stats["directories"]}, skipped: {$stats["skipped"]}");
    return 0;
  }

  /**
   * 规范化为项目名
   *
   * @param string $name 应用名、目录名或选项值
   * @return string
   */
  private function packageId(string $name): string
  {
    return Runtime::normalizeAppId($name);
  }

  /**
   * 是否 Discuz 环境
   *
   * @return bool
   */
  private function isDiscuzLayout(): bool
  {
    if (Runtime::isDiscuz()) {
      return true;
    }

    $sourceRoot = dirname(Path::kernel(), 2);
    $projectRoot = dirname(Path::kernel(), 3);

    return is_file(Path::join($sourceRoot, "class", "class_core.php"))
      && is_file(Path::join($projectRoot, "config", "config_global.php"));
  }

  /**
   * 项目名 → 发布包名
   *
   * Discuz 发布包带 gstudio_ 前缀；独立部署使用项目名本身。
   *
   * @param string $id 项目名
   * @param string $profile 打包形态
   * @return string
   */
  private function packageName(string $id, string $profile): string
  {
    $id = $this->packageId($id);

    return $profile === "discuz" ? "gstudio_" . $id : $id;
  }

  /**
   * 项目名 → 源目录名
   *
   * @param string $project 项目根
   * @param string $id 项目名
   * @return string
   */
  private function resolveDirectory(string $project, string $id): string
  {
    $directory = Path::dir($id);
    if ($directory !== null && is_dir(Path::join($project, $directory))) {
      return $directory;
    }

    foreach ([$id, "gstudio_" . $id] as $candidate) {
      if (is_dir(Path::join($project, $candidate))) {
        return $candidate;
      }
    }

    return $directory ?? Runtime::for($id)->appDirectory();
  }

  /**
   * 打包单个应用目录
   *
   * @param \kernel\Foundation\Console\Console $console 控制台
   * @param string $project 项目根
   * @param string $outputDirectory 输出目录
   * @param string $id 项目名
   * @param string $archiveName 归档名（不含 .zip）
   * @param string[] $profileIgnore 形态追加忽略名单
   * @param bool $wrapDirectory 是否在 zip 顶层包一层与归档同名的目录（应用中心要求）
   * @return integer 退出码
   */
  private function packageApplication($console, string $project, string $outputDirectory, string $id, string $archiveName, array $profileIgnore, bool $wrapDirectory = false): int
  {
    $directory = $this->resolveDirectory($project, $id);
    $source = Path::join($project, $directory);
    if (!is_dir($source)) {
      $console->warning("Skip: directory not found: {$source}");
      return 0;
    }

    $output = Path::join($outputDirectory, $archiveName . ".zip");
    if (is_file($output) && !unlink($output)) {
      $console->error("Unable to remove old package: {$output}");
      return 1;
    }

    if (!$wrapDirectory) {
      $zip = new Zip();
      $zip->exclude(array_merge(self::IGNORE, $profileIgnore));
      if (!$zip->zipDirectory($source, $output)) {
        $console->error("Failed to pack {$directory}: " . ($zip->lastError() ?? "unknown error"));
        return 1;
      }

      $console->success("Packed {$directory} -> {$output}");
      return 0;
    }

    //* 应用中心要求 zip 顶层存在与 identifier 同名的目录
    $stagingRoot = Path::join(sys_get_temp_dir(), "discuz_app_" . bin2hex(random_bytes(6)));
    $staging = Path::join($stagingRoot, $archiveName);

    try {
      $builder = new DiscuzReleaseBuilder(
        $source,
        $staging,
        array_merge(self::IGNORE, $profileIgnore),
        false
      );
      $stats = $builder->build();

      $zip = new Zip();
      $zip->exclude(array_merge(self::IGNORE, $profileIgnore));
      if (!$zip->zipDirectory($stagingRoot, $output)) {
        throw new \RuntimeException("Failed to pack {$directory}: " . ($zip->lastError() ?? "unknown error"));
      }
    } catch (\Throwable $th) {
      $console->error($th->getMessage());
      return 1;
    } finally {
      FileSystem::deleteDirectory($stagingRoot);
    }

    $console->success("Packed {$directory} -> {$output}");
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
    $appRoot = Path::root();
    $packageBase = $appRoot === null ? $project : dirname($appRoot);
    $directory = Path::join($packageBase, ".package");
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
