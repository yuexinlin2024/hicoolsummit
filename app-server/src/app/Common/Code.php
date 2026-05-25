<?php

declare(strict_types=1);

namespace App\Common;

/**
 * 统一响应状态码（ret）
 *
 * 与 PhalApi 默认约定对齐：200 成功、400 非法请求、500 服务器错误。
 * 业务异常在此基础上扩展，前端按 ret ∈ {0,200} 视为成功，其余按 msg 处理。
 */
final class Code
{
    /** 成功 */
    public const SUCCESS = 200;

    /** 非法请求 / 参数校验失败 */
    public const BAD_REQUEST = 400;

    /** 未登录 / 鉴权失败（鉴权中间件见 US-004） */
    public const UNAUTHORIZED = 401;

    /** 无权限访问 */
    public const FORBIDDEN = 403;

    /** 资源不存在 */
    public const NOT_FOUND = 404;

    /** 业务规则校验失败（通用业务错误） */
    public const BIZ_ERROR = 422;

    /** 请求过于频繁（验证码发送频率超限等，US-014 起） */
    public const TOO_MANY_REQUESTS = 429;

    /** 服务器内部错误 */
    public const INTERNAL_ERROR = 500;

    // —— 鉴权 / 验证码域明确错误码（US-014 起；发码→注册/登录链路复用）——

    /** 人机滑动验证未通过（发码前置校验失败） */
    public const CAPTCHA_FAILED = 4001;

    /** 验证码错误（与存储记录不匹配） */
    public const CODE_INVALID = 4002;

    /** 验证码不存在 / 已过期 / 已失效 */
    public const CODE_EXPIRED = 4003;

    /** 账号已存在（手机号 / 邮箱已注册，US-015 注册查重） */
    public const ACCOUNT_EXISTS = 4004;

    /** 账号或密码错误（账密登录失败，US-016；故意不区分账号不存在 / 密码错误，避免账号枚举） */
    public const CREDENTIALS_INVALID = 4005;

    /** 账号不存在（短信登录命中未注册手机号，US-016；引导前往注册） */
    public const ACCOUNT_NOT_FOUND = 4006;

    // —— 文件 / 图片上传域明确错误码（US-100 起；FR-9 统一上传服务）——

    /** 未选择文件 / 空文件 */
    public const UPLOAD_EMPTY = 4101;

    /** 文件类型不支持（非 PNG/JPG/SVG/WEBP，或扩展名与 MIME 不一致） */
    public const UPLOAD_TYPE_INVALID = 4102;

    /** 文件超过大小上限（>5MB） */
    public const UPLOAD_TOO_LARGE = 4103;

    /** 上传失败（存储调用异常 / 未返回可访问 URL） */
    public const UPLOAD_FAILED = 4104;

    private function __construct()
    {
        // 纯常量类，禁止实例化
    }
}
