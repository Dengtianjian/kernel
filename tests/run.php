<?php

use kernel\Foundation\HTTP\Request;
use kernel\Foundation\HTTP\Request\RequestBody;
use kernel\Foundation\Mcp\JsonRpcException;
use kernel\Foundation\Mcp\JsonRpcMessage;
use kernel\Foundation\Mcp\SchemaValidator;
use kernel\Foundation\Mcp\Server;
use kernel\Foundation\Mcp\Tool;
use kernel\Foundation\Mcp\ToolRegistry;
use kernel\Foundation\Mcp\ToolResult;
use kernel\Foundation\Mcp\Transport\HttpTransport;

spl_autoload_register(function ($class) {
  $prefix = 'kernel\\';
  if (strpos($class, $prefix) !== 0) return;
  $file = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
  if (is_file($file)) require $file;
});

$assertions = 0;
$failures = [];

function check($condition, $message)
{
  global $assertions, $failures;
  $assertions++;
  if (!$condition) $failures[] = $message;
}

function expectProtocol(callable $callback, $code, $message)
{
  try {
    $callback();
  } catch (JsonRpcException $exception) {
    check($exception->getCode() === $code, $message . ' (code)');
    return;
  }
  check(false, $message . ' (no exception)');
}

function responseHeader($response, $name)
{
  $property = new ReflectionProperty($response, 'responseHeaders');
  $property->setAccessible(true);
  foreach ($property->getValue($response) as $header) {
    if (strcasecmp($header['key'], $name) === 0) return $header['value'];
  }
  return null;
}

function makeRequest($method, $headers, $body = '')
{
  global $_SERVER;
  $_SERVER = [
    'REQUEST_METHOD' => strtoupper($method),
    'CONTENT_TYPE' => $headers['Content-Type'] ?? '',
  ];
  foreach ($headers as $name => $value) {
    $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
  }
  $request = new Request();
  $request->method($method);
  $request->body = new RequestBody(null, null, $body);
  return $request;
}

function rpcRequest($id, $method, $params = null)
{
  $message = ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method];
  if ($params !== null) $message['params'] = $params;
  return $message;
}

function modernParams($method, $params = [], $version = Server::PROTOCOL_VERSION)
{
  if ($method === 'tools/call') $params['name'] = $params['name'] ?? 'echo';
  $params['_meta'] = [
    'io.modelcontextprotocol/protocolVersion' => $version,
    'io.modelcontextprotocol/clientInfo' => ['name' => 'test-client', 'version' => '1.0.0'],
    'io.modelcontextprotocol/clientCapabilities' => (object) [],
  ];
  return $params;
}

function modernRequest($id, $method, $params = [], $version = Server::PROTOCOL_VERSION)
{
  $headers = [
    'Content-Type' => 'application/json',
    'Accept' => 'application/json, text/event-stream',
    'MCP-Protocol-Version' => $version,
    'Mcp-Method' => $method,
  ];
  if ($method === 'tools/call') $headers['Mcp-Name'] = $params['name'] ?? 'echo';
  return makeRequest('POST', $headers, JsonRpcMessage::encode(rpcRequest($id, $method, modernParams($method, $params, $version))));
}

function responseData($response)
{
  return json_decode($response->getData(), true);
}

$message = JsonRpcMessage::parse('{"jsonrpc":"2.0","id":7,"method":"ping"}');
check($message->isRequest() && $message->id() === 7 && $message->method() === 'ping', 'JSON-RPC request parsing');
check(JsonRpcMessage::parse('{"jsonrpc":"2.0","method":"ping"}')->isNotification(), 'JSON-RPC notification parsing');
check(JsonRpcMessage::parse('{"jsonrpc":"2.0","id":"x","result":{}}')->isResponse(), 'JSON-RPC response parsing');
expectProtocol(function () { JsonRpcMessage::parse('{'); }, JsonRpcException::PARSE_ERROR, 'Malformed JSON error');
expectProtocol(function () { JsonRpcMessage::parse('[]'); }, JsonRpcException::INVALID_REQUEST, 'Batch/invalid request error');

