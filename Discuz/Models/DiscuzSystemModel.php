<?php

namespace kernel\Discuz\Models;

use kernel\Foundation\Database\RDB\Model;

/**
 * Discuz 系统表模型基类
 *
 * 面向 Discuz 自带的数据表（`common_*`、`forum_*` 等），与业务表的差异收敛到基类：
 *
 * 1. **表名只补站点 `tablepre`，不拼应用 id**：构造期把表名重置为
 *    {@see \DB::table()} 的结果。子类只声明裸表名（如 `common_member`）。
 * 2. **默认不维护时间戳字段**：关闭 `created_at` / `updated_at` 的自动填充。
 *    Discuz 系统表用自身的时间字段命名（如 `dateline`），不遵循插件的约定，
 *    若开启会在写入时凭空插入不存在的列。
 *
 * 用法：
 * ```php
 * class CommonMemberModel extends DiscuzSystemModel
 * {
 *   public $tableName = "common_member";
 *   protected $primaryKey = "uid";
 * }
 * ```
 *
 * ⚠️ 主键不会自动识别：Discuz 系统表的主键多为 `uid` / `tid` / `fid` 等业务名，
 * 与父类默认的 `id` 不同，需要子类自行声明 `$primaryKey`。
 *
 * ⚠️ 本类依赖 Discuz 运行环境（{@see \DB::table()} 要求 Discuz 的数据库对象已初始化）。
 * 系统表本身也只在 Discuz 上下文中使用，故不做环境判定。
 *
 * @see Model 通用关系型模型基类
 */
class DiscuzSystemModel extends Model
{
  /**
   * 是否在 {@see Model::save()} 时自动注入 created_at / updated_at
   *
   * Discuz 系统表没有这两个字段，固定关闭。
   *
   * @var bool
   */
  protected $timestamps = false;

  /**
   * 是否在 insert() / update() 等查询级写操作时自动注入 created_at / updated_at
   *
   * 与 {@see $timestamps} 配套关闭，理由同上。
   *
   * @var bool
   */
  protected $queryTimestamps = false;

  /**
   * 构造：系统表只补站点前缀，不拼应用 id
   *
   * 父类构造用于建立 schema / 主键 / 时间戳等基础状态；最后把表名重置为系统表。
   *
   * @param string|null $tableName 裸表名
   */
  public function __construct($tableName = null)
  {
    $rawTableName = $tableName ?: $this->tableName ?: static::getDefaultTableName();

    parent::__construct($tableName);

    $this->tableName = \DB::table($rawTableName);
  }
}
