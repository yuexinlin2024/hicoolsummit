<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 联系记录读取服务（message-list / message-detail · US-055）
 *
 * 收口联系记录读取的业务规则（与存储解耦、纯类可测）：
 *  - 列表：当前接收方（owner）记录，支持 全部/嘉宾/观众/名片申请 Tab（category）+ 状态（status）过滤
 *    + 关键词搜索 + 按时间倒序（AC#1）；分类/状态/倒序为仓储职责，跨字段多语言关键词搜索在本服务层完成（可测）；
 *  - 详情：按归属取一条（非本人记录 → 404），进详情更新已读后返回（与通知详情同口径）；
 *    嘉宾收到的「交换名片申请」即 category=card_request 记录（owner=嘉宾），随列表/详情天然承载（AC#1）。
 *
 * 鉴权由接口层 loginRequired() 保证（联系记录为 per-user 私有数据），本服务按 ownerUserId 收口业务。
 */
final class MessageService
{
    /** 列表分类 Tab（'all'/空 = 全部）；非白名单值忽略（视作不过滤）。 */
    private const CATEGORIES = array('guest', 'audience', 'card_request');

    /** 处理状态过滤白名单；非白名单值忽略（视作不过滤）。 */
    private const STATUSES = array('pending', 'following', 'done', 'closed');

    public function __construct(private readonly MessageRepository $messages)
    {
    }

    /**
     * 联系记录列表（搜索 + Tab + 状态 + 倒序）。
     *
     * @param int                  $ownerUserId 当前接收方 user_id
     * @param array<string, mixed> $filters     可选过滤：category / status / keyword（缺省=全部）
     * @return array<int, array<string, mixed>> 前端 MessageRecord[] 契约
     */
    public function list(int $ownerUserId, array $filters = array()): array
    {
        $category = $this->filterValue($filters['category'] ?? '', self::CATEGORIES);
        $status   = $this->filterValue($filters['status'] ?? '', self::STATUSES);

        $rows = $this->messages->listForOwner($ownerUserId, $category, $status);

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $rows = $this->filterByKeyword($rows, $keyword);
        }

        return array_map(static fn (array $row): array => MessagePresenter::toApi($row), $rows);
    }

    /**
     * 联系记录详情（进详情更新已读）。
     *
     * @param int $ownerUserId 当前接收方 user_id
     * @param int $messageId   记录主键 message_id
     * @return array<string, mixed> 前端 MessageRecord 契约（read=true）
     * @throws BizException 记录不存在或不属于当前用户（404）
     */
    public function detail(int $ownerUserId, int $messageId): array
    {
        $row = $this->messages->findForOwner($messageId, $ownerUserId);
        if ($row === null) {
            throw new BizException('联系记录不存在', Code::NOT_FOUND);
        }

        if ((int) ($row['is_read'] ?? 0) !== 1) {
            $this->messages->markRead($messageId, $ownerUserId);
            $row['is_read'] = 1;
        }

        return MessagePresenter::toApi($row);
    }

    /**
     * 归一过滤值：空 / 'all' → null（不过滤）；白名单内原样；非白名单 → null（忽略非法过滤）。
     */
    private function filterValue(mixed $value, array $allowed): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || strtolower($value) === 'all') {
            return null;
        }

        return in_array($value, $allowed, true) ? $value : null;
    }

    /**
     * 关键词搜索：匹配发起方姓名 / 公司（{zh,en}）/ 摘要（{zh,en}），大小写不敏感。
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function filterByKeyword(array $rows, string $keyword): array
    {
        $needle = self::lower($keyword);

        return array_values(array_filter($rows, static function (array $row) use ($needle): bool {
            $haystacks = array(
                (string) ($row['from_name'] ?? ''),
                Lang::pick($row['from_company'] ?? null, 'zh'),
                Lang::pick($row['from_company'] ?? null, 'en'),
                Lang::pick($row['summary'] ?? null, 'zh'),
                Lang::pick($row['summary'] ?? null, 'en'),
            );
            foreach ($haystacks as $hay) {
                if ($hay !== '' && str_contains(self::lower($hay), $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** 多字节安全的小写化（中英文混排关键词）。 */
    private static function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
