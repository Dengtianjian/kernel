<?php

namespace kernel\Foundation\Deployment;

use kernel\Foundation\Application\Application;

/**
 * 应用部署契约
 *
 * 应用自己决定安装时要建哪些表、写哪些种子、建哪些私有目录，卸载时清理什么。
 * 内核的 Deployment 只负责编排与通用记录，不反向依赖应用代码。
 *
 * 实现位置固定为 `{namespaceRoot}\Deployment\Provisioner`（应用根目录 `Deployment/Provisioner.php`）。
 * 没有该类的应用视为无自定义部署步骤。
 */
interface AppProvisioner
{
  /**
   * 安装应用私有资源
   *
   * @param Application $app 当前应用实例，已进入该应用的装配上下文
   * @return void
   */
  public function install(Application $app): void;

  /**
   * 卸载应用私有资源
   *
   * @param Application $app 当前应用实例，已进入该应用的装配上下文
   * @return void
   */
  public function uninstall(Application $app): void;
}