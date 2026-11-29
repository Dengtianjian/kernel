<?php

namespace kernel\Discuz\Platform;

use kernel\Foundation\FileSystem\Path;
use kernel\Foundation\Platform\Contracts\PathProvider as PathProviderContract;

/**
 * Discuz 平台的路径实现
 *
 * 项目根取 `DISCUZ_ROOT`；插件数据落在站点 `data/plugindata/{appId}`，
 * 不写插件目录（升级 / 重装会覆盖）；存储目录是数据目录下的 `Storage`。
 */
class PathProvider implements PathProviderContract
{
  public function project(): ?string
  {
    return defined("DISCUZ_ROOT") ? rtrim(\DISCUZ_ROOT, "/\\") : null;
  }

  public function dataRoot(string $appId): ?string
  {
    if ($appId === "") {
      return null;
    }

    $project = $this->project();

    return $project === null ? null : Path::join($project, "data", "plugindata", $appId);
  }

  public function storageRoot(string $appId): ?string
  {
    $data = $this->dataRoot($appId);

    return $data === null ? null : Path::join($data, "Storage");
  }
}