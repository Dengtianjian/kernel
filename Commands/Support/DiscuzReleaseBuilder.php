<?php

namespace kernel\Commands\Support;

use RuntimeException;

/**
 * Discuz 发布包构建器
 *
 * 按调用方传入的排除规则复制 kernel 源码，不修改源码树。
 */
class DiscuzReleaseBuilder
{
  /**
   * 源根目录
   *
   * @var string
   */
  private $sourceRoot;
  /**
   * 输出目录
   *
   * @var string
   */
  private $outputDir;
  /**
   * 排除规则
   *
   * @var string[]
   */
  private $excludes = [];
  /**
   * 不允许输出目录覆盖的路径
   *
   * @var string[]
   */
  private $protectedPaths = [];
  /**
   * 是否覆盖已有输出
   *
   * @var bool
   */
  private $force;

  /**
   * @param string $sourceRoot 源根目录
   * @param string $outputDir 输出目录
   * @param string[] $excludes 排除规则
   * @param bool $force 是否覆盖已有输出
   * @param string[] $protectedPaths 输出目录不能包含的路径
   */
  public function __construct(string $sourceRoot, string $outputDir, array $excludes, bool $force = false, array $protectedPaths = [])
  {
    $this->sourceRoot = $this->normalizePath($sourceRoot);
    $this->outputDir = $this->normalizePath($outputDir);
    $this->force = $force;

    if (!is_dir($this->sourceRoot)) {
      throw new RuntimeException("Source directory not found: {$this->sourceRoot}");
    }

    $normalized = [];
    foreach ($excludes as $item) {
      $item = trim(str_replace("\\", "/", (string) $item), "/");
      if ($item !== "") {
        $normalized[] = $item;
      }
    }
    $this->excludes = array_values(array_unique(array_merge($normalized, [
      ".git",
      ".DS_Store",
    ])));

    $this->protectedPaths = array_map(function ($path) {
      return $this->normalizePath($path);
    }, $protectedPaths);

    $this->assertOutputSafe();
  }

  /**
   * 开始构建
   *
   * @return array{files:int,directories:int,skipped:int,output:string}
   */
  public function build(): array
  {
    if (is_dir($this->outputDir)) {
      if (!$this->force) {
        throw new RuntimeException("Output directory exists: {$this->outputDir}. Use --force to replace it.");
      }
      $this->removeDirectory($this->outputDir);
    }

    if (!mkdir($this->outputDir, 0755, true) && !is_dir($this->outputDir)) {
      throw new RuntimeException("Unable to create output directory: {$this->outputDir}");
    }

    $stats = [
      "files" => 0,
      "directories" => 0,
      "skipped" => 0,
    ];

    $this->copyDirectory($this->sourceRoot, $this->outputDir, "", $stats);

    return $stats + ["output" => $this->outputDir];
  }

  /**
   * 校验输出目录安全性
   *
   * @return void
   */
  private function assertOutputSafe(): void
  {
    if ($this->outputDir === "/" || $this->outputDir === "") {
      throw new RuntimeException("Output directory is unsafe.");
    }

    if ($this->outputDir === $this->sourceRoot) {
      throw new RuntimeException("Output directory must not be the source directory.");
    }

    if (strpos($this->sourceRoot . "/", $this->outputDir . "/") === 0) {
      throw new RuntimeException("Output directory must not be an ancestor of the source directory.");
    }

    foreach ($this->protectedPaths as $path) {
      if (strpos($path . "/", $this->outputDir . "/") === 0) {
        throw new RuntimeException("Output directory must not contain protected path: {$path}");
      }
    }

    if (strpos($this->outputDir, $this->sourceRoot . "/") === 0) {
      $relative = ltrim(substr($this->outputDir, strlen($this->sourceRoot)), "/");
      if (!$this->isExcluded($relative, true)) {
        throw new RuntimeException("Output directory must be outside source or listed in the exclude rules.");
      }
    }
  }

