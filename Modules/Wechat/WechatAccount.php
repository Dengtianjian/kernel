<?php

namespace kernel\Modules\Wechat;

use kernel\Foundation\Object\AbilityBaseObject;

/**
 * 微信账号
 *
 * 承载单个微信账号（公众号/小程序等）的身份信息，即 AppId 与 AppSecret，
 * 作为各业务对象（公众号、小程序等）获取账号数据的来源。
 *
 * 账号级 access_token 可直接通过 accessToken() 获取，内部委托 {@see WechatAccessToken}
 * （实例缓存 → 进程内共享缓存 → wechat_accounts 表 → 回源微信），
 * 因此与 WechatApi 取到的始终是同一份 token。
 *
 * 使用示例：
 *
 * ```php
 * $account = new WechatAccount($appId, $appSecret);
 * $account->appId();        // 读取 AppId
 * $account->appSecret();    // 读取 AppSecret
 * $account->setMessageConfig(WechatAccount::MESSAGE_MODE_ENCRYPTED, $token, $encodingAESKey);
 * $account->accessToken();  // 获取（必要时自动刷新）access_token
 * ```
 */
class WechatAccount extends AbilityBaseObject
{
  /**
   * 消息推送加密方式：明文模式
   *
   * @var string
   */
  const MESSAGE_MODE_PLAINTEXT = "plaintext";
  /**
   * 消息推送加密方式：兼容模式（明文、密文都接受）
   *
   * 微信后台选“兼容模式”时使用：已加密的报文走 msg_signature + 解密，
   * 未加密的报文走 signature，便于调试期间两种报文共存。
   *
   * @var string
   */
  const MESSAGE_MODE_COMPATIBLE = "compatible";
  /**
   * 消息推送加密方式：安全模式（仅密文）
   *
   * @var string
   */
  const MESSAGE_MODE_ENCRYPTED = "encrypted";
  /**
   * 第三方平台 AppId（公众号/小程序等）
   *
   * @var string|null
   */
  protected $appId = null;
  /**
   * 第三方平台 AppSecret
   *
   * @var string|null
   */
  protected $appSecret = null;
  /**
   * 消息推送加密方式，默认明文
   *
   * @var string
   */
  protected $messageEncryptMode = self::MESSAGE_MODE_PLAINTEXT;
  /**
   * 消息推送 Token
   *
   * @var string|null
   */
  protected $messageToken = null;
  /**
   * 消息推送 EncodingAESKey，密文模式使用
   *
   * @var string|null
   */
  protected $messageEncodingAESKey = null;
  /**
   * access_token 提供者（惰性实例化，携带本账号的 AppId/AppSecret）
   *
   * @var WechatAccessToken|null
   */
  protected $accessTokenProvider = null;
  /**
   * 初始化微信账号
   *
   * @param string|null $appId   第三方平台 AppId（公众号/小程序等）
   * @param string|null $secret  第三方平台 AppSecret
   */
  function __construct($appId, $secret)
  {
    $this->appId = $appId;
    $this->appSecret = $secret;
  }
  /**
   * 读写一体：获取或设置 AppId
   *
   * 依据调用时是否传入参数区分读写：
   * - 传入参数：设置 AppId，并返回当前实例以支持链式调用；
   * - 不传参数：返回当前已设置的 AppId。
   *
   * ```php
   * $account->appId("wx1234567890");  // 设置，返回 $account
   * $account->appId();                // 读取，返回 "wx1234567890"
   * ```
   *
   * @param string|null $data 待设置的 AppId
   * @return static|string|null 设置时返回当前实例；读取时返回 AppId，未设置时为 null
   */
  public function appId($data = null)
  {
    if (func_num_args()) {
      $this->appId = $data;
      return $this;
    }

    return $this->appId;
  }
  /**
   * 读写一体：获取或设置 AppSecret
   *
   * 依据调用时是否传入参数区分读写：
   * - 传入参数：设置 AppSecret，并返回当前实例以支持链式调用；
   * - 不传参数：返回当前已设置的 AppSecret。
   *
   * ```php
   * $account->appSecret("abcdefg");  // 设置，返回 $account
   * $account->appSecret();           // 读取，返回 "abcdefg"
   * ```
   *
   * @param string|null $data 待设置的 AppSecret
   * @return static|string|null 设置时返回当前实例；读取时返回 AppSecret，未设置时为 null
   */
  public function appSecret($data = null)
  {
    if (func_num_args()) {
      $this->appSecret = $data;
      return $this;
    }

    return $this->appSecret;
  }
  /**
   * 统一设置消息推送配置
   *
   * ```php
   * $account->setMessageConfig(WechatAccount::MESSAGE_MODE_ENCRYPTED, $token, $encodingAESKey);
   * ```
   *
   * @param string $mode 加密方式，取值见 MESSAGE_MODE_* 常量
   * @param string $token 消息推送 Token
   * @param string|null $encodingAESKey EncodingAESKey，明文模式可为空
   * @return $this
   */
  public function setMessageConfig($mode, $token, $encodingAESKey = null)
  {
    $this->messageEncryptMode = $mode;
    $this->messageToken = $token;
    $this->messageEncodingAESKey = $encodingAESKey;

    return $this;
  }
  /**
   * 获取消息推送加密方式
   *
   * @return string MESSAGE_MODE_PLAINTEXT、MESSAGE_MODE_COMPATIBLE 或 MESSAGE_MODE_ENCRYPTED
   */
  public function messageEncryptMode()
  {
    return $this->messageEncryptMode;
  }
  /**
   * 获取消息推送 Token
   *
   * @return string|null
   */
  public function messageToken()
  {
    return $this->messageToken;
  }
  /**
   * 获取消息推送 EncodingAESKey
   *
   * @return string|null
   */
  public function messageEncodingAESKey()
  {
    return $this->messageEncodingAESKey;
  }
  /**
   * 获取本账号的 access_token
   *
   * 委托 {@see WechatAccessToken}：实例缓存 → 进程内共享缓存 →
   * wechat_accounts 表 → 回源微信（稳定版接口），自动处理过期与写回。
   *
   * @param bool $forceRefresh 是否强制刷新（默认 false，命中有效缓存时直接返回）
   * @return string|null 当前有效的 access_token；未配置 AppId/AppSecret 或获取失败时返回 null
   */
  public function accessToken($forceRefresh = false)
  {
    if ($this->accessTokenProvider === null) {
      $this->accessTokenProvider = new WechatAccessToken($this->appId(), $this->appSecret());
    }

    if ($forceRefresh) {
      $data = $this->accessTokenProvider->refresh();

      return $data['access_token'] ?? null;
    }

    return $this->accessTokenProvider->token();
  }
}
