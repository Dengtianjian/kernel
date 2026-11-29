<?php

namespace kernel\Foundation\Platform\Contracts;

/**
 * 应用内路径到实际入口的路由契约
 *
 * 只回答「应用内路径最终从哪个入口访问、需要哪些固定查询参数」。
 * 站点 URL、外部回调地址不属于本契约。
 */
interface UrlProvider
{
  /**
   * 解析应用内路径
   *
   * @param string $pathName 应用内路径（如 `files/a.png`）
   * @return array{pathName: string, query: array<string, string>} 实际入口与固定查询参数
   */
  public function route(string $pathName): array;
}