  /**
   * 递归复制
   *
   * @param string $source 源目录
   * @param string $target 目标目录
   * @param string $relative 相对源根目录路径
   * @param array $stats 统计
   * @return void
   */
  private function copyDirectory(string $source, string $target, string $relative, array &$stats): void
  {
    $items = scandir($source);
    if ($items === false) {
      throw new RuntimeException("Unable to read directory: {$source}");
    }

    foreach ($items as $item) {
      if ($item === "." || $item === "..") {
        continue;
      }

      $sourcePath = $source . DIRECTORY_SEPARATOR . $item;
      $relativePath = $relative === "" ? $item : $relative . "/" . $item;
      $targetPath = $target . DIRECTORY_SEPARATOR . $item;
      $normalizedSource = str_replace("\\", "/", $sourcePath);

      if ($normalizedSource === $this->outputDir || strpos($normalizedSource . "/", $this->outputDir . "/") === 0) {
        $stats["skipped"]++;
        continue;
      }

      if ($this->isExcluded($relativePath, is_dir($sourcePath))) {
        $stats["skipped"]++;
        continue;
      }

      if (is_dir($sourcePath)) {
        if (!is_dir($targetPath) && !mkdir($targetPath, 0755, true) && !is_dir($targetPath)) {
          throw new RuntimeException("Unable to create directory: {$targetPath}");
        }
        $stats["directories"]++;
        $this->copyDirectory($sourcePath, $targetPath, $relativePath, $stats);
        continue;
      }

      if (is_link($sourcePath)) {
        $linkTarget = readlink($sourcePath);
        if ($linkTarget === false || !symlink($linkTarget, $targetPath)) {
          throw new RuntimeException("Unable to copy symlink: {$relativePath}");
        }
      } elseif (!copy($sourcePath, $targetPath)) {
        throw new RuntimeException("Unable to copy file: {$relativePath}");
      }

      $stats["files"]++;
    }
  }

  /**
   * 是否命中排除规则
   *
   * @param string $relativePath 相对路径
   * @param bool $isDirectory 是否目录
   * @return bool
   */
  private function isExcluded(string $relativePath, bool $isDirectory): bool
  {
    $relativePath = trim(str_replace("\\", "/", $relativePath), "/");
    if ($relativePath === "") {
      return false;
    }

    foreach ($this->excludes as $exclude) {
      if ($relativePath === $exclude || strpos($relativePath, $exclude . "/") === 0) {
        return true;
      }

      if (strpbrk($exclude, "*?[") !== false && (fnmatch($exclude, $relativePath) || fnmatch($exclude . "/*", $relativePath))) {
        return true;
      }
    }

    return false;
  }

  /**
   * 删除目录
   *
   * @param string $directory 目录
   * @return void
   */
  private function removeDirectory(string $directory): void
  {
    $items = scandir($directory);
    if ($items === false) {
      throw new RuntimeException("Unable to read directory: {$directory}");
    }

    foreach ($items as $item) {
      if ($item === "." || $item === "..") {
        continue;
      }

      $path = $directory . DIRECTORY_SEPARATOR . $item;
      if (is_dir($path) && !is_link($path)) {
        $this->removeDirectory($path);
      } else {
        unlink($path);
      }
    }

    rmdir($directory);
  }

  /**
   * 规范化为绝对路径
   *
   * @param string $path 原始路径
   * @return string
   */
  private function normalizePath(string $path): string
  {
    $path = str_replace("\\", "/", $path);
    if (!str_starts_with($path, "/")) {
      $path = rtrim(str_replace("\\", "/", getcwd()), "/") . "/" . $path;
    }

    $segments = [];
    foreach (explode("/", $path) as $segment) {
      if ($segment === "" || $segment === ".") {
        continue;
      }
      if ($segment === "..") {
        array_pop($segments);
        continue;
      }
      $segments[] = $segment;
    }

    return "/" . implode("/", $segments);
  }
}