$registry = new ToolRegistry();
$registry->add(new Tool('echo', 'Echo arguments', [
  'type' => 'object',
  'properties' => [
    'text' => ['type' => 'string', 'minLength' => 1],
    'mode' => ['type' => 'string', 'enum' => ['a', 'b']],
  ],
  'required' => ['text'],
  'additionalProperties' => false,
], function ($arguments) {
  return ToolResult::success($arguments);
}));
$registry->add(new Tool('failure', 'Business failure', ['type' => 'object'], function () {
  return ToolResult::failure('Not allowed');
}));
$registry->add(new Tool('crash', 'Internal failure', ['type' => 'object'], function () {
  throw new RuntimeException('secret sql');
}));
check(count($registry->definitions()) === 3, 'Tool registry lists tools');
try {
  new Tool('invalid-schema', 'Missing root type', [], function () { return ToolResult::success([]); });
  check(false, 'Tool schema requires explicit object type');
} catch (InvalidArgumentException $exception) {
  check(true, 'Tool schema requires explicit object type');
}
try {
  $registry->add($registry->get('echo'));
  check(false, 'Duplicate tool registration rejected');
} catch (InvalidArgumentException $exception) {
  check(true, 'Duplicate tool registration rejected');
}

$server = new Server($registry, 'kernel-test', '1.0.0');
check(Server::SUPPORTED_PROTOCOL_VERSIONS === [Server::PROTOCOL_VERSION], 'Only modern protocol is advertised');
$modernPing = $server->handle(JsonRpcMessage::fromArray(rpcRequest(30, 'ping', modernParams('ping'))));
check($modernPing['result'] === ['resultType' => 'complete', '_meta' => ['io.modelcontextprotocol/serverInfo' => ['name' => 'kernel-test', 'version' => '1.0.0']]], 'Ping result metadata');
$discover = $server->handle(JsonRpcMessage::fromArray(rpcRequest(31, 'server/discover', modernParams('server/discover'))));
check($discover['result']['supportedVersions'] === [Server::PROTOCOL_VERSION], 'Discovery advertises modern protocol');
check($discover['result']['resultType'] === 'complete' && $discover['result']['ttlMs'] === 0 && $discover['result']['cacheScope'] === 'private', 'Discovery cache hints');
$modernList = $server->handle(JsonRpcMessage::fromArray(rpcRequest(32, 'tools/list', modernParams('tools/list'))));
check(count($modernList['result']['tools']) === 3 && $modernList['result']['resultType'] === 'complete', 'tools/list');
check($modernList['result']['ttlMs'] === 0 && $modernList['result']['cacheScope'] === 'private', 'tools/list cache hints');
$modernCall = $server->handle(JsonRpcMessage::fromArray(rpcRequest(33, 'tools/call', modernParams('tools/call', ['name' => 'echo', 'arguments' => ['text' => 'modern']]))));
check($modernCall['result']['structuredContent'] == (object) ['text' => 'modern'] && $modernCall['result']['resultType'] === 'complete', 'tools/call structured content');
check(json_decode($modernCall['result']['content'][0]['text'], true) === ['text' => 'modern'], 'tools/call text content');
$modernFailure = $server->handle(JsonRpcMessage::fromArray(rpcRequest(34, 'tools/call', modernParams('tools/call', ['name' => 'failure']))));
check($modernFailure['result']['isError'] === true && $modernFailure['result']['resultType'] === 'complete', 'Business failure remains MCP result');
check($modernFailure['result']['structuredContent']->error['code'] === 'BUSINESS_ERROR', 'Business failure exposes machine-readable code');
$legacyInit = $server->handle(JsonRpcMessage::fromArray(rpcRequest(40, 'initialize', ['protocolVersion' => '2025-11-25'])), 'legacy');
check($legacyInit['result']['protocolVersion'] === '2025-11-25' && !isset($legacyInit['result']['resultType']), 'Legacy initialize result');
$legacyList = $server->handle(JsonRpcMessage::fromArray(rpcRequest(41, 'tools/list', [])), 'legacy');
check(count($legacyList['result']['tools']) === 3 && !isset($legacyList['result']['resultType']), 'Legacy tools/list result');
$legacyCall = $server->handle(JsonRpcMessage::fromArray(rpcRequest(42, 'tools/call', ['name' => 'echo', 'arguments' => ['text' => 'legacy']])), 'legacy');
check($legacyCall['result']['structuredContent'] == (object) ['text' => 'legacy'], 'Legacy tools/call result');
expectProtocol(function () use ($server) {
  $server->handle(JsonRpcMessage::fromArray(rpcRequest(6, 'tools/call', modernParams('tools/call', ['name' => 'echo', 'arguments' => ['text' => '']]))));
}, JsonRpcException::INVALID_PARAMS, 'Schema validation error');
expectProtocol(function () use ($server) {
  $server->handle(JsonRpcMessage::fromArray(rpcRequest(7, 'tools/call', modernParams('tools/call', ['name' => 'missing']))));
}, JsonRpcException::INVALID_PARAMS, 'Unknown tool error');
expectProtocol(function () use ($server) {
  $server->handle(JsonRpcMessage::fromArray(rpcRequest(8, 'tools/call', modernParams('tools/call', ['name' => 'crash']))));
}, JsonRpcException::INTERNAL_ERROR, 'Internal tool error');
try {
  $server->handle(JsonRpcMessage::fromArray(rpcRequest(9, 'tools/call', modernParams('tools/call', ['name' => 'crash']))));
} catch (JsonRpcException $exception) {
  check(strpos($exception->getMessage(), 'secret sql') === false, 'Internal error is sanitized');
}
expectProtocol(function () use ($server) {
  $server->handle(JsonRpcMessage::fromArray(rpcRequest(35, 'ping', [])));
}, JsonRpcException::INVALID_PARAMS, 'Request requires metadata');
expectProtocol(function () use ($server) {
  $server->handle(JsonRpcMessage::fromArray(rpcRequest(36, 'ping', modernParams('ping', [], '2099-01-01'))));
}, JsonRpcException::UNSUPPORTED_PROTOCOL_VERSION, 'Unsupported protocol version error');
expectProtocol(function () use ($server) {
  $server->handle(JsonRpcMessage::fromArray(rpcRequest(37, 'initialize', modernParams('initialize'))));
}, JsonRpcException::METHOD_NOT_FOUND, 'initialize is unknown');
expectProtocol(function () use ($server) {
  $server->handle(JsonRpcMessage::fromArray(rpcRequest(38, 'unknown', modernParams('unknown'))));
}, JsonRpcException::METHOD_NOT_FOUND, 'Unknown method error');

