<?php

declare(strict_types=1);

namespace App\Api\User;

use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\User\ProfileService;
use App\Domain\User\ProfileView;
use App\Domain\User\UserPresenter;

use function PhalApi\DI;

/**
 * 个人资料接口（读取 + 更新 · 含嘉宾「公开我的名片」开关）
 *
 * service=App.User_Profile.index  → \App\Api\User\Profile::index （前端 service：GET  /user/profile）
 * service=App.User_Profile.update → \App\Api\User\Profile::update（前端 service：PUT  /user/profile）
 *
 * 主链路（US-104）：业务规则下沉纯类 {@see ProfileService}，本接口仅负责传输层
 * （鉴权 / 取参 / 经 {@see UserPresenter} 序列化）。返回前端 `User` 契约（camelCase，手机/邮箱脱敏；
 * 嘉宾附带 cardPublic）。更新仅写入入参实际提供的字段（前端 ProfileUpdate 仅传变更项）。
 *
 * 受限接口（loginRequired()=true）：本人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 *
 * ⚠️ 取参经 {@see \PhalApi\Request} 读取（$_GET/$_POST 数据源），与既有 auth 接口（Register/Login）同口径；
 *    REST 路径（/user/profile）→ service 的映射由部署层（Nginx 重写）承载，不在本 story 收口范围。
 */
class Profile extends BaseApi
{
    /** 可更新的单语言字符串资料字段（前端 ProfileUpdate 键，与 ProfileService 白名单对齐）。 */
    private const STRING_PATCH_KEYS = array('name', 'avatar', 'company', 'title', 'bio', 'email');

    protected function loginRequired(): bool
    {
        return true;
    }

    /**
     * 读取个人资料。
     *
     * @return array<string, mixed> 前端 User 契约（嘉宾附带 cardPublic）
     * @throws BizException 未登录 / 账号不存在（401）
     */
    public function index(): array
    {
        $view = $this->service()->profile($this->currentUserId());

        return $this->present($view);
    }

    /**
     * 更新个人资料（仅写入入参提供的字段）。
     *
     * @return array<string, mixed> 更新后的前端 User 契约（嘉宾附带 cardPublic）
     * @throws BizException 未登录（401）、字段非法 / 超长 / 邮箱格式（400）、
     *                      邮箱占用（ACCOUNT_EXISTS）、非嘉宾设置名片开关（403）
     */
    public function update(): array
    {
        $view = $this->service()->update($this->currentUserId(), $this->buildPatch());

        return $this->present($view);
    }

    private function service(): ProfileService
    {
        return new ProfileService(DI()->userRepository, DI()->audienceCardRepository);
    }

    /**
     * 从请求构建资料更新 patch：仅纳入实际提供的字段（缺省字段不进入 patch，避免误覆盖）。
     *
     * @return array<string, mixed>
     */
    private function buildPatch(): array
    {
        $request = DI()->request;
        $patch = array();

        foreach (self::STRING_PATCH_KEYS as $key) {
            $value = $request->get($key, null);
            if ($value !== null) {
                $patch[$key] = is_string($value) ? $value : (string) $value;
            }
        }

        $tags = $request->get('identityTags', null);
        if ($tags !== null) {
            $patch['identityTags'] = $tags;
        }

        $cardPublic = $request->get('cardPublic', null);
        if ($cardPublic !== null) {
            $patch['cardPublic'] = filter_var($cardPublic, FILTER_VALIDATE_BOOLEAN);
        }

        return $patch;
    }

    /**
     * @return array<string, mixed> 前端 User 契约
     */
    private function present(ProfileView $view): array
    {
        return UserPresenter::toApi($view->userRow, $view->cardPublic);
    }
}
