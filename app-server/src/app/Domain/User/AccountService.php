<?php

declare(strict_types=1);

namespace App\Domain\User;

use App\Common\Code;
use App\Common\Exception\BizException;

/**
 * 已登录账号服务（当前用户信息 + 语言偏好）
 *
 * 收口 US-017 的业务规则（与存储解耦，纯类可测）：
 *  - current()    ：按 user_id 取完整用户行，供 {@see UserPresenter} 序列化返回当前用户信息；
 *  - setLanguage()：校验语言在支持列表内并持久化用户语言偏好，返回更新后的完整行。
 *
 * 鉴权由接口层 {@see \App\Common\BaseApi::loginRequired()} 前置保证（未登录 → 401）；
 * 本服务对 userId<=0 / 账号不存在仍做防御性校验（抛 {@see Code::UNAUTHORIZED}），保证可独立测试。
 * 返回持久化的完整用户行（snake_case 列名 + 解码后的数组列），不在此处做脱敏 / 序列化。
 */
final class AccountService
{
    /** 默认支持的语言集合（与 config app.i18n.supported 对齐）。 */
    public const DEFAULT_SUPPORTED_LANGS = array('zh', 'en');

    /** @var string[] 规范化后的支持语言列表（小写） */
    private array $supportedLangs;

    /**
     * @param string[] $supportedLangs 支持的语言集合（默认 zh/en）
     */
    public function __construct(
        private readonly UserRepository $users,
        array $supportedLangs = self::DEFAULT_SUPPORTED_LANGS
    ) {
        $normalized = array();
        foreach ($supportedLangs as $lang) {
            if (is_string($lang) && $lang !== '') {
                $normalized[] = strtolower(trim($lang));
            }
        }
        $this->supportedLangs = $normalized !== array() ? $normalized : self::DEFAULT_SUPPORTED_LANGS;
    }

    /**
     * 当前登录用户的完整行。
     *
     * @return array<string, mixed> 完整用户行
     * @throws BizException 未登录 / 账号不存在（401）
     */
    public function current(int $userId): array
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

    /**
     * 设置语言偏好（zh / en）并持久化。
     *
     * @return array<string, mixed> 更新后的完整用户行（lang 已为目标语言）
     * @throws BizException 语言非法（400）、未登录 / 账号不存在（401）
     */
    public function setLanguage(int $userId, string $lang): array
    {
        $lang = strtolower(trim($lang));
        if (!in_array($lang, $this->supportedLangs, true)) {
            throw new BizException('不支持的语言', Code::BAD_REQUEST);
        }

        // 先确认账号存在（兼具鉴权防御），再写入
        $this->current($userId);

        $row = $this->users->update($userId, array('lang' => $lang));
        if ($row === null) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        return $row;
    }
}
