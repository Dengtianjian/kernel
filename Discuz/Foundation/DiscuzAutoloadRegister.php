<?php

use kernel\Foundation\Application\Applications;

$kernelDirectory = basename(dirname(__DIR__, 2));

return function ($SkipClassName = [], $SDKClassName = []) use ($kernelDirectory) {
  spl_autoload_register(function ($className) use ($SkipClassName, $SDKClassName, $kernelDirectory) {
    $className = str_replace("\\", "/", $className);
    if (strpos($className, "kernel") !== false && strpos($className, $kernelDirectory) === false) {
      $className = str_replace("kernel", $kernelDirectory, $className);
    }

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

    $filePath = DISCUZ_PLUGIN("$className.php");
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
