<?php

namespace kernel\Foundation\Mcp;

use \Throwable;

/**
 * MCP 协议服务器
 *
 * 仅处理新版无会话协议的分发与工具调用；认证和 HTTP 传输由外层负责。
 */
class Server
{
  /** 当前 MCP 协议版本 */
  public const PROTOCOL_VERSION = '2026-07-28';
  /** 支持的协议版本 */
  public const SUPPORTED_PROTOCOL_VERSIONS = [
    self::PROTOCOL_VERSION,
  ];

  /**
   * 工具注册表
   *
   * @var ToolRegistry
   */
  private $registry;
  /**
   * 服务端信息
   *
   * @var array
   */
  private $serverInfo;

  /**
   * 构造服务器
   *
   * @param ToolRegistry $registry 工具注册表
   * @param string $name 服务名称
   * @param string $version 服务版本
   */
  public function __construct(ToolRegistry $registry, $name, $version)
  {
    if (!is_string($name) || trim($name) === '' || !is_string($version) || trim($version) === '') {
      throw new \InvalidArgumentException("MCP server name and version are required");
    }
    $this->registry = $registry;
    $this->serverInfo = ['name' => $name, 'version' => $version];
  }

  /**
   * 分发单个 JSON-RPC 消息
   *
   * @param JsonRpcMessage $message JSON-RPC 消息
   * @return array|null 请求返回响应映射，通知返回 null
   * @throws JsonRpcException
   */
  public function handle(JsonRpcMessage $message)
  {
    if ($message->isResponse()) {
      throw new JsonRpcException(JsonRpcException::INVALID_REQUEST, "Client responses are not supported", null, 400);
    }

    $method = $message->method();
    $params = $message->params();
    if ($params !== null && $this->isList($params)) {
      throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Invalid params", null, 400);
    }
    if ($message->isRequest()) {
      $this->validateModernParams($params ?? []);
    }

    try {
      switch ($method) {
        case 'server/discover':
          $result = $this->discover();
          break;
        case 'ping':
          $result = [];
          break;
        case 'tools/list':
          $result = [
            'tools' => $this->registry->definitions(),
            'ttlMs' => 0,
            'cacheScope' => 'private',
          ];
          break;
        case 'tools/call':
          $result = $this->callTool($params ?? []);
          break;
        default:
          throw new JsonRpcException(JsonRpcException::METHOD_NOT_FOUND, "Method not found", null, 404);
      }
    } catch (JsonRpcException $exception) {
      throw $exception;
    } catch (Throwable $exception) {
      throw new JsonRpcException(JsonRpcException::INTERNAL_ERROR, "Internal error");
    }

    if ($message->isNotification()) {
      return null;
    }

    $result['resultType'] = 'complete';
    $result['_meta'] = ['io.modelcontextprotocol/serverInfo' => $this->serverInfo];

    return JsonRpcMessage::result($message->id(), $result);
  }

  /**
   * 校验新版请求的每请求元信息
   *
   * @param array $params 请求参数
   * @return void
   */
  private function validateModernParams(array $params)
  {
    $meta = $params['_meta'] ?? null;
    if (!is_array($meta) || $this->isList($meta)
      || !isset($meta['io.modelcontextprotocol/protocolVersion'])
      || !is_string($meta['io.modelcontextprotocol/protocolVersion'])
      || !array_key_exists('io.modelcontextprotocol/clientCapabilities', $meta)
      || !is_array($meta['io.modelcontextprotocol/clientCapabilities'])
      || $this->isList($meta['io.modelcontextprotocol/clientCapabilities'])) {
      throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Invalid params", null, 400);
    }
    if ($meta['io.modelcontextprotocol/protocolVersion'] !== self::PROTOCOL_VERSION) {
      throw new JsonRpcException(JsonRpcException::UNSUPPORTED_PROTOCOL_VERSION, "Unsupported protocol version", [
        'supported' => self::SUPPORTED_PROTOCOL_VERSIONS,
        'requested' => $meta['io.modelcontextprotocol/protocolVersion'],
      ], 400);
    }
    if (array_key_exists('io.modelcontextprotocol/clientInfo', $meta)) {
      $clientInfo = $meta['io.modelcontextprotocol/clientInfo'];
      if (!is_array($clientInfo) || $this->isList($clientInfo)
        || !isset($clientInfo['name'], $clientInfo['version'])
        || !is_string($clientInfo['name']) || !is_string($clientInfo['version'])) {
        throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Invalid params", null, 400);
      }
    }
  }

  /**
   * 构造新版服务发现结果
   *
   * @return array
   */
  private function discover()
  {
    return [
      'supportedVersions' => self::SUPPORTED_PROTOCOL_VERSIONS,
      'capabilities' => ['tools' => ['listChanged' => false]],
      'ttlMs' => 0,
      'cacheScope' => 'private',
    ];
  }

  /**
   * 判断已解码数组是否表示 JSON 数组
   *
   * @param array $value 已解码数据
   * @return bool
   */
  private function isList(array $value)
  {
    return $value !== [] && array_keys($value) === range(0, count($value) - 1);
  }

  /**
   * 查找、校验并执行工具
   *
   * @param array $params tools/call 参数
   * @return array
   */
  private function callTool(array $params)
  {
    if (!isset($params['name']) || !is_string($params['name'])) {
      throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Invalid params");
    }
    $arguments = $params['arguments'] ?? [];
    if (!is_array($arguments) || $this->isList($arguments)) {
      throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Tool arguments must be an object");
    }

    $tool = $this->registry->get($params['name']);
    if ($tool === null) {
      throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Unknown tool", ['tool' => $params['name']]);
    }

    $definition = $tool->definition();
    $arguments = (new SchemaValidator())->validate($definition['inputSchema'], $arguments);

    return $tool->execute($arguments)->toMcpResult();
  }
}