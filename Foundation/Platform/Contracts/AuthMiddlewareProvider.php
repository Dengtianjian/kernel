<?php

namespace kernel\Foundation\Platform\Contracts;

/**
 * 认证中间件选型契约
 *
 * 只决定应用挂哪个全局认证中间件；登录、token、会话等业务能力不在本契约。
 */
interface AuthMiddlewareProvider
{
  /**
   * 全局认证中间件类名
   *
   * @return class-string
   */
  public function middlewareClass(): string;
}