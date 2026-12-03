<?php

namespace kernel\Foundation\Mcp;

use \InvalidArgumentException;

/**
 * MCP 工具定义
 *
 * 保存工具元数据与执行闭包，不包含权限、数据库或框架运行时逻辑。
 */
class Tool
{
  /**
   * 工具名称
   *
   * @var string
   */
  private $name;
  /**
   * 工具描述
   *
   * @var string
   */
  private $description;
  /**
   * 输入参数 JSON Schema
   *
   * @var array
   */
  private $inputSchema;
  /**
   * 执行入口
   *
   * @var callable
   */
  private $handler;

  /**
   * 构造工具
   *
   * @param string $name 唯一工具名称
   * @param string $description 面向客户端的功能说明
   * @param array $inputSchema 参数 JSON Schema
   * @param callable $handler 接收参数数组并返回 ToolResult
   */
  public function __construct($name, $description, array $inputSchema, callable $handler)
  {
    if (!is_string($name) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $name)) {
      throw new InvalidArgumentException("MCP tool name must contain 1-64 letters, digits, underscores or hyphens");
    }
    if (!is_string($description) || trim($description) === "") {
      throw new InvalidArgumentException("MCP tool description is required");
    }

    $this->name = $name;
    $this->description = $description;
    $this->inputSchema = $inputSchema;
    $this->handler = $handler;
    SchemaValidator::assertSchema($inputSchema);
  }

  /**
   * 返回 tools/list 使用的元数据
   *
   * @return array
   */
  public function definition()
  {
    return [
      'name' => $this->name,
      'description' => $this->description,
      'inputSchema' => $this->inputSchema,
    ];
  }

  /**
   * 执行工具
   *
   * @param array $arguments 已通过 Schema 校验的参数
   * @return ToolResult
   */
  public function execute(array $arguments)
  {
    $result = call_user_func($this->handler, $arguments);
    if (!$result instanceof ToolResult) {
      throw new \RuntimeException("MCP tool handler must return " . ToolResult::class);
    }

    return $result;
  }
}
