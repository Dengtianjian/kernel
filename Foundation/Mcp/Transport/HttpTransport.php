<?php

namespace kernel\Foundation\Mcp\Transport;

use kernel\Foundation\HTTP\Request;
use kernel\Foundation\HTTP\Response;
use kernel\Foundation\Mcp\JsonRpcException;
use kernel\Foundation\Mcp\JsonRpcMessage;
use kernel\Foundation\Mcp\Server;

/**
 * MCP Streamable HTTP 传输
 *
 * 仅实现 2026-07-28 的无会话 POST；认证由调用方中间件完成，本类不读取 token。
 */
class HttpTransport
{
  /**
   * 协议服务器
   *
   * @var Server
   */
  private $server;
  /**
   * 传输配置
   *
   * @var array
   */
  private $options;

  /**
   * 构造传输层
   *
   * @param Server $server 协议服务器
   * @param array $options allowedOrigins
   */
  public function __construct(Server $server, array $options = [])
  {
    $this->server = $server;
    $this->options = array_merge([
      'allowedOrigins' => [],
    ], $options);
  }

  /**
   * 处理 MCP HTTP 请求
   *
   * @param Request $request 当前请求
   * @return Response
   * @throws JsonRpcException
   */
  public function handle(Request $request)
  {
    try {
      $this->validateOrigin($request->header->get('Origin'));

      if ($request->isPost()) {
        return $this->post($request);
      }

      return $this->empty(405)->header('Allow', 'POST');
    } catch (JsonRpcException $exception) {
      return $this->protocolError($exception);
    }
  }

  /**
   * 处理新版无会话 POST 请求
   *
   * @param Request $request 当前请求
   * @return Response
   */
  private function post(Request $request)
  {
    if (!$this->accepts($request->header->get('Accept'), 'application/json') || !$this->accepts($request->header->get('Accept'), 'text/event-stream')) {
      return $this->empty(406);
    }
    if (!$this->accepts($request->header->get('Content-Type'), 'application/json')) {
      return $this->empty(415);
    }

    try {
      $message = JsonRpcMessage::parse($request->body->rawBody());
    } catch (JsonRpcException $exception) {
      return $this->protocolError($exception);
    }

    try {
      $this->validateModernRequest($request, $message);
      $response = $this->server->handle($message);
    } catch (JsonRpcException $exception) {
      return $this->protocolError($exception, $message->id());
    }

    if ($message->isNotification() || $response === null) {
      return $this->empty(202);
    }

    return $this->json($response);
  }

  /**
   * 校验新版协议版本和镜像请求头
   *
   * @param Request $request 当前请求
   * @param JsonRpcMessage $message JSON-RPC 消息
   * @return void
   * @throws JsonRpcException
   */
  private function validateModernRequest(Request $request, JsonRpcMessage $message)
  {
    if ($message->isResponse()) {
      throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Client responses are not supported", null, 400);
    }
    if ($message->isRequest() && (!is_string($message->id()) && !is_int($message->id()))) {
      throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Invalid request id", null, 400);
    }

    $version = $request->header->get('MCP-Protocol-Version');
    $method = $request->header->get('Mcp-Method');
    if (!is_string($version) || $version === '' || !is_string($method) || $method === '') {
      throw new JsonRpcException(JsonRpcException::HEADER_MISMATCH, "Missing required request metadata headers", null, 400);
    }

    $params = $message->params();
    if (!is_array($params) || $this->isList($params) || !array_key_exists('_meta', $params)) {
      throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Invalid params", null, 400);
    }
    $meta = $params['_meta'];
    if (!is_array($meta) || $this->isList($meta)
      || !isset($meta['io.modelcontextprotocol/protocolVersion'])
      || !is_string($meta['io.modelcontextprotocol/protocolVersion'])) {
      throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Invalid params", null, 400);
    }
    $bodyVersion = $meta['io.modelcontextprotocol/protocolVersion'];
    if ($version !== $bodyVersion) {
      throw new JsonRpcException(JsonRpcException::HEADER_MISMATCH, "Protocol version header does not match body", null, 400);
    }
    if (!in_array($version, Server::SUPPORTED_PROTOCOL_VERSIONS, true)) {
      throw new JsonRpcException(JsonRpcException::UNSUPPORTED_PROTOCOL_VERSION, "Unsupported protocol version", [
        'supported' => Server::SUPPORTED_PROTOCOL_VERSIONS,
        'requested' => $version,
      ], 400);
    }
    if ($method !== $message->method()) {
      throw new JsonRpcException(JsonRpcException::HEADER_MISMATCH, "Method header does not match body", null, 400);
    }

    if ($message->method() === 'tools/call') {
      $name = $params['name'] ?? null;
      $headerName = $request->header->get('Mcp-Name');
      if (!is_string($name) || $name === '' || !is_string($headerName) || $headerName === '') {
        throw new JsonRpcException(JsonRpcException::HEADER_MISMATCH, "Missing required tool name header", null, 400);
      }
      $decodedName = $this->decodeHeaderValue($headerName);
      if ($decodedName === null || $decodedName !== $name) {
        throw new JsonRpcException(JsonRpcException::HEADER_MISMATCH, "Tool name header does not match body", null, 400);
      }
    }
  }

