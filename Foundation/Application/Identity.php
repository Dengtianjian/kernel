<?php

namespace kernel\Foundation\Application;

use kernel\Foundation\Runtime\Runtime;

/**
 * 应用身份解析
 *
 * 把「对象 / 类名 / 命名空间字符串」解析成应用 ID（项目名）。
 * 本类只做解析、不持有状态：规则是取命名空间第一段，并统一去掉 Discuz 插件目录的 `gstudio_` 前缀
 *
 * @package kernel\Foundation\Application
 */
class Identity
{
  /**
   * 通过类名 / 对象 / 命名空间字符串解析所属应用的 ID（appId）
   *
   * 入参支持三种形态，统一归一为「完整类名」后取命名空间第一段作为 appId：
   * - 对象：`get_class()` 取完整类名；
   * - 类名字符串（含命名空间，如 `gstudio_download\Services\DownloadFileService`）；
   * - 纯命名空间字符串（如 `gstudio_super_app\Model`）。
   *
   * 命名空间第一段归一化为项目名：
   * - `gstudio_download\Services\DownloadFileService` → `download`
   * - `gstudio_super_app\Models\SuperAppFilesModel`  → `super_app`
   * - `kernel\Foundation\...`                        → `kernel`
   *
   * 用途：子系统复用主系统的类时，kernel 内部需要按「某个类所属的应用」而非「当前应用」
   * 来决定表名前缀、签名密钥、URL 的 id 参数等。
   *
   * @param object|string $class 对象、完整类名或命名空间字符串
   * @return string|null 命名空间第一段（应用 ID）；入参无法解析时返回 null
   */
  public static function fromNamespace($class)
  {
    //* 对象 → 取完整类名；字符串原样使用
    $target = ltrim(is_object($class) ? get_class($class) : (string)$class, "\\");

    if ($target === "") {
      return null;
    }

    $appId = explode("\\", $target)[0];

    return Runtime::normalizeAppId($appId);
  }
}
