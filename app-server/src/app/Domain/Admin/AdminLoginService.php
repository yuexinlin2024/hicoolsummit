<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\User\LoginService;

/**
 * 后台登录业务服务（账密 · 纯类收口）
 *
 * 后台运营登录【复用统一账号体系】（与 app/ 同一 user_id 体系，不另建后台账号表——PRD §11 Open Question #1
 * 「运营账号是否独立」未定，本期取最小且可演进路径）：
 *  1. 账密校验复用 {@see LoginService::loginByPassword}（账号格式 / 密码 / 防枚举 / 禁用闸全部沿用，不重复实现）；
 *  2. 后台访问闸：登录账号须解析出合法运营角色（{@see AdminRole::resolveForRow}，默认工作人员 → super_admin），
 *     否则抛 403「无后台访问权限」（已登录但无后台权限，区别于账密错误的 4005）；
 *  3. 解析权限范围（{@see AdminPermissionResolver}）→ 返回不可变 {@see AdminSession}（供接口签发令牌 + 序列化菜单树）。
 *
 * 纯类、依赖注入 {@see LoginService} 与 {@see AdminPermissionResolver}，便于单测（InMemory 用户仓储 + 内存验证码服务）。
 */
final class AdminLoginService
{
    public function __construct(
        private readonly LoginService $login,
        private readonly AdminPermissionResolver $resolver
    ) {
    }

    /**
     * 后台账密登录。
     *
     * @param string $account  手机号或邮箱
     * @param string $password 登录密码
     * @throws BizException 入参为空（400）、账号或密码错误（CREDENTIALS_INVALID 4005）、
     *                      账号禁用（403）、无后台访问权限（403）
     */
    public function loginByPassword(string $account, string $password): AdminSession
    {
        // 凭据校验 / 防枚举 / 禁用闸：复用 C 端登录服务（账密路径）
        $row = $this->login->loginByPassword($account, $password);

        // 后台访问闸：须解析出合法运营角色，否则无权进入后台
        $role = AdminRole::resolveForRow($row);
        if ($role === null) {
            throw new BizException('无后台访问权限', Code::FORBIDDEN);
        }

        return new AdminSession($row, $role, $this->resolver->resolve($role));
    }

    /**
     * 由已登录用户行解析后台会话（供会话刷新 / 路由守卫复用，不再校验密码）。
     *
     * @param array<string, mixed> $row 已鉴权的用户行（含 effective_role_code）
     * @throws BizException 无后台访问权限（403）
     */
    public function sessionForRow(array $row): AdminSession
    {
        $role = AdminRole::resolveForRow($row);
        if ($role === null) {
            throw new BizException('无后台访问权限', Code::FORBIDDEN);
        }

        return new AdminSession($row, $role, $this->resolver->resolve($role));
    }
}
