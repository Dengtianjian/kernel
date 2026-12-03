<?php

namespace kernel\Foundation\Mcp;

use \JsonException;

/**
 * 单个 JSON-RPC 2.0 消息
 *
 * 只承载请求、通知或响应中的一种，不实现批量消息；MCP HTTP 首期要求单消息 body。
 */
class JsonRpcMessage
{
  /**
   * 原始消息映射
   *
   * @var array
   */
  private $message;

  /**
   * 构造已校验的消息
   *
   * @param array $message JSON-RPC 消息映射
   */
  private function __construct(array $message)
  {
    $this->message = $message;
  }

  /**
   * 解析并校验 UTF-8 JSON 消息
   *
   * @param string $json 原始请求体
   * @return static
   * @throws JsonRpcException
   */
  public static function parse($json)
  {
    if (!is_string($json) || $json === "") {
      throw new JsonRpcException(JsonRpcException::PARSE_ERROR, "Parse error");
    }

    try {
      $message = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
      throw new JsonRpcException(JsonRpcException::PARSE_ERROR, "Parse error");
    }

    return self::fromArray($message);
  }

  /**
   * 从已解码数据构造消息
   *
   * @param mixed $message 已解码的 JSON 数据
   * @return static
   * @throws JsonRpcException
   */
  public static function fromArray($message)
  {
    if (!is_array($message) || self::isList($message) || ($message['jsonrpc'] ?? null) !== "2.0") {
      throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Invalid Request");
    }

    $hasId = array_key_exists('id', $message);
    $hasMethod = array_key_exists('method', $message);
    $hasResult = array_key_exists('result', $message);
    $hasError = array_key_exists('error', $message);

    if ($hasId && !self::validId($message['id'])) {
      throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Invalid Request");
    }

    if ($hasMethod) {
      if (!is_string($message['method']) || $message['method'] === "" || $hasResult || $hasError) {
        throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Invalid Request");
      }
      if (array_key_exists('params', $message) && !is_array($message['params'])) {
        throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Invalid Request");
      }
      return new self($message);
    }

    if ($hasId && ($hasResult !== $hasError)) {
      if ($hasError && !self::validError($message['error'])) {
        throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Invalid Request");
      }
      return new self($message);
    }

    throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Invalid Request");
  }

  /**
   * 判断已解码数组是否表示 JSON 数组
   *
   * PHP 将空对象与空数组都解码为空数组，因此空数组按对象处理。
   *
   * @param array $value 已解码数据
   * @return bool
   */
  private static function isList(array $value)
  {
    return $value !== [] && array_keys($value) === range(0, count($value) - 1);
  }

  /**
   * 校验 JSON-RPC id 类型
   *
   * @param mixed $id 消息 id
   * @return bool
   */
  private static function validId($id)
  {
    return $id === null || is_string($id) || is_int($id) || (is_float($id) && is_finite($id));
  }

  /**
   * 校验 JSON-RPC error 对象
   *
   * @param mixed $error 错误对象
   * @return bool
   */
  private static function validError($error)
  {
    return is_array($error)
      && !self::isList($error)
      && isset($error['code'])
      && is_int($error['code'])
      && isset($error['message'])
      && is_string($error['message']);
  }

  /**
   * 序列化 JSON-RPC 消息
   *
   * @param array $message JSON-RPC 消息映射
   * @return string
   * @throws JsonRpcException
   */
  public static function encode(array $message)
  {
    try {
      return json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (JsonException $exception) {
      throw new JsonRpcException(JsonRpcException::INTERNAL_ERROR, "Internal error");
    }
  }

  /**
   * 返回原始消息映射
   *
   * @return array
   */
  public function toArray()
  {
    return $this->message;
  }

  /**
   * 是否为带 id 的请求
   *
   * @return bool
   */
  public function isRequest()
  {
    return array_key_exists('method', $this->message) && array_key_exists('id', $this->message);
  }

  /**
   * 是否为不带 id 的通知
   *
   * @return bool
   */
  public function isNotification()
  {
    return array_key_exists('method', $this->message) && !array_key_exists('id', $this->message);
  }

  /**
   * 是否为客户端响应
   *
   * @return bool
   */
  public function isResponse()
  {
    return array_key_exists('id', $this->message) && !array_key_exists('method', $this->message);
  }

  /**
   * 返回消息 id，通知返回 null
   *
   * @return string|int|float|null
   */
  public function id()
  {
    return $this->message['id'] ?? null;
  }

  /**
   * 返回方法名，响应返回 null
   *
   * @return string|null
   */
  public function method()
  {
    return $this->message['method'] ?? null;
  }

  /**
   * 返回方法参数，未提供时返回 null
   *
   * @return array|null
   */
  public function params()
  {
    return $this->message['params'] ?? null;
  }

  /**
   * 构造成功响应
   *
   * @param mixed $id 请求 id
   * @param mixed $result 结果
   * @return array
   */
  public static function result($id, $result)
  {
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
  }

  /**
   * 构造错误响应
   *
   * @param mixed $id 请求 id
   * @param JsonRpcException $exception 协议异常
   * @return array
   */
  public static function error($id, JsonRpcException $exception)
  {
    $error = [
      'code' => $exception->getCode(),
      'message' => $exception->getMessage(),
    ];
    if ($exception->data() !== null) {
      $error['data'] = $exception->data();
    }

    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error];
  }
}
