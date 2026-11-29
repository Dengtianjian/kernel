<?php

namespace kernel\Foundation\Platform\Defaults;

use kernel\Foundation\FileSystem\Path;
use kernel\Foundation\Platform\Contracts\PathProvider as PathProviderContract;

/**
 * 独立部署的路径实现
 *
 * 项目根 = 内核目录的上级；数据与存储都在应用目录内、互为平级。
 */
class PathProvider implements PathProviderContract
{
  public function project(): ?string
  {
    return dirname(Path::kernel());
  }

  public function dataRoot(string $appId): ?string
  {
    $root = Path::root($appId);

    return $root === null ? null : Path::join($root, "Data");
  }

  public function storageRoot(string $appId): ?string
  {
    $root = Path::root($appId);

    return $root === null ? null : Path::join($root, "Storage");
  }
}