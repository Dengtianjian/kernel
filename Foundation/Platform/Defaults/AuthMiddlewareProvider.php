<?php

namespace kernel\Foundation\Platform\Defaults;

use kernel\Foundation\Platform\Contracts\AuthMiddlewareProvider as AuthMiddlewareProviderContract;
use kernel\Middlewares\GlobalAuthMiddleware;

/**
 * 独立部署的认证中间件：通用 token 认证。
 */
class AuthMiddlewareProvider implements AuthMiddlewareProviderContract
{
  public function middlewareClass(): string
  {
    return GlobalAuthMiddleware::class;
  }
}