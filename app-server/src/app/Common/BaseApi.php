<?php

declare(strict_types=1);

namespace App\Common;

use App\Common\Auth\AuthToken;
use App\Common\Auth\Authenticator;
use App\Common\Auth\Identity;
use App\Common\Auth\PermissionGuard;
use App\Common\Exception\BizException;
use PhalApi\Api;

use function PhalApi\DI;

/**
 * 项目接口基类
 *
 * 所有业务接口（Auth/Cms/Activity/...）应继承本类，以统一：
 *  - 参数边界校验：复用 PhalApi getRules() 机制（系统边界验证）
 *  - 多语言入参：通过 lang() 读取请求语言，供多语言序列化使用（工具见 Common\I18n\Lang）
 *  - 鉴权中间件：userCheck() 解析 token/session，注入 user_id 与 effective_role_code；
 *               受限接口（loginRequired()=true）未登录返回 401。
 *
 * 响应统一由框架封装为 {ret,data,msg}，业务方法直接 return data 数组即可。
 */
abstract class BaseApi extends Api
{
    /** 当前请求身份（鉴权后注入；未登录为 null） */
    protected ?Identity $identity = null;

    /** 当前用户 ID（未登录为 0） */
    protected int $userId = 0;

    /** 当前生效角色码（未登录为 guest） */
    protected string $effectiveRoleCode = Identity::GUEST_ROLE;

    /**
     * 接口参数规则（子类按需重载/合并）
     *
     * 返回结构示例：
     *   return array(
     *       '*'      => array('lang' => array('name' => 'lang', 'default' => 'zh')),
     *       'detail' => array('id' => array('name' => 'id', 'type' => 'int', 'require' => true)),
     *   );
     *
     * @return array<string, mixed>
     */
    public function getRules()
    {
        return array();
    }

    /**
     * 解析当前请求语言，回退到配置的默认语言
     *
     * 取值顺序：?lang= -> config(app.i18n.default_lang) -> 'zh'，并约束在支持列表内。
     */
    protected function lang(): string
    {
        $di = DI();
        $default = (string) $di->config->get('app.i18n.default_lang', 'zh');
        $supported = (array) $di->config->get('app.i18n.supported', array('zh', 'en'));

        $lang = (string) $di->request->get('lang', $default);

        return in_array($lang, $supported, true) ? $lang : $default;
    }

    /**
     * 是否要求登录
     *
     * 默认 false（公开接口允许游客访问）。受限接口在子类重载返回 true，
     * 未携带有效登录态时由 userCheck() 抛出 401。
     */
    protected function loginRequired(): bool
    {
        return false;
    }

    /**
     * 鉴权中间件钩子（PhalApi Api::init() 在动作执行前自动调用）
     *
     * 解析 token/session → 注入 user_id 与 effective_role_code；
     * 受限接口未登录抛出明确错误码 401。公开接口允许游客（保留默认 userId=0 / guest）。
     *
     * @throws BizException 受限接口未登录时（ret=401）
     */
    protected function userCheck()
    {
        $identity = $this->resolveIdentity();

        if ($identity === null) {
            if ($this->loginRequired()) {
                throw new BizException('请先登录', Code::UNAUTHORIZED);
            }

            return;
        }

        $this->identity = $identity;
        $this->userId = $identity->userId;
        $this->effectiveRoleCode = $identity->effectiveRoleCode;
    }

    /**
     * 从当前请求解析身份（token 优先，session 兜底）
     *
     * 未配置令牌密钥（app.auth.token_secret 为空）时视作无登录态，公开接口仍可访问。
     */
    private function resolveIdentity(): ?Identity
    {
        $di = DI();
        $secret = (string) $di->config->get('app.auth.token_secret', '');
        if ($secret === '') {
            return null;
        }

        $ttl = (int) $di->config->get('app.auth.token_ttl', AuthToken::DEFAULT_TTL);
        $authenticator = new Authenticator(new AuthToken($secret, $ttl));

        $identity = $authenticator->fromToken($this->readRawToken());
        if ($identity !== null) {
            return $identity;
        }

        if (isset($_SESSION) && is_array($_SESSION) && $_SESSION !== array()) {
            return $authenticator->fromSession($_SESSION);
        }

        return null;
    }

    /**
     * 读取原始 token：Authorization 头优先，回退 ?token= 参数
     */
    private function readRawToken(): ?string
    {
        $header = isset($_SERVER['HTTP_AUTHORIZATION']) ? trim((string) $_SERVER['HTTP_AUTHORIZATION']) : '';
        if ($header !== '') {
            return $header;
        }

        $param = (string) DI()->request->get('token', '');

        return $param !== '' ? $param : null;
    }

    /** 当前用户 ID（供子类业务使用；未登录为 0） */
    protected function currentUserId(): int
    {
        return $this->userId;
    }

    /** 当前生效角色码（供子类业务使用；未登录为 guest） */
    protected function currentRoleCode(): string
    {
        return $this->effectiveRoleCode;
    }

    /** 是否已登录 */
    protected function isLoggedIn(): bool
    {
        return $this->userId > 0;
    }

    /**
     * 构造功能权限校验器（供子类接口在动作内调用）。
     *
     * 由当前请求身份构造：未登录（游客）与各业务角色由 identity 区分，避免把游客误判为
     * 业务角色 guest（嘉宾）。展商主体绑定状态需由具体业务从 Model 层查得后传入。
     *
     * 用法：
     *   $this->access()->requireRole(Role::STAFF);          // 仅工作人员
     *   $this->access($bound)->requireExhibitorManage();    // 展商 + 已绑定主体
     *   if ($this->access()->can(Permission::ACTIVITY_SIGNUP)) { ... }
     *
     * @param bool $exhibitorBound 当前用户是否已绑定展商主体
     */
    protected function access(bool $exhibitorBound = false): PermissionGuard
    {
        return PermissionGuard::forIdentity($this->identity, $exhibitorBound);
    }
}
