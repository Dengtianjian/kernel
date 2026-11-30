<?php

use kernel\Foundation\Application\Applications;

// function loader($className, $SkipClassName = [], $SDKClassName = [])
// {
//   $className = str_replace("\\", "/", $className);
//   if (strpos($className, "kernel") !== false && strpos($className, "gstudio_kernel") === false) {
//     $className = str_replace("kernel", "gstudio_kernel", $className);
//   }

//   $SDKLoaded = false;

//   foreach ($SDKClassName as $item) {
//     $item = str_replace("\\", "/", $item);
//     if (strpos($className, $item) !== false) {
//       $className = \kernel\Foundation\Application\Applications::currentId() . "/SDK/{$className}";
//       $SDKLoaded = true;
//     }
//   }
//   if (!$SDKLoaded) {
//     foreach ($SkipClassName as $item) {
//       $item = str_replace("\\", "/", $item);
//       if (strpos($className, $item) !== false) {
//         return;
//       }
//     }
//   }

//   $filePath = DISCUZ_PLUGIN("$className.php");
//   if (\file_exists($filePath)) {
//     include_once($filePath);
//   } else {
//     if (strpos($filePath, "gstudio") !== false && \kernel\Foundation\App::mode() === "development") {
//       debug([
//         $className,
//         $filePath
//       ]);
//     }
//   }
// }

return function ($SkipClassName = [], $SDKClassName = []) {
  spl_autoload_register(function ($className) use ($SkipClassName, $SDKClassName) {
    $className = str_replace("\\", "/", $className);
    if (strpos($className, "kernel") !== false && strpos($className, "gstudio_kernel") === false) {
      $className = str_replace("kernel", "gstudio_kernel", $className);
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
