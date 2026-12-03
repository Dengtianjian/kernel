<?php

namespace kernel\Foundation\Mcp;

use \InvalidArgumentException;

/**
 * 工具参数 JSON Schema 校验器
 *
 * 首期支持 object、array 与常用标量约束；不支持 $ref、组合 Schema 等高级能力，
 * 工具登记时遇到不支持的关键字直接报错，避免静默接受未校验参数。
 */
class SchemaValidator
{
  /** 支持的关键字白名单 */
  private const SUPPORTED_KEYWORDS = [
    '$schema', 'title', 'description', 'default', 'examples',
    'type', 'properties', 'required', 'additionalProperties',
    'items', 'minItems', 'maxItems', 'uniqueItems',
    'minLength', 'maxLength', 'pattern', 'format',
    'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum',
    'multipleOf', 'enum', 'const',
  ];

  /**
   * 校验参数
   *
   * @param array $schema 参数 Schema，根节点必须为 object
   * @param array $arguments 已解码参数
   * @return array 校验通过的原参数
   * @throws JsonRpcException
   */
  public function validate(array $schema, array $arguments)
  {
    self::assertSchema($schema);
    $this->validateValue($schema, $arguments, '$');

    return $arguments;
  }

  /**
   * 校验 Schema 本身只包含支持的关键字
   *
   * @param array $schema JSON Schema
   * @return void
   * @throws InvalidArgumentException
   */
  public static function assertSchema(array $schema)
  {
    if (($schema['type'] ?? null) !== 'object') {
      throw new InvalidArgumentException("MCP inputSchema root type must be object");
    }
    self::assertSchemaValue($schema);
  }

  /**
   * 递归校验子 Schema
   *
   * @param array $schema 子 Schema
   * @return void
   */
  private static function assertSchemaValue(array $schema)
  {
    foreach ($schema as $keyword => $value) {
      if (!in_array($keyword, self::SUPPORTED_KEYWORDS, true)) {
        throw new InvalidArgumentException("Unsupported MCP inputSchema keyword: {$keyword}");
      }
    }
    if (isset($schema['properties'])) {
      if (!is_array($schema['properties']) || self::isList($schema['properties'])) {
        throw new InvalidArgumentException("MCP inputSchema properties must be an object");
      }
      foreach ($schema['properties'] as $property) {
        if (!is_array($property)) {
          throw new InvalidArgumentException("Each MCP inputSchema property must be a Schema object");
        }
        self::assertSchemaValue($property);
      }
    }
    if (isset($schema['required'])) {
      if (!is_array($schema['required']) || ($schema['required'] !== [] && !self::isList($schema['required']))) {
        throw new InvalidArgumentException("MCP inputSchema required must be an array");
      }
      foreach ($schema['required'] as $property) {
        if (!is_string($property)) {
          throw new InvalidArgumentException("MCP inputSchema required entries must be strings");
        }
      }
    }
    if (array_key_exists('additionalProperties', $schema) && !is_bool($schema['additionalProperties']) && !is_array($schema['additionalProperties'])) {
      throw new InvalidArgumentException("MCP inputSchema additionalProperties must be boolean or Schema object");
    }
    if (is_array($schema['additionalProperties'] ?? null)) {
      self::assertSchemaValue($schema['additionalProperties']);
    }
    if (array_key_exists('items', $schema)) {
      if (!is_array($schema['items'])) {
        throw new InvalidArgumentException("MCP inputSchema items must be a Schema object");
      }
      self::assertSchemaValue($schema['items']);
    }
    if (isset($schema['pattern']) && @preg_match('~' . str_replace('~', '\\~', $schema['pattern']) . '~', '') === false) {
      throw new InvalidArgumentException("MCP inputSchema contains an invalid pattern");
    }
  }

  /**
   * 递归校验值
   *
   * @param array $schema 当前 Schema
   * @param mixed $value 当前值
   * @param string $path 参数路径
   * @return void
   * @throws JsonRpcException
   */
  private function validateValue(array $schema, $value, $path)
  {
    if (array_key_exists('const', $schema) && $value !== $schema['const']) {
      $this->invalid($path, 'must equal the configured constant');
    }
    if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
      $this->invalid($path, 'must be one of the allowed values');
    }

    $types = $schema['type'] ?? null;
    if ($types !== null) {
      $types = is_array($types) ? $types : [$types];
      if (!$this->matchesAnyType($value, $types)) {
        $this->invalid($path, 'must be of type ' . implode(' or ', $types));
      }
    }

    if (is_string($value)) {
      $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
      if (isset($schema['minLength']) && $length < $schema['minLength']) {
        $this->invalid($path, 'is too short');
      }
      if (isset($schema['maxLength']) && $length > $schema['maxLength']) {
        $this->invalid($path, 'is too long');
      }
      if (isset($schema['pattern']) && preg_match('~' . str_replace('~', '\\~', $schema['pattern']) . '~', $value) !== 1) {
        $this->invalid($path, 'has an invalid format');
      }
    }

