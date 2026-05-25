<?php
/**
 * 第三方集成配置（feature flag + 凭据）
 *
 * 收口十个第三方集成的开关与凭据，全部经【环境变量】注入：
 *   保利威 / 票务 / 老展商同步 / 短信邮件 / 滑动验证 / 第三方登录 / Push 推送 / 微信订阅消息 / AI 文档解析 / 对象存储。
 *
 * 约定：
 *  - 每个集成至少有 `enabled` 布尔开关，默认【关闭】（缺省即未配置 → 走 Mock 兜底降级，不阻塞主链路）。
 *  - 凭据/端点一律 getenv 注入，默认空串；切勿在源码内硬编码任何密钥。
 *  - 开关与配置由 {@see App\Common\Adapter\FeatureFlags} 读取，适配器由 {@see App\Common\Adapter\ThirdPartyManager} 解析。
 *
 * 本地可用 thirdparty_dev.php 等覆盖（已 .gitignore），生产走环境变量 / 密管。
 */

// 环境变量 → 布尔开关：未设置（getenv 返回 false）按关闭处理；'1'/'true'/'on'/'yes' 视为开启。
$flag = static function (string $name): bool {
    return filter_var(getenv($name), FILTER_VALIDATE_BOOLEAN);
};

// 环境变量 → 字符串：未设置回退空串。
$env = static function (string $name): string {
    $value = getenv($name);

    return $value !== false ? $value : '';
};

return array(
    // 保利威直播 / 回放
    'polyv' => array(
        'enabled'    => $flag('POLYV_ENABLED'),
        'app_id'     => $env('POLYV_APP_ID'),
        'app_secret' => $env('POLYV_APP_SECRET'),
        'user_id'    => $env('POLYV_USER_ID'),
    ),

    // 票务（购票 / 票状态同步）
    'ticket' => array(
        'enabled'  => $flag('TICKET_ENABLED'),
        'base_url' => $env('TICKET_BASE_URL'),
        'api_key'  => $env('TICKET_API_KEY'),
    ),

    // 老展商系统同步
    'exhibitor_sync' => array(
        'enabled'  => $flag('EXHIBITOR_SYNC_ENABLED'),
        'base_url' => $env('EXHIBITOR_SYNC_BASE_URL'),
        'api_key'  => $env('EXHIBITOR_SYNC_API_KEY'),
    ),

    // 短信 / 邮件
    'messaging' => array(
        'enabled'        => $flag('MESSAGING_ENABLED'),
        'sms_provider'   => $env('SMS_PROVIDER'),
        'sms_access_key' => $env('SMS_ACCESS_KEY'),
        'sms_secret'     => $env('SMS_SECRET'),
        'email_provider' => $env('EMAIL_PROVIDER'),
        'email_api_key'  => $env('EMAIL_API_KEY'),
    ),

    // 滑动验证码
    'captcha' => array(
        'enabled'  => $flag('CAPTCHA_ENABLED'),
        'provider' => $env('CAPTCHA_PROVIDER'),
        'app_id'   => $env('CAPTCHA_APP_ID'),
        'app_key'  => $env('CAPTCHA_APP_KEY'),
    ),

    // 第三方登录（Google / 微信）
    'oauth' => array(
        'enabled'             => $flag('OAUTH_ENABLED'),
        'google_client_id'    => $env('OAUTH_GOOGLE_CLIENT_ID'),
        'google_client_secret'=> $env('OAUTH_GOOGLE_CLIENT_SECRET'),
        'wechat_app_id'       => $env('OAUTH_WECHAT_APP_ID'),
        'wechat_app_secret'   => $env('OAUTH_WECHAT_APP_SECRET'),
    ),

    // App Push 推送
    'push' => array(
        'enabled'  => $flag('PUSH_ENABLED'),
        'provider' => $env('PUSH_PROVIDER'),
        'app_key'  => $env('PUSH_APP_KEY'),
        'app_secret' => $env('PUSH_APP_SECRET'),
    ),

    // 微信订阅消息
    'wechat_subscribe' => array(
        'enabled'    => $flag('WECHAT_SUBSCRIBE_ENABLED'),
        'app_id'     => $env('WECHAT_SUBSCRIBE_APP_ID'),
        'app_secret' => $env('WECHAT_SUBSCRIBE_APP_SECRET'),
    ),

    // AI 文档解析（AI 智能导入：上传文档 → 议程/嘉宾初稿，US-075）
    'doc_parse' => array(
        'enabled'  => $flag('DOC_PARSE_ENABLED'),
        'provider' => $env('DOC_PARSE_PROVIDER'),
        'base_url' => $env('DOC_PARSE_BASE_URL'),
        'api_key'  => $env('DOC_PARSE_API_KEY'),
    ),

    // 对象存储 / CDN（统一文件 / 图片上传 → 可访问 URL，US-100）
    'storage' => array(
        'enabled'    => $flag('STORAGE_ENABLED'),
        'provider'   => $env('STORAGE_PROVIDER'),
        'bucket'     => $env('STORAGE_BUCKET'),
        'region'     => $env('STORAGE_REGION'),
        'endpoint'   => $env('STORAGE_ENDPOINT'),
        'access_key' => $env('STORAGE_ACCESS_KEY'),
        'secret_key' => $env('STORAGE_SECRET_KEY'),
        'cdn_base'   => $env('STORAGE_CDN_BASE'),
    ),
);
