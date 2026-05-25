<?php

declare(strict_types=1);

namespace App\Domain\User;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\Util\AccountFormat;
use App\Domain\Social\AudienceCardRepository;

/**
 * 个人资料服务（读取 + 更新 · 含嘉宾「公开我的名片」开关）
 *
 * 收口 US-104 的业务规则（与存储解耦，纯类可测）：
 *  - profile()：按 user_id 取完整用户行；若为嘉宾，附带其名片公开态（cardPublic）；
 *  - update() ：按白名单更新本人资料列（头像/姓名/单位/职务/邮箱/简介/身份标签），
 *               并对嘉宾持久化「公开我的名片」开关至 hc_audience_card.publish_status。
 *
 * 鉴权由接口层 {@see \App\Common\BaseApi::loginRequired()} 前置保证（未登录 → 401）；
 * 本服务对 userId<=0 / 账号不存在仍做防御性校验（抛 401），保证可独立测试。
 *
 * ⚠️ 不变式（FR-4 / FR-26）：
 *  - 身份标签（identity_tags）仅作展示与筛选，更新【绝不】改写 effective_role_code / role_codes / role_source；
 *  - 「公开我的名片」开关【仅嘉宾】可设置，非嘉宾调用返回明确错误码（403 FORBIDDEN）。
 *
 * 返回 {@see ProfileView}（用户行 + 派生 cardPublic），由接口层经 {@see UserPresenter} 序列化，
 * 序列化（脱敏 / camelCase）保持单一入口，本服务不做展示层处理。
 */
final class ProfileService
{
    /**
     * 可直接更新的单语言资料列：前端入参键 => [DB 列名, 最大字符数（对齐 008 迁移 VARCHAR 长度）]。
     * 身份标签 / 邮箱 / 名片开关另行单独校验（见 update()）。
     *
     * @var array<string, array{0: string, 1: int}>
     */
    private const STRING_FIELDS = array(
        'name'    => array('real_name', 128),
        'avatar'  => array('avatar_url', 512),
        'company' => array('organization', 255),
        'title'   => array('position', 128),
        'bio'     => array('bio', 2000),
    );

    public function __construct(
        private readonly UserRepository $users,
        private readonly AudienceCardRepository $cards,
    ) {
    }

    /**
     * 读取个人资料。
     *
     * @param int $userId 当前登录用户 id
     * @return ProfileView 用户行 + 嘉宾名片公开态（非嘉宾为 null）
     * @throws BizException 未登录 / 账号不存在（401）
     */
    public function profile(int $userId): ProfileView
    {
        $row = $this->requireUser($userId);
        $cardPublic = $this->isGuest($row) ? $this->readCardPublic($userId) : null;

        return new ProfileView($row, $cardPublic);
    }

    /**
     * 更新个人资料（仅写入入参提供的字段；身份标签不改写角色）。
     *
     * @param int                  $userId 当前登录用户 id
     * @param array<string, mixed> $patch  前端 ProfileUpdate（camelCase 键，仅含变更字段）
     * @return ProfileView 更新后的用户行 + 嘉宾名片公开态（非嘉宾为 null）
     * @throws BizException 未登录（401）、字段非法 / 超长 / 邮箱格式错误（400）、
     *                      邮箱已被占用（ACCOUNT_EXISTS）、非嘉宾设置名片开关（403）
     */
    public function update(int $userId, array $patch): ProfileView
    {
        $row = $this->requireUser($userId);
        $isGuest = $this->isGuest($row);

        // 1) 白名单资料列（绝不含 role_codes / effective_role_code / role_source）。
        $columns = $this->buildColumnUpdates($patch, $userId);

        // 2) 嘉宾「公开我的名片」开关（仅嘉宾可设置；非嘉宾提供该字段 → 403）。
        $cardPublic = null;
        if (array_key_exists('cardPublic', $patch)) {
            if (!$isGuest) {
                throw new BizException('仅嘉宾可设置公开我的名片', Code::FORBIDDEN);
            }
            $cardPublic = (bool) $patch['cardPublic'];
            $this->cards->setPublishStatus($userId, $cardPublic);
        }

        // 3) 写入资料列（有变更才写；update 返回最新完整行）。
        if ($columns !== array()) {
            $updated = $this->users->update($userId, $columns);
            if ($updated === null) {
                throw new BizException('请先登录', Code::UNAUTHORIZED);
            }
            $row = $updated;
        }

        // 4) 出参 cardPublic：嘉宾才携带——本次设过用设值，否则读当前持久态。
        if ($isGuest && $cardPublic === null) {
            $cardPublic = $this->readCardPublic($userId);
        }

        return new ProfileView($row, $cardPublic);
    }

