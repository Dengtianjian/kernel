<?php

namespace kernel\Foundation\Mcp;

use \InvalidArgumentException;

/**
 * MCP 工具注册表
 *
 * 工具名称在单个 Server 生命周期内唯一，列表顺序与登记顺序一致。
 */
class ToolRegistry
{
  /**
   * 已登记工具
   *
   * @var array<string, Tool>
   */
  private $tools = [];

  /**
   * 登记工具，重名直接拒绝
   *
   * @param Tool $tool 工具实例
   * @return self
   */
  public function add(Tool $tool)
  {
    $name = $tool->definition()['name'];
    if (isset($this->tools[$name])) {
      throw new InvalidArgumentException("Duplicate MCP tool: {$name}");
    }
    $this->tools[$name] = $tool;

    return $this;
  }

  /**
   * 查找工具
   *
   * @param string $name 工具名称
   * @return Tool|null
   */
  public function get($name)
  {
    return $this->tools[$name] ?? null;
  }

  /**
   * 返回全部工具元数据
   *
   * @return array
   */
  public function definitions()
  {
    return array_values(array_map(function (Tool $tool) {
      return $tool->definition();
    }, $this->tools));
  }
}
