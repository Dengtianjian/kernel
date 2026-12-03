<?php

namespace kernel\Foundation\Mcp;

use \Exception as GlobalException;

/**
 * JSON-RPC 协议异常
 *
 * 保存标准错误码、可返回给客户端的消息与可选数据；传输层据此选择 HTTP 状态码。
 */
class JsonRpcException extends GlobalException
{
  /** JSON 解析失败 */
  public const PARSE_ERROR = -32700;
  /** JSON-RPC 结构非法 */
  public const INVALID_REQUEST = -32600;
  /** 方法不存在 */
  public const METHOD_NOT_FOUND = -32601;
  /** 方法参数非法 */
  public const INVALID_PARAMS = -32602;
  /** 服务端内部错误 */
  public const INTERNAL_ERROR = -32603;
  /** HTTP 请求头缺失或与消息体不一致 */
  public const HEADER_MISMATCH = -32020;
  /** 客户端未声明必需能力 */
  public const MISSING_REQUIRED_CLIENT_CAPABILITY = -32021;
  /** 请求的协议版本不受支持 */
  public const UNSUPPORTED_PROTOCOL_VERSION = -32022;

  /**
   * 可选错误详情
   *
   * @var mixed
   */
  private $data;
  /**
   * 传输层可覆盖的 HTTP 状态码
   *
   * @var int|null
   */
  private $httpStatusCode;

  /**
   * 构造协议异常
   *
   * @param int $code JSON-RPC 错误码
   * @param string $message 可安全返回给客户端的消息
   * @param mixed $data 可选错误详情
   * @param int|null $httpStatusCode 可选的 HTTP 状态码覆盖
   */
  public function __construct($code, $message, $data = null, $httpStatusCode = null)
  {
    parent::__construct($message);
    $this->code = $code;
    $this->data = $data;
    $this->httpStatusCode = $httpStatusCode;
  }

  /**
   * 返回错误详情
   *
   * @return mixed
   */
  public function data()
  {
    return $this->data;
  }

  /**
   * 返回协议错误对应的 HTTP 状态码
   *
   * 仅解析与结构错误使用 HTTP 400，其余 JSON-RPC 错误使用 HTTP 200。
   *
   * @return int
   */
  public function httpStatusCode()
  {
    if ($this->httpStatusCode !== null) {
      return $this->httpStatusCode;
    }

    return in_array($this->code, [self::PARSE_ERROR, self::INVALID_REQUEST], true) ? 400 : 200;
  }
}
