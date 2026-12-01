<?php

use kernel\Foundation\Application\Applications;

$kernelDirectory = basename(dirname(__DIR__, 2));

return function ($SkipClassName = [], $SDKClassName = []) use ($kernelDirectory) {
  spl_autoload_register(function ($className) use ($SkipClassName, $SDKClassName, $kernelDirectory) {
    $className = ltrim(str_replace("\\", "/", $className), "/");

    $SDKLoaded = false;

    foreach ($SDKClassName as $item) {
      $item = str_replace("\\", "/", $item);
      if (strpos($className, $item) !== false) {
        $current = Applications::current();
        $appId = $current ? $current->runtime()->appDirectory() : "";
        $className = $appId . "/SDK/{$className}";
        $SDKLoaded = true;
      }
    }
    if (!$SDKLoaded) {
      foreach ($SkipClassName as $item) {
        $item = str_replace("\\", "/", $item);
        if (strpos($className, $item) !== false) {
          return;
        }
      }
    }

    $filePath = DISCUZ_PLUGIN($className . ".php");
    if (!\file_exists($filePath)) {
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

    if (\file_exists($filePath)) {
      include_once($filePath);
    } else {
      if (strpos($filePath, "gstudio") !== false && \kernel\Foundation\App::mode() === "development") {
        debug([
          $className,
          $filePath
        ]);
      }
    }
  }, true, true);
};
