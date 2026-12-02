<?php

namespace kernel\Modules\Wechat;

use kernel\Foundation\Object\AbilityBaseObject;

/**
 * 微信消息推送验签与解密
 *
 * 使用账号上的消息推送配置（{@see WechatAccount::setMessageConfig()}）完成：
 * - 明文模式：校验 `signature`（token + timestamp + nonce）
 * - 安全模式：校验 `msg_signature`（token + timestamp + nonce + Encrypt），再 AES 解密并校验 appid
 * - 兼容模式：报文带 `Encrypt` 时走安全模式流程，不带时走明文模式流程（由调用方选择）
 *
 * 使用示例：
 *
 * ```php
 * $crypt = new WechatMessageCrypt($account);
 * if (!$crypt->verifyMsgSignature($msgSignature, $timestamp, $nonce, $encrypt)) {
 *   // $crypt->getErrorMessage()
 * }
 * $message = $crypt->decrypt($encrypt);   // 失败返回 false
 * ```
 */
class WechatMessageCrypt extends AbilityBaseObject
{
  /**
   * 默认允许的时间戳偏差（秒）
   *
   * 防止旧回调被重放；传 0 关闭校验（仅限联调）。
   */
  const DEFAULT_TOLERANCE = 300;

  /**
   * 微信账号（提供 Token、EncodingAESKey、AppId）
   *
   * @var WechatAccount
   */
  protected $account = null;

  /**
   * 初始化消息推送校验器
   *
   * @param WechatAccount $account 微信账号
   */
  public function __construct(WechatAccount $account)
  {
    $this->account = $account;
  }

  /**
   * 计算明文模式签名
   *
   * @param string $timestamp URL 参数 timestamp
   * @param string $nonce URL 参数 nonce
   * @return string|boolean 未配置 Token 时返回 false
   */
  public function signature($timestamp, $nonce)
  {
    $token = $this->account->messageToken();
    if ($token === null || $token === "") {
      return $this->break(500, "500:WechatMessageTokenMissing", "未配置消息推送 Token");
    }

    $parts = [$token, (string) $timestamp, (string) $nonce];
    sort($parts, SORT_STRING);

    return sha1(implode("", $parts));
  }

  /**
   * 计算安全模式签名
   *
   * @param string $timestamp URL 参数 timestamp
   * @param string $nonce URL 参数 nonce
   * @param string $encrypt 报文中的 Encrypt 密文
   * @return string|boolean 未配置 Token 时返回 false
   */
  public function msgSignature($timestamp, $nonce, $encrypt)
  {
    $token = $this->account->messageToken();
    if ($token === null || $token === "") {
      return $this->break(500, "500:WechatMessageTokenMissing", "未配置消息推送 Token");
    }

    $parts = [$token, (string) $timestamp, (string) $nonce, (string) $encrypt];
    sort($parts, SORT_STRING);

    return sha1(implode("", $parts));
  }

  /**
   * 校验明文模式签名
   *
   * @param string $signature URL 参数 signature
   * @param string $timestamp URL 参数 timestamp
   * @param string $nonce URL 参数 nonce
   * @param integer $tolerance 允许的时间戳偏差（秒），0 表示不校验
   * @return boolean
   */
  public function verifySignature($signature, $timestamp, $nonce, $tolerance = self::DEFAULT_TOLERANCE)
  {
    if (!$this->checkTimestamp($timestamp, $tolerance)) {
      return false;
    }

    $expected = $this->signature($timestamp, $nonce);
    if (!$expected) {
      return false;
    }

    if (!hash_equals($expected, (string) $signature)) {
      return $this->break(401, "401:WechatMessageSignatureInvalid", "消息推送签名校验失败");
    }

    return true;
  }

