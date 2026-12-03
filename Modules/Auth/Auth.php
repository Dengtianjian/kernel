<?php

namespace kernel\Modules\Auth;

use kernel\Foundation\Application\Applications;
use kernel\Foundation\Facade\Facade;

/**
 * 认证门面
 *
 * 静态转发到**当前应用**容器里的认证模块（短名 `auth`）：
 * 与 `$app->auth()`、`$app->make(AuthModule::class)` 是同一份实例。
 *
 * 底层由 {@see AuthProvider} 在装配期登记：
 * ```php
 * // 应用 Bootstrap
 * $app->make(AuthProvider::class);   // 或 $app->provider(new AuthProvider())
 * ```
 * 没装配就直接调用会抛出「无法解析 auth」，不会悄悄造一个空实例。
 *
 * 为什么用门面：
 * - 中间件是 `new $class($request, $controller)` 直接实例化的，拿不到容器注入，
 *   只能靠门面从「当前应用」取实例；
 * - 业务代码里 `Auth::logged()` 比 `$app->make(AuthModule::class)->logged()` 短，
 *   且不必关心模块在哪个命名空间。
 *
 * 归属：认证模块与登录态都跟着**装配它的应用**走。子应用校验主应用签发的
 * token 时，查的是 主应用的 logins 表——因为 `auth` 是从那个应用 `import` 过来的。
 *
 * @see AuthModule 具体实现：凭证操作 + 本进程登录态
 * @see AuthProvider 装配：登记实例、挂中间件、清过期 token
 *
 * @method static \kernel\Modules\Auth\LoginsModel logins() 本应用的表访问入口
 * @method static array|object|null findValidToken(string $token) 按 token 查未过期记录
 * @method static array{value:string,expiresAt:int,expireDays:int} generateToken(int $expireDays = 7) 生成 token（不落库）
 * @method static array{value:string,expiresAt:int,expireDays:int} createToken(string|int $userId, int $expireDays = 7, string|null $credential = null) 生成并落库
 * @method static int extendToken(string $token, int $expireDays = 7) 滑动续期并返回新的过期时间戳
 * @method static void deleteToken(string $token) 吊销单个 token（软删除）
 * @method static void deleteExpiredTokens() 清理过期凭证（物理删除）
 * @method static void deleteTokensByUser(string|int $userId) 吊销某用户全部凭证
 * @method static AuthModule setToken(string|null $token) 写入本次请求的 token
 * @method static string|null token() 本次请求的 token
 * @method static AuthModule setTokenExpiresAt(int|null $expiresAt) 写入 token 绝对过期时间
 * @method static int|null tokenExpiresAt() token 绝对过期时间
 * @method static AuthModule setTokenData(array|object|null $tokenData) 写入本次命中的 token 记录
 * @method static array|object|null tokenData() 本次命中的 token 记录
 * @method static AuthModule setUser(mixed $user) 写入当前登录用户数据
 * @method static mixed user(string|null $key = null, mixed $default = null) 当前登录用户数据；传 key 可按 / 或 . 路径读取指定值
 * @method static AuthModule setUserId(string|int|null $userId) 写入当前登录用户 ID
 * @method static string|int|null userId() 当前登录用户 ID
 * @method static AuthModule setLogged(bool $logged) 写入登录状态
 * @method static bool logged() 当前是否已登录
 *
 * @package kernel\Modules\Auth
 */
class Auth extends Facade
{
  /**
   * 兜底实例：当前应用容器里的认证模块
   *
   * 走 `Applications::current()` 而不是 `setUpApp()`：门面在请求期被调用，
   * 那时装配上下文早已出栈；当前应用就是这个进程正在服务的应用。
   *
   * @return AuthModule
   */
  protected static function resolve()
  {
    return Applications::current()->auth();
  }
}
