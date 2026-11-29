<?php

namespace kernel\Foundation\Platform\Contracts;

/**
 * 路径能力契约
 *
 * 只覆盖两种平台下取值不同的目录：项目根、应用数据目录、应用存储目录。
 * 内核目录、应用目录及其它纯组合路径不经过本契约。
 */
interface PathProvider
{
  /**
   * 项目根目录（绝对路径）
   *
   * @return string|null 无法确定时返回 null
   */
  public function project(): ?string;

  /**
   * 应用数据目录（绝对路径）
   *
   * @param string $appId 应用 ID
   * @return string|null 无法确定时返回 null
   */
  public function dataRoot(string $appId): ?string;

  /**
   * 应用存储目录（绝对路径）
   *
   * 与数据目录的关系由平台决定：Discuz 下是数据目录的 Storage 子目录，
   * 独立部署是两个平级目录。
   *
   * @param string $appId 应用 ID
   * @return string|null 无法确定时返回 null
   */
  public function storageRoot(string $appId): ?string;
}