  /**
   * 解码新版请求头的 Base64 安全值
   *
   * @param string $value 请求头值
   * @return string|null
   */
  private function decodeHeaderValue($value)
  {
    if (strncmp($value, '=?base64?', 9) !== 0 || substr($value, -2) !== '?=') {
      return $value;
    }
    $decoded = base64_decode(substr($value, 9, -2), true);

    return $decoded === false ? null : $decoded;
  }

  /**
   * 判断已解码数组是否表示非空 JSON 数组
   *
   * @param array $value 已解码数据
   * @return bool
   */
  private function isList(array $value)
  {
    return $value !== [] && array_keys($value) === range(0, count($value) - 1);
  }

  /**
   * 校验 Origin，存在时必须精确命中白名单
   *
   * @param mixed $origin Origin 请求头
   * @return void
   */
  private function validateOrigin($origin)
  {
    if ($origin === null || $origin === '') {
      return;
    }
    $allowed = $this->options['allowedOrigins'] ?? [];
    if (!is_array($allowed)) {
      $allowed = [];
    }
    if (in_array('*', $allowed, true)) {
      return;
    }
    if (!in_array($origin, $allowed, true)) {
      throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Origin not allowed", null, 403);
    }
  }

  /**
   * 判断某个媒体类型是否被 Accept 包含
   *
   * @param mixed $header Accept 或 Content-Type 头
   * @param string $mime 目标媒体类型
   * @return bool
   */
  private function accepts($header, $mime)
  {
    if (!is_string($header) || $header === '') {
      return false;
    }
    foreach (explode(',', $header) as $candidate) {
      $candidate = strtolower(trim(explode(';', $candidate)[0]));
      if ($candidate === strtolower($mime)) {
        return true;
      }
    }

    return false;
  }

  /**
   * 构造原始 JSON 响应
   *
   * @param array $message JSON-RPC 消息
   * @return Response
   */
  private function json(array $message)
  {
    return (new Response(JsonRpcMessage::encode($message)))->buffer('application/json');
  }

  /**
   * 构造协议错误响应
   *
   * @param JsonRpcException $exception 协议异常
   * @param mixed $id 请求 id
   * @return Response
   */
  private function protocolError(JsonRpcException $exception, $id = null)
  {
    return $this->json(JsonRpcMessage::error($id, $exception))
      ->statusCode($exception->httpStatusCode());
  }

  /**
   * 构造无响应体响应
   *
   * @param int $statusCode HTTP 状态码
   * @return Response
   */
  private function empty($statusCode)
  {
    return (new Response(null, $statusCode))->buffer('application/json');
  }
}