  /**
   * 校验安全模式签名
   *
   * @param string $msgSignature URL 参数 msg_signature
   * @param string $timestamp URL 参数 timestamp
   * @param string $nonce URL 参数 nonce
   * @param string $encrypt 报文中的 Encrypt 密文
   * @param integer $tolerance 允许的时间戳偏差（秒），0 表示不校验
   * @return boolean
   */
  public function verifyMsgSignature($msgSignature, $timestamp, $nonce, $encrypt, $tolerance = self::DEFAULT_TOLERANCE)
  {
    if (!$this->checkTimestamp($timestamp, $tolerance)) {
      return false;
    }

    $expected = $this->msgSignature($timestamp, $nonce, $encrypt);
    if (!$expected) {
      return false;
    }

    if (!hash_equals($expected, (string) $msgSignature)) {
      return $this->break(401, "401:WechatMessageSignatureInvalid", "消息推送签名校验失败");
    }

    return true;
  }

  /**
   * 解密安全模式报文
   *
   * 解密后按微信规则剥离 16 字节随机串、4 字节消息长度和尾部 appid，
   * 并校验 appid 与当前账号一致。
   *
   * @param string $encrypt 报文中的 Encrypt 密文
   * @return string|boolean 成功返回明文消息，失败返回 false
   */
  public function decrypt($encrypt)
  {
    $encodingAESKey = $this->account->messageEncodingAESKey();
    if ($encodingAESKey === null || $encodingAESKey === "") {
      return $this->break(500, "500:WechatMessageAESKeyMissing", "未配置消息推送 EncodingAESKey");
    }
    if (strlen($encodingAESKey) !== 43) {
      return $this->break(500, "500:WechatMessageAESKeyInvalid", "EncodingAESKey 长度必须为 43 位");
    }

    $key = base64_decode($encodingAESKey . "=", true);
    if ($key === false || strlen($key) !== 32) {
      return $this->break(500, "500:WechatMessageAESKeyInvalid", "EncodingAESKey 解码失败");
    }

    $cipher = base64_decode((string) $encrypt, true);
    if ($cipher === false || $cipher === "") {
      return $this->break(400, "400:WechatMessageEncryptInvalid", "Encrypt 密文解码失败");
    }

    $plain = openssl_decrypt(
      $cipher,
      "AES-256-CBC",
      $key,
      OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
      substr($key, 0, 16)
    );
    if ($plain === false || $plain === "") {
      return $this->break(400, "400:WechatMessageDecryptFailed", "消息解密失败");
    }

    $pad = ord(substr($plain, -1));
    if ($pad < 1 || $pad > 32 || $pad > strlen($plain)) {
      return $this->break(400, "400:WechatMessagePaddingInvalid", "消息填充非法");
    }
    if (substr($plain, -$pad) !== str_repeat(chr($pad), $pad)) {
      return $this->break(400, "400:WechatMessagePaddingInvalid", "消息填充非法");
    }
    $plain = substr($plain, 0, -$pad);

    if (strlen($plain) < 20) {
      return $this->break(400, "400:WechatMessageLengthInvalid", "消息长度非法");
    }

    $length = unpack("N", substr($plain, 16, 4))[1];
    if ($length < 0 || 20 + $length > strlen($plain)) {
      return $this->break(400, "400:WechatMessageLengthInvalid", "消息长度非法");
    }

    $message = substr($plain, 20, $length);
    $fromAppId = substr($plain, 20 + $length);
    if ($fromAppId !== (string) $this->account->appId()) {
      return $this->break(401, "401:WechatMessageAppIdMismatch", "消息 appid 与当前账号不一致");
    }

    return $message;
  }

  /**
   * 校验时间戳是否在允许范围内
   *
   * @param string $timestamp URL 参数 timestamp
   * @param integer $tolerance 允许的偏差（秒），0 表示不校验
   * @return boolean
   */
  protected function checkTimestamp($timestamp, $tolerance)
  {
    if ($tolerance <= 0) {
      return true;
    }

    $timestamp = (int) $timestamp;
    if ($timestamp <= 0 || abs(time() - $timestamp) > $tolerance) {
      return $this->break(401, "401:WechatMessageExpired", "消息推送时间戳已过期");
    }

    return true;
  }
}