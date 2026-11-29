<?php

namespace kernel\Discuz\Platform;

use kernel\Discuz\Middlewares\GlobalDiscuzAuthMiddleware;
use kernel\Foundation\Platform\Contracts\AuthMiddlewareProvider as AuthMiddlewareProviderContract;

/**
 * Discuz 平台的认证中间件：站点登录态。
 */
class AuthMiddlewareProvider implements AuthMiddlewareProviderContract
{
  public function middlewareClass(): string
  {
    return GlobalDiscuzAuthMiddleware::class;
  }
}