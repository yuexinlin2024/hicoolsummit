<?php

declare(strict_types=1);

namespace App\Api\Auth;

use App\Common\BaseApi;

/**
 * 退出登录接口
 *
 * service=App.Auth_Logout.logout → \App\Api\Auth\Logout::logout（前端 service：POST /auth/logout）
 *
 * 主链路（AC#3）：清理会话。令牌为自包含 HMAC 签名串（无状态、服务端无会话记录可吊销），
 * 登出主要由客户端丢弃 token 完成；本接口清理 $_SESSION 兜底通道（{@see BaseApi} 的 session 回退），
 * 保证服务端侧会话态被清除，并返回 {success:true}。
 *
 * 设为公开接口（loginRequired()=false）以保证幂等：已登出 / 令牌过期再次调用仍成功，不返回 401。
 */
class Logout extends BaseApi
{
    /**
     * 退出登录，清理会话兜底通道。
     *
     * @return array{success: bool}
     */
    public function logout(): array
    {
        if (isset($_SESSION) && is_array($_SESSION)) {
            $_SESSION = array();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
        }

        return array('success' => true);
    }
}
