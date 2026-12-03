<?php

namespace kernel\Foundation\HTTP\Request;

class RequestBody extends RequestData
{
  /**
   * 未经解析的原始请求体
   *
   * @var string
   */
  protected $rawBody = "";

  /**
   * 构造请求体
   *
   * @param Mutator|array|null $mutator 数据转换规则
   * @param Validator|Rule|array|null $validator 数据校验规则
   * @param string|null $input 可选原始请求体，null 表示读取 php://input
   */
  public function __construct($mutator = null, $validator = null, $input = null)
  {
    $this->mutator = $mutator;
    $this->validator = $validator;

    $this->rawBody = $input !== null ? (string) $input : (string) \file_get_contents("php://input");
    $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? "";
    if (stripos($contentType, "multipart/form-data") !== false)
      $contentType = "multipart/form-data";
    if (stripos($contentType, "application/x-www-form-urlencoded") !== false)
      $contentType = "application/x-www-form-urlencoded";

    $contentType = strtolower(trim(explode(";", $contentType)[0]));

    if ($this->rawBody !== "") {
      switch ($contentType) {
        case "application/xml":
          $data = simplexml_load_string($this->rawBody, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NOBLANKS);
          if ($data) {
            $this->data = \array_merge((array) $data, $_POST);
          } else {
            $this->data = $_POST;
          }
          break;
        case "application/json":
          $data = json_decode($this->rawBody, true);
          $this->data = is_array($data) ? \array_merge($data, $_POST) : $data;
          break;
        case "text/plain":
        case "application/javascript":
          $this->data = addslashes(urldecode($this->rawBody));
          break;
        case "text/html":
          $this->data = htmlspecialchars_decode(addslashes($this->rawBody));
          break;
        case "application/x-www-form-urlencoded":
        case "multipart/form-data":
          $this->data = $_POST;
          break;
        default:
          $this->data = addslashes($this->rawBody);
          break;
      }
    } else {
      $this->data = null;
    }
  }

  /**
   * 返回原始请求体，供 JSON-RPC 等需要保留解析错误语义的协议使用
   *
   * @return string
   */
  public function rawBody()
  {
    return $this->rawBody;
  }
}