$validator = new SchemaValidator();
check($validator->validate(['type' => 'object'], []) === [], 'Empty arguments are an object');
expectProtocol(function () use ($validator) {
  $validator->validate([
    'type' => 'object',
    'properties' => ['items' => ['type' => 'array', 'items' => ['type' => 'integer']]],
  ], ['items' => [1, 'bad']]);
}, JsonRpcException::INVALID_PARAMS, 'Nested array item validation');
expectProtocol(function () use ($validator) {
  $validator->validate([
    'type' => 'object',
    'properties' => ['items' => ['type' => 'array', 'minItems' => 1]],
  ], ['items' => []]);
}, JsonRpcException::INVALID_PARAMS, 'Empty array minItems validation');

$rawMalformed = new RequestBody(null, null, '{');
$rawScalar = new RequestBody(null, null, '42');
check($rawMalformed->rawBody() === '{' && $rawMalformed->some() === null, 'Malformed JSON preserves raw body');
check($rawScalar->rawBody() === '42' && $rawScalar->some() === null, 'Scalar JSON does not crash request body');

$transport = new HttpTransport($server, ['allowedOrigins' => ['https://client.example']]);
$wildcardTransport = new HttpTransport($server, ['allowedOrigins' => ['*']]);
$wildcardRequest = makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'ping', 'Origin' => 'https://any.example',
], JsonRpcMessage::encode(rpcRequest(39, 'ping', modernParams('ping'))));
check($wildcardTransport->handle($wildcardRequest)->statusCode() === 200, 'Wildcard origin allowlist');
$httpDiscover = $transport->handle(modernRequest(40, 'server/discover'));
check($httpDiscover->statusCode() === 200 && responseData($httpDiscover)['result']['supportedVersions'] === Server::SUPPORTED_PROTOCOL_VERSIONS, 'HTTP discovery is stateless');
check(responseHeader($httpDiscover, 'Mcp-Session-Id') === null, 'Response has no session id');
$httpModern = $transport->handle(modernRequest(41, 'tools/call', ['name' => 'echo', 'arguments' => ['text' => 'stateless']]));
check($httpModern->statusCode() === 200 && responseData($httpModern)['result']['resultType'] === 'complete', 'HTTP tools/call needs no session');
check(responseData($httpModern)['result']['structuredContent']['text'] === 'stateless', 'HTTP tools/call result');
$ignoredSession = makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'ping', 'Mcp-Session-Id' => 'legacy',
], JsonRpcMessage::encode(rpcRequest(43, 'ping', modernParams('ping'))));
check($transport->handle($ignoredSession)->statusCode() === 200, 'Request ignores legacy session header');
$encodedName = makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'tools/call', 'Mcp-Name' => '=?base64?ZWNobw==?=',
], JsonRpcMessage::encode(rpcRequest(44, 'tools/call', modernParams('tools/call', ['name' => 'echo', 'arguments' => ['text' => 'encoded']]))));
check($transport->handle($encodedName)->statusCode() === 200, 'Base64 Mcp-Name header is decoded');
$missingMethodHeader = makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => Server::PROTOCOL_VERSION,
], JsonRpcMessage::encode(rpcRequest(45, 'ping', modernParams('ping'))));
$missingMethodResponse = $transport->handle($missingMethodHeader);
check($missingMethodResponse->statusCode() === 400 && responseData($missingMethodResponse)['error']['code'] === JsonRpcException::HEADER_MISMATCH, 'Missing Mcp-Method is HeaderMismatch');
$versionMismatch = makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'ping',
], JsonRpcMessage::encode(rpcRequest(50, 'ping', modernParams('ping', [], '2099-01-01'))));
$versionMismatchResponse = $transport->handle($versionMismatch);
check($versionMismatchResponse->statusCode() === 400 && responseData($versionMismatchResponse)['error']['code'] === JsonRpcException::HEADER_MISMATCH, 'Version header and body must match');
$mismatchedName = makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'tools/call', 'Mcp-Name' => 'other',
], JsonRpcMessage::encode(rpcRequest(46, 'tools/call', modernParams('tools/call'))));
$mismatchedNameResponse = $transport->handle($mismatchedName);
check($mismatchedNameResponse->statusCode() === 400 && responseData($mismatchedNameResponse)['error']['code'] === JsonRpcException::HEADER_MISMATCH, 'Mcp-Name body mismatch rejected');
$unsupported = $transport->handle(modernRequest(47, 'ping', [], '2099-01-01'));
$unsupportedData = responseData($unsupported);
check($unsupported->statusCode() === 400 && $unsupportedData['error']['code'] === JsonRpcException::UNSUPPORTED_PROTOCOL_VERSION, 'Unsupported version HTTP status');
check($unsupportedData['error']['data'] === ['supported' => Server::SUPPORTED_PROTOCOL_VERSIONS, 'requested' => '2099-01-01'], 'Unsupported version advertises alternatives');
$modernUnknown = $transport->handle(modernRequest(48, 'unknown'));
check($modernUnknown->statusCode() === 404 && responseData($modernUnknown)['error']['code'] === JsonRpcException::METHOD_NOT_FOUND, 'Unknown method returns HTTP 404');
$retiredInitialize = $transport->handle(modernRequest(51, 'initialize'));
check($retiredInitialize->statusCode() === 404 && responseData($retiredInitialize)['error']['code'] === JsonRpcException::METHOD_NOT_FOUND, 'initialize is rejected');
$legacyInitialize = $transport->handle(makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
], JsonRpcMessage::encode(rpcRequest(54, 'initialize', [
  'protocolVersion' => '2025-06-18',
  'capabilities' => (object) [],
  'clientInfo' => ['name' => 'legacy', 'version' => '1.0.0'],
]))));
$legacyInitializeData = responseData($legacyInitialize);
check($legacyInitialize->statusCode() === 200 && $legacyInitializeData['result']['protocolVersion'] === '2025-06-18', 'Legacy initialize handshake');
check(is_string(responseHeader($legacyInitialize, 'Mcp-Session-Id')), 'Legacy initialize issues session id');
$legacyList = $transport->handle(makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
], JsonRpcMessage::encode(rpcRequest(55, 'tools/list', []))));
check($legacyList->statusCode() === 200 && count(responseData($legacyList)['result']['tools']) === 3, 'Legacy tools/list over HTTP');
$legacyStream = $transport->stream(makeRequest('GET', ['Accept' => 'text/event-stream']));
check($legacyStream->statusCode() === 200 && responseHeader($legacyStream, 'Content-type') === 'text/event-stream', 'Legacy GET SSE is available');
$modernStream = $transport->stream(makeRequest('GET', ['Accept' => 'text/event-stream', 'MCP-Protocol-Version' => Server::PROTOCOL_VERSION]));
check($modernStream->statusCode() === 405 && responseHeader($modernStream, 'Allow') === 'POST', 'Modern GET remains unavailable');
$legacyClose = $transport->close(makeRequest('DELETE', []));
check($legacyClose->statusCode() === 204, 'Legacy DELETE closes statelessly');
$missingCapabilities = makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'ping',
], '{"jsonrpc":"2.0","id":49,"method":"ping","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28"}}}');
$missingCapabilitiesResponse = $transport->handle($missingCapabilities);
check($missingCapabilitiesResponse->statusCode() === 400 && responseData($missingCapabilitiesResponse)['error']['code'] === JsonRpcException::INVALID_PARAMS, 'Client capabilities are required');
$clientResponse = makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'ping',
], '{"jsonrpc":"2.0","id":52,"result":{}}');
$clientResponseResult = $transport->handle($clientResponse);
check($clientResponseResult->statusCode() === 400 && responseData($clientResponseResult)['error']['code'] === JsonRpcException::INVALID_REQUEST, 'Client response is rejected');
check($transport->handle(makeRequest('POST', ['Content-Type' => 'text/plain', 'Accept' => 'application/json, text/event-stream'], '{}'))->statusCode() === 415, 'Content-Type enforced');
check($transport->handle(makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'ping',
], JsonRpcMessage::encode(rpcRequest(56, 'ping', modernParams('ping')))))->statusCode() === 406, 'Accept pair enforced');
check($transport->handle(makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'ping',
], '{'))->statusCode() === 400, 'HTTP parse error status');
check($transport->handle(makeRequest('POST', [
  'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
  'MCP-Protocol-Version' => Server::PROTOCOL_VERSION, 'Mcp-Method' => 'ping', 'Origin' => 'https://evil.example',
], JsonRpcMessage::encode(rpcRequest(53, 'ping', modernParams('ping')))))->statusCode() === 403, 'Origin allowlist enforced');
$getResponse = $transport->handle(makeRequest('GET', ['Accept' => 'text/event-stream', 'MCP-Protocol-Version' => Server::PROTOCOL_VERSION]));
check($getResponse->statusCode() === 405 && responseHeader($getResponse, 'Allow') === 'POST', 'GET is unavailable');
$legacyGetResponse = $transport->handle(makeRequest('GET', ['Accept' => 'text/event-stream', 'Mcp-Session-Id' => 'legacy']));
check($legacyGetResponse->statusCode() === 405, 'Legacy GET has no SSE path');
$deleteResponse = $transport->handle(makeRequest('DELETE', ['MCP-Protocol-Version' => Server::PROTOCOL_VERSION]));
check($deleteResponse->statusCode() === 405 && responseHeader($deleteResponse, 'Allow') === 'POST', 'DELETE is unavailable');

if ($failures) {
  fwrite(STDERR, "FAILED\n- " . implode("\n- ", $failures) . "\n");
  exit(1);
}

echo "OK ({$assertions} assertions)\n";