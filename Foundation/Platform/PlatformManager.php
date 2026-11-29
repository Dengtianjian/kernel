<?php

namespace kernel\Foundation\Platform;

/**
 * 平台能力实现登记表
 *
 * 契约 => 实现 的进程级登记表。各平台的启动代码在最早阶段把实现绑定进来；
 * 未绑定时回落到内核默认实现，独立部署因此不需要任何额外启动代码。
 *
 * 平台是运行环境级别的概念，与「当前是哪个应用」无关，所以用静态表而不是应用容器。
 */
class PlatformManager
{
  /**
   * 已绑定的平台实现
   *
   * @var array<class-string, object>
   */
  private static $bindings = [];
  /**
   * 已建的内核默认实现
   *
   * 绑定真实实现后对应项会被丢弃，避免继续返回旧的默认实例。
   *
   * @var array<class-string, object>
   */
  private static $fallbacks = [];

  /**
   * 绑定平台实现
   *
   * @param class-string $contract 契约接口
   * @param object $instance 实现实例，必须实现该契约
   * @return object 传入的实例，便于链式使用
   * @throws \InvalidArgumentException 实例未实现契约时抛出
   */
  public static function bind(string $contract, object $instance): object
  {
    if (!$instance instanceof $contract) {
      throw new \InvalidArgumentException(
        sprintf("%s 未实现契约 %s", get_class($instance), $contract)
      );
    }

    self::$bindings[$contract] = $instance;
    unset(self::$fallbacks[$contract]);

    return $instance;
  }

  /**
   * 取契约实现
   *
   * 已绑定返回绑定实例；未绑定则懒建默认实现并缓存。
   *
   * @param class-string $contract 契约接口
   * @param class-string $fallbackClass 默认实现类
   * @return object
   */
  public static function resolve(string $contract, string $fallbackClass): object
  {
    if (isset(self::$bindings[$contract])) {
      return self::$bindings[$contract];
    }

    if (!isset(self::$fallbacks[$contract])) {
      self::$fallbacks[$contract] = new $fallbackClass();
    }

    return self::$fallbacks[$contract];
  }

  /**
   * 是否已绑定该契约
   *
   * @param class-string $contract 契约接口
   * @return boolean
   */
  public static function bound(string $contract): bool
  {
    return isset(self::$bindings[$contract]);
  }

  /**
   * 清空绑定与默认实例，仅供测试或常驻进程重置使用
   *
   * @return void
   */
  public static function reset(): void
  {
    self::$bindings = [];
    self::$fallbacks = [];
  }
}