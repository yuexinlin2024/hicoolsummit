<?php
/**
 * 应用级配置
 *
 * - debug：调试开关。开启时异常返回 trace 且配置文件缺失会抛错；生产务必关闭。
 *   可被环境变量 APP_DEBUG（1/0）覆盖，便于不同部署环境切换。
 * - apiCommonRules：应用级统一接口参数规则，所有接口生效（PhalApi Api::getApiCommonRules）。
 *   这里声明系统边界校验的公共参数（如 version），各接口可在 getRules() 中追加自有参数。
 * - service：路由相关，default_namespace 决定 service=Xxx.Yyy 缺省补齐的命名空间。
 *
 * 多语言可翻译文本统一以 {zh,en} 结构存取，序列化工具见 US-004。
 */

$appDebug = getenv('APP_DEBUG');

return array(
    // 调试开关：默认关闭；可用环境变量 APP_DEBUG=1 打开
    'debug' => $appDebug !== false ? (bool) intval($appDebug) : false,

    // 应用级统一接口参数规则（系统边界校验：所有接口都接受可选的 version）
    'apiCommonRules' => array(
        'version' => array(
            'name'    => 'version',
            'type'    => 'string',
            'default' => '',
            'desc'    => '客户端调用的接口版本号',
        ),
    ),

    // 路由命名空间：service=Health.index 会被补齐为 App.Health.index
    'service' => array(
        'default_namespace' => 'App',
    ),

    // 默认与回退语言（多语言取值回退顺序：lang -> zh）
    'i18n' => array(
        'default_lang' => 'zh',
        'supported'    => array('zh', 'en'),
    ),

    // 鉴权：签名令牌密钥与有效期。密钥务必经环境变量注入（APP_TOKEN_SECRET），
    // 默认空字符串表示未配置——此时中间件视作无登录态（公开接口仍可访问），
    // 受限接口将一律返回 401，避免在缺密钥时静默放行。切勿在源码内硬编码密钥。
    'auth' => array(
        'token_secret' => getenv('APP_TOKEN_SECRET') ?: '',
        'token_ttl'    => intval(getenv('APP_TOKEN_TTL') ?: 604800),

        // 验证码（发码 US-014 / 注册 US-015 / 短信登录 US-016 共用）
        //  - fixed_code：开发期固定验证码，经环境变量 AUTH_DEV_FIXED_CODE 注入；
        //    默认空 = 生产随机验证码（切勿硬编码）。固定值时无需跨请求持久化即可走通链路。
        'verification' => array(
            'code_length'     => intval(getenv('AUTH_CODE_LENGTH') ?: 6),
            'ttl'             => intval(getenv('AUTH_CODE_TTL') ?: 300),
            'resend_interval' => intval(getenv('AUTH_CODE_RESEND_INTERVAL') ?: 60),
            'max_per_window'  => intval(getenv('AUTH_CODE_MAX_PER_WINDOW') ?: 5),
            'window'          => intval(getenv('AUTH_CODE_WINDOW') ?: 3600),
            'fixed_code'      => getenv('AUTH_DEV_FIXED_CODE') ?: '',
        ),
    ),

    // 邀请（生成 US-044）：邀请链接基址。二维码内容 = 邀请链接（基址 + 邀请码 + 页面类型 + 语种 + 跳转页面）。
    // 经环境变量 INVITE_LINK_BASE 注入，默认指向前台落地页；勿在源码内硬编码生产域名以外的敏感信息。
    'invite' => array(
        'link_base' => getenv('INVITE_LINK_BASE') ?: 'https://hicool.com/invite',
    ),
);
