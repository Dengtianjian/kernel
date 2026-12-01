<?php

use kernel\Discuz\Runtime\Bootstrap as RuntimeBootstrap;

if (!defined("DISCUZ_ROOT")) {
  return;
}

/**
 * 加载器
 *
 * Discuz 下插件目录带 gstudio_ 前缀，代码命名空间使用项目本名：
 *   super_app\Setup\Bootstrap → plugin/gstudio_super_app/Setup/Bootstrap.php
 * 同时兼容迁移期仍使用 gstudio_ 命名空间的类。
 *
 * @param string $className
 * @return void
 */
function loader($className)
{
  $className = ltrim(str_replace("\\", "/", $className), "/");
  $kernelDirectory = basename(dirname(__DIR__, 2));

  $filePath = DISCUZ_PLUGIN($className . ".php");
  if (!file_exists($filePath)) {
    $segments = explode("/", $className);
    $root = array_shift($segments);
    if ($root === "kernel" || $root === $kernelDirectory) {
      $directory = $kernelDirectory;
    } elseif (str_starts_with($root, "gstudio_")) {
      $directory = $root;
    } else {
      $directory = "gstudio_" . $root;
    }

    $filePath = DISCUZ_PLUGIN($directory . ($segments ? "/" . implode("/", $segments) : "") . ".php");
  }

  if (file_exists($filePath)) {
    include_once($filePath);
  } else {
    if (strpos($filePath, "gstudio") !== false) {
      //* X5 启动早期可能触发本 loader 而 App 尚未装配，mode() 会异常——调试输出仅在装配完成后生效
      try {
        if (\kernel\Foundation\App::mode() === "development") {
          $targetFile = null;
          $targetFileLine = null;
          $backtrace = debug_backtrace();
          foreach ($backtrace as $item) {
            if (array_key_exists("function", $item) && $item['function'] === 'spl_autoload_call') {
              $targetFile = $item['file'];
              $targetFileLine = $item['line'];
              break;
            }
          }
          debug(["autoload 文件不存在", $className, $filePath, [
            "file" => $targetFile,
            "line" => $targetFileLine
          ]]);
        }
      } catch (\Throwable $e) {
        //* 应用未装配阶段静默跳过调试输出
      }
    }
  }
}
spl_autoload_register("loader", true, true);

//* 自动加载器就绪即绑定 Discuz 运行时，保证「应用尚未构造」阶段路径、表名等已是 Discuz 行为
RuntimeBootstrap::register();