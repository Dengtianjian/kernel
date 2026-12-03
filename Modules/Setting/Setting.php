<?php

namespace kernel\Modules\Setting;

use kernel\Foundation\Application\Applications;
use kernel\Foundation\Facade\Facade;

/**
 * 设置门面
 *
 * 静态转发到**当前应用**容器里的设置服务 {@see SettingModule}：
 * 与 `$app->setting()`、`$app->make(SettingModule::class)` 是同一份实例。
 *
 * 设置按应用隔离：门面取的是「当前应用」那一份，因此跨应用读设置必须显式走
 * 对方应用的容器，而不是依赖门面推断。
 *
 * 底层由应用 Bootstrap 在装配期登记；没装配就直接调用会抛出「无法解析 setting」，
 * 不会悄悄造一个空实例。
 *
 * 注意：
 * - {@see saveItems()} 与 {@see save()} 只更新**已存在**的设置项，不会新增；
 *   新键需先通过 {@see add()} 或部署种子写入。
 * - 读取不依赖 Discuz syscache：只做请求内缓存，设置表被直接修改后下一次请求即可读到。
 *
 * @see SettingModule 具体实现：编解码、缓存、表访问
 *
 * @method static \kernel\Modules\Setting\SettingsModel model() 本应用的表访问入口
 * @method static array all() 获取全部设置项（含敏感项，调用方负责权限控制）
 * @method static array items(string ...$names) 按名称批量读取设置项，返回 name => value；不传名称返回空数组
 * @method static mixed item(string $name) 读取单个设置项的值，不存在时返回 null
 * @method static bool exists(string $name) 判断设置项是否存在
 * @method static bool add(string $name, mixed $value = null, bool $serialization = true) 新增设置项
 * @method static bool save(string $name, mixed $value, bool $serialization = true) 更新单个已存在的设置项
 * @method static bool saveItems(array $settings) 批量更新已存在的设置项（键为名称，值为设置项值）
 *
 * @package kernel\Modules\Setting
 */
class Setting extends Facade
{
  /**
   * 容器键：设置服务
   *
   * 走 `Applications::current()` 而不是 `setUpApp()`：门面在请求期被调用，
   * 那时装配上下文早已出栈；当前应用就是这个进程正在服务的应用。
   *
   * @return SettingModule
   */
  protected static function resolve()
  {
    return Applications::current()->setting();
  }
}