    if (is_int($value) || is_float($value)) {
      if (isset($schema['minimum']) && $value < $schema['minimum']) {
        $this->invalid($path, 'is below the minimum');
      }
      if (isset($schema['maximum']) && $value > $schema['maximum']) {
        $this->invalid($path, 'is above the maximum');
      }
      if (isset($schema['exclusiveMinimum']) && $value <= $schema['exclusiveMinimum']) {
        $this->invalid($path, 'must be above the exclusive minimum');
      }
      if (isset($schema['exclusiveMaximum']) && $value >= $schema['exclusiveMaximum']) {
        $this->invalid($path, 'must be below the exclusive maximum');
      }
      if (isset($schema['multipleOf']) && $schema['multipleOf'] > 0) {
        $quotient = $value / $schema['multipleOf'];
        if (abs($quotient - round($quotient)) > 1e-9) {
          $this->invalid($path, 'must be a multiple of the configured value');
        }
      }
    }

    if (is_array($value)) {
      $isArray = self::isList($value) || ($value === [] && $this->expectsArray($schema));
      $isObject = !$isArray;
      $count = count($value);
      if ($isObject && isset($schema['required'])) {
        foreach ($schema['required'] as $property) {
          if (!array_key_exists($property, $value)) {
            $this->invalid($path . '.' . $property, 'is required');
          }
        }
      }
      if ($isObject) {
        foreach ($value as $key => $item) {
          if (isset($schema['properties'][$key])) {
            $this->validateValue($schema['properties'][$key], $item, $path . '.' . $key);
          } else {
            $additional = $schema['additionalProperties'] ?? true;
            if ($additional === false) {
              $this->invalid($path . '.' . $key, 'is not allowed');
            }
            if (is_array($additional)) {
              $this->validateValue($additional, $item, $path . '.' . $key);
            }
          }
        }
      } else {
        if (isset($schema['minItems']) && $count < $schema['minItems']) {
          $this->invalid($path, 'contains too few items');
        }
        if (isset($schema['maxItems']) && $count > $schema['maxItems']) {
          $this->invalid($path, 'contains too many items');
        }
        if (($schema['uniqueItems'] ?? false) === true) {
          $encoded = array_map(function ($item) {
            return json_encode($item);
          }, $value);
          if (count($encoded) !== count(array_unique($encoded))) {
            $this->invalid($path, 'must contain unique items');
          }
        }
        if (isset($schema['items'])) {
          foreach ($value as $index => $item) {
            $this->validateValue($schema['items'], $item, $path . '[' . $index . ']');
          }
        }
      }
    }
  }

  /**
   * 判断 Schema 是否期望数组，用于消除 PHP 对空对象与空数组的解码歧义
   *
   * @param array $schema 当前 Schema
   * @return bool
   */
  private function expectsArray(array $schema)
  {
    $types = $schema['type'] ?? null;
    if ($types === 'array') return true;
    if (is_array($types) && in_array('array', $types, true)) return true;
    if ($types !== null) return false;

    return array_key_exists('items', $schema)
      || array_key_exists('minItems', $schema)
      || array_key_exists('maxItems', $schema)
      || array_key_exists('uniqueItems', $schema);
  }

  /**
   * 判断已解码数组是否表示非空 JSON 数组
   *
   * @param array $value 已解码数据
   * @return bool
   */
  private static function isList(array $value)
  {
    return $value !== [] && array_keys($value) === range(0, count($value) - 1);
  }

  /**
   * 判断值是否匹配任一 JSON Schema 类型
   *
   * @param mixed $value 参数值
   * @param array $types 类型列表
   * @return bool
   */
  private function matchesAnyType($value, array $types)
  {
    foreach ($types as $type) {
      switch ($type) {
        case 'object':
          if (is_array($value) && !self::isList($value)) return true;
          break;
        case 'array':
          if (is_array($value) && ($value === [] || self::isList($value))) return true;
          break;
        case 'string':
          if (is_string($value)) return true;
          break;
        case 'integer':
          if (is_int($value)) return true;
          break;
        case 'number':
          if (is_int($value) || is_float($value)) return true;
          break;
        case 'boolean':
          if (is_bool($value)) return true;
          break;
        case 'null':
          if ($value === null) return true;
          break;
      }
    }

    return false;
  }

  /**
   * 抛出参数校验异常
   *
   * @param string $path 参数路径
   * @param string $reason 失败原因
   * @return void
   * @throws JsonRpcException
   */
  private function invalid($path, $reason)
  {
    throw new JsonRpcException(JsonRpcException::INVALID_PARAMS, "Invalid params", [
      'path' => $path,
      'reason' => $reason,
    ]);
  }
}
