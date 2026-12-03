<?php

namespace kernel\Foundation\Mcp;

/**
 * MCP 工具执行结果
 *
 * 区分协议内部异常与可读的业务失败；成功数据必须是可供 structuredContent 使用的对象。
 */
class ToolResult
{
  /**
   * 结构化结果
   *
   * @var array|null
   */
  private $structuredContent;
  /**
   * 业务错误信息
   *
   * @var string|null
   */
  private $errorMessage;
  /**
   * 业务错误码
   *
   * @var string|null
   */
  private $errorCode;

  /**
   * 构造结果
   *
   * @param array|null $structuredContent 成功结果
   * @param string|null $errorMessage 业务错误
   * @param string|null $errorCode 业务错误码
   */
  private function __construct($structuredContent, $errorMessage, $errorCode = null)
  {
    $this->structuredContent = $structuredContent;
    $this->errorMessage = $errorMessage;
    $this->errorCode = $errorCode;
  }

  /**
   * 构造成功结果
   *
   * @param array $structuredContent JSON 对象形式的结果
   * @return static
   */
  public static function success(array $structuredContent)
  {
    return new self($structuredContent, null);
  }

  /**
   * 构造业务失败结果
   *
   * @param string $message 可安全返回给客户端的错误说明
   * @param string $code 机器可读的业务错误码
   * @return static
   */
  public static function failure($message, $code = 'BUSINESS_ERROR')
  {
    return new self(null, $message, (string) $code);
  }

  /**
   * 是否为业务失败
   *
   * @return bool
   */
  public function isError()
  {
    return $this->errorMessage !== null;
  }

  /**
   * 包装为 MCP tools/call 结果
   *
   * @return array
   */
  public function toMcpResult()
  {
    if ($this->isError()) {
      return [
        'isError' => true,
        'content' => [['type' => 'text', 'text' => $this->errorMessage]],
        'structuredContent' => (object) [
          'error' => [
            'code' => (string) $this->errorCode,
            'message' => (string) $this->errorMessage,
          ],
        ],
      ];
    }

    $structuredContent = (object) $this->structuredContent;

    try {
      $text = json_encode($structuredContent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (\JsonException $exception) {
      throw new JsonRpcException(JsonRpcException::INTERNAL_ERROR, "Internal error");
    }

    return [
      'content' => [[
        'type' => 'text',
        'text' => $text,
      ]],
      'structuredContent' => $structuredContent,
    ];
  }
}