    /**
     * 由 patch 构建待写入的 hc_user 列（snake_case）。仅纳入入参实际提供的字段。
     *
     * @param array<string, mixed> $patch
     * @return array<string, mixed> 列名 => 值（identity_tags 为数组）
     * @throws BizException 字段非法 / 超长 / 邮箱格式 / 邮箱占用
     */
    private function buildColumnUpdates(array $patch, int $userId): array
    {
        $columns = array();

        foreach (self::STRING_FIELDS as $key => $spec) {
            if (!array_key_exists($key, $patch)) {
                continue;
            }
            $value = $patch[$key];
            if (!is_string($value)) {
                throw new BizException('资料字段格式非法', Code::BAD_REQUEST);
            }
            $value = trim($value);
            if (mb_strlen($value) > $spec[1]) {
                throw new BizException('资料字段超出长度限制', Code::BAD_REQUEST);
            }
            $columns[$spec[0]] = $value;
        }

        if (array_key_exists('email', $patch)) {
            $columns['email'] = $this->validateEmail($patch['email'], $userId);
        }

        if (array_key_exists('identityTags', $patch)) {
            try {
                $columns['identity_tags'] = IdentityTags::normalize($patch['identityTags']);
            } catch (\InvalidArgumentException $e) {
                throw new BizException($e->getMessage(), Code::BAD_REQUEST);
            }
        }

        return $columns;
    }

    /**
     * 校验邮箱：格式合法 + 未被他人占用（与本人现有邮箱相同视为无变更，放行）。
     *
     * @param mixed $value  入参邮箱
     * @param int   $userId 当前用户 id
     * @return string 规范化后的邮箱
     * @throws BizException 格式非法（400）/ 已被他人占用（ACCOUNT_EXISTS）
     */
    private function validateEmail(mixed $value, int $userId): string
    {
        if (!is_string($value)) {
            throw new BizException('邮箱格式不正确', Code::BAD_REQUEST);
        }
        $email = trim($value);
        if (!AccountFormat::isEmail($email)) {
            throw new BizException('邮箱格式不正确', Code::BAD_REQUEST);
        }

        $owner = $this->users->findByAccount('email', $email);
        if ($owner !== null && (int) ($owner['user_id'] ?? 0) !== $userId) {
            throw new BizException('该邮箱已被使用', Code::ACCOUNT_EXISTS);
        }

        return $email;
    }

    /**
     * 取当前登录用户行（兼具鉴权防御）。
     *
     * @return array<string, mixed>
     * @throws BizException 未登录 / 账号不存在（401）
     */
    private function requireUser(int $userId): array
    {
        if ($userId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        $row = $this->users->findById($userId);
        if ($row === null) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        return $row;
    }

    /** 是否嘉宾（effective_role_code === guest；guest 在本工程语义为嘉宾，非未登录访客）。 */
    private function isGuest(array $row): bool
    {
        return ($row['effective_role_code'] ?? '') === Role::GUEST;
    }

    /** 读取名片公开态（无名片行视为未公开）。 */
    private function readCardPublic(int $userId): bool
    {
        $card = $this->cards->findByUserId($userId);
        if ($card === null) {
            return false;
        }

        return (int) ($card['publish_status'] ?? 0) === 1;
    }
}
