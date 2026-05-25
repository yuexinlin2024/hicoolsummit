<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Notice\NotificationEvents;
use App\Domain\Notice\NotificationService;
use Closure;
use Throwable;

/**
 * 社交域【后台运营】服务（交流意向处理池 + 联系能力统一配置 · US-109 / admin US-093）
 *
 * 业务规则下沉的纯类（与存储解耦经 {@see SocialAdminRepository}，便于以内存替身单测）。覆盖：
 *  - listIntentions() / getIntention()：处理池列表（按时间/目标/类型/提交人/公司/状态/跟进人筛选）与详情（AC#1）；
 *  - process()：状态写（待处理→已转达/已完成/已关闭），回写转达时间 / 备注 / 关闭原因 / 处理人 / 处理时间，
 *    且【被转达】触发 US-101 通知（emit intention_delivered，作为 US-102 KPI 数据源，AC#2）；
 *  - assign() ：分配跟进人（AC#2）；
 *  - getContactConfig() / saveContactConfig()：联系能力统一配置的读 + upsert 写
 *    （是否公开邮箱 / 允许留言 / 允许展示名片 / 身份标签 / 所属主体 / 关联活动展商，写入 hc_audience_card，AC#3）。
 *
 * 写操作的【后台运营角色鉴权】是接口层关注点（{@see \App\Api\Admin\Social} 经 AdminAccessGuard 校验），
 * 本服务只承载校验 / 落库的业务规则，保持纯类可测。错误一律 {@see BizException} 携明确错误码
 * （决策非法 / 必填为空 422、资源不存在 404）。
 *
 * 注入时钟（Closure，默认 time()）以保测试确定性（同 {@see \App\Domain\Auth\VerificationCodeService} 口径）：
 * 转达 / 处理时间均由本服务计算 'Y-m-d H:i:s' 写入（DATETIME 列非自动）。
 * 通知器（{@see NotificationService}）为可选注入：未注入则不发通知（不阻塞处理主链路）；
 * 通知失败亦被吞掉（旁路，绝不阻塞处理写，沿用 US-101「结果走通知归通知域、不阻塞主链路」）。
 */
final class SocialAdminService
{
    /** 处理状态字典（与 US-102 KPI「被转达」集合 delivered/completed 对齐）。 */
    private const STATUSES = array('pending', 'delivered', 'completed', 'closed');

    /** 处理决策 → 目标状态。 */
    private const DECISIONS = array(
        'deliver'  => 'delivered',
        'complete' => 'completed',
        'close'    => 'closed',
    );

    /** 合法目标类型（对齐 hc_intention.target_type）。 */
    private const TARGET_TYPES = array('user', 'exhibitor', 'activity');

    /** 备注 / 原因长度上限（对齐 hc_intention.process_remark / close_reason）。 */
    private const MAX_REMARK = 1000;

    /** 身份标签上限（避免异常长列表）。 */
    private const MAX_IDENTITY_TAGS = 20;

    /** @var Closure(): int 当前时间戳提供者（默认 time()，可注入保测试确定性）。 */
    private Closure $clock;

    public function __construct(
        private readonly SocialAdminRepository $repository,
        private readonly ?NotificationService $notifier = null,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    // ───────────────────────── 交流意向处理池：读 ─────────────────────────

    /**
     * 交流意向列表（按筛选，已序列化为后台契约）。
     *
     * @param array<string, mixed> $filters 见 {@see SocialAdminRepository::listIntentions}
     * @return array<int, array<string, mixed>>
     */
    public function listIntentions(array $filters = array()): array
    {
        $list = array();
        foreach ($this->repository->listIntentions($this->normalizeFilters($filters)) as $row) {
            $list[] = SocialAdminPresenter::intention($row);
        }

        return $list;
    }

    /**
     * 单条交流意向详情（AC#1）。
     *
     * @return array<string, mixed>
     * @throws BizException 意向不存在（404）
     */
    public function getIntention(string $intentionId): array
    {
        $id  = $this->requireId($intentionId, '交流意向不存在');
        $row = $this->repository->findIntention($id);
        if ($row === null) {
            throw new BizException('交流意向不存在', Code::NOT_FOUND);
        }

        return SocialAdminPresenter::intention($row);
    }

    // ───────────────────────── 交流意向处理池：写 ─────────────────────────

    /**
     * 状态写（待处理→已转达/已完成/已关闭），回写转达时间 / 备注 / 关闭原因 / 处理人 / 处理时间；
     * 决策为 deliver 时触发 US-101「交流意向已转达」通知（AC#2）。
     *
     * @param string $intentionId    意向 id
     * @param string $decision       deliver / complete / close
     * @param string $remark         处理备注 / 跟进内容（可选）
     * @param string $reason         关闭原因（close 时必填）
     * @param int    $operatorUserId 处理人 user_id（后台运营；<=0 视作未知→null）
     * @return array{id: string, status: string}
     * @throws BizException 意向不存在（404）；决策非法 / 关闭原因为空（422）
     */
    public function process(string $intentionId, string $decision, string $remark, string $reason, int $operatorUserId): array
    {
        $id  = $this->requireId($intentionId, '交流意向不存在');
        $row = $this->repository->findIntention($id);
        if ($row === null) {
            throw new BizException('交流意向不存在', Code::NOT_FOUND);
        }

        $decision = trim($decision);
        if (!isset(self::DECISIONS[$decision])) {
            throw new BizException('处理决策非法', Code::BIZ_ERROR);
        }
        $statusTo = self::DECISIONS[$decision];

        $now        = $this->now();
        $attributes = array(
            'process_status' => $statusTo,
            'processed_at'   => $now,
            'processed_by'   => $operatorUserId > 0 ? $operatorUserId : null,
        );

        $remarkText = $this->clampText($remark);
        if ($remarkText !== null) {
            $attributes['process_remark'] = $remarkText;
        }

        if ($decision === 'deliver') {
            $attributes['delivered_at'] = $now;
        }

        if ($decision === 'close') {
            $reasonText = $this->clampText($reason);
            if ($reasonText === null) {
                throw new BizException('请填写关闭原因', Code::BIZ_ERROR);
            }
            $attributes['close_reason'] = $reasonText;
        }

        $this->repository->updateIntention($id, $attributes);

        if ($decision === 'deliver') {
            $this->notifyDelivered($row);
        }

        return array('id' => (string) $id, 'status' => $statusTo);
    }

    /**
     * 分配跟进人（AC#2）。
     *
     * @param string $intentionId    意向 id
     * @param string $assigneeUserId 跟进人 user_id
     * @param int    $operatorUserId 操作人 user_id
     * @return array{id: string, assigneeUserId: string}
     * @throws BizException 意向不存在（404）；未选择跟进人（422）
     */
    public function assign(string $intentionId, string $assigneeUserId, int $operatorUserId): array
    {
        $id = $this->requireId($intentionId, '交流意向不存在');
        if ($this->repository->findIntention($id) === null) {
            throw new BizException('交流意向不存在', Code::NOT_FOUND);
        }

        $assignee = $this->parseId($assigneeUserId);
        if ($assignee === null) {
            throw new BizException('请选择跟进人', Code::BIZ_ERROR);
        }

        $this->repository->updateIntention($id, array(
            'assignee_user_id' => $assignee,
            'processed_by'     => $operatorUserId > 0 ? $operatorUserId : null,
            'processed_at'     => $this->now(),
        ));

        return array('id' => (string) $id, 'assigneeUserId' => (string) $assignee);
    }

    // ───────────────────────── 联系能力统一配置（hc_audience_card） ─────────────────────────

    /**
     * 读取某用户当前联系能力配置（无名片行则返回默认配置，便于后台表单回填）。
     *
     * @return array<string, mixed>
     * @throws BizException 用户 id 非法（422）
     */
    public function getContactConfig(string $userId): array
    {
        $uid = $this->parseId($userId);
        if ($uid === null) {
            throw new BizException('请指定用户', Code::BIZ_ERROR);
        }

        $row = $this->repository->findCardByUserId($uid);
        if ($row === null) {
            // 无名片行：返回该用户的默认配置（始终输出键，供表单初始化）。
            return SocialAdminPresenter::card(array('user_id' => $uid));
        }

        return SocialAdminPresenter::card($row);
    }

    /**
     * 联系能力统一配置写（按 user_id upsert 写入 hc_audience_card，AC#3）。
     *
     * 入参（camelCase，系统边界传入）：
     *  - publicEmail        ：对外公开邮箱（空串=不公开邮箱）；
     *  - allowMessage       ：是否允许留言 / 发起交流意向（bool）；
     *  - publishStatus      ：是否允许展示名片（「公开我的名片」开关，bool）；
     *  - identityTags       ：身份标签（string[]，仅展示与筛选，不决定权限）；
     *  - affiliatedEntity   ：所属主体（运营配置的归属机构 / 主体名称，空串=清空）；
     *  - relatedExhibitorId ：关联活动展商 id（0 / 空=清空）。
     *
     * @param string               $userId 名片归属用户 id
     * @param array<string, mixed> $input
     * @return array<string, mixed> 写入后的配置契约
     * @throws BizException 用户 id 非法（422）
     */
    public function saveContactConfig(string $userId, array $input): array
    {
        $uid = $this->parseId($userId);
        if ($uid === null) {
            throw new BizException('请指定用户', Code::BIZ_ERROR);
        }

        $attributes = array(
            'public_email'         => $this->stringOrNull($input['publicEmail'] ?? ''),
            'allow_message'        => $this->boolInt($input['allowMessage'] ?? true),
            'publish_status'       => $this->boolInt($input['publishStatus'] ?? false),
            'identity_tags'        => $this->normalizeIdentityTags($input['identityTags'] ?? array()),
            'affiliated_entity'    => $this->stringOrNull($input['affiliatedEntity'] ?? ''),
            'related_exhibitor_id' => $this->parseId((string) ($input['relatedExhibitorId'] ?? '')),
        );

        $row = $this->repository->saveCardConfig($uid, $attributes);

        return SocialAdminPresenter::card($row);
    }

    // ───────────────────────── 内部工具 ─────────────────────────

    /**
     * 「被转达」→ 给提交人发一条站内通知（US-101 intention_delivered；提交人为游客时 emit 内部跳过）。
     *
     * 旁路：未注入通知器则不发；通知失败被吞掉（绝不阻塞处理写主链路）。
     *
     * @param array<string, mixed> $intentionRow 处理前的意向行
     */
    private function notifyDelivered(array $intentionRow): void
    {
        if ($this->notifier === null) {
            return;
        }

        $submitterUserId = (int) ($intentionRow['submitter_user_id'] ?? 0);
        if ($submitterUserId <= 0) {
            return;
        }

        try {
            $this->notifier->emit(NotificationEvents::INTENTION_DELIVERED, $submitterUserId, array(
                'content' => array(
                    'zh' => '您提交的交流意向已被转达，我们会尽快协助对接。',
                    'en' => 'Your connection intention has been delivered. We will help facilitate the connection.',
                ),
            ));
        } catch (Throwable) {
            // 通知为旁路，失败不影响处理写主链路（与 US-101「不阻塞主链路」一致）。
        }
    }

    /**
     * 归一化筛选条件（trim 标量、目标 / 跟进人解析为 int，缺省视作不过滤）。
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function normalizeFilters(array $filters): array
    {
        return array(
            'targetType'     => trim((string) ($filters['targetType'] ?? '')),
            'targetId'       => $this->parseId((string) ($filters['targetId'] ?? '')) ?? 0,
            'intentionType'  => trim((string) ($filters['intentionType'] ?? '')),
            'status'         => trim((string) ($filters['status'] ?? '')),
            'name'           => trim((string) ($filters['name'] ?? '')),
            'company'        => trim((string) ($filters['company'] ?? '')),
            'assigneeUserId' => $this->parseId((string) ($filters['assigneeUserId'] ?? '')) ?? 0,
            'dateFrom'       => trim((string) ($filters['dateFrom'] ?? '')),
            'dateTo'         => trim((string) ($filters['dateTo'] ?? '')),
        );
    }

    /**
     * 身份标签归一：数组 → 去空白非空字符串（去重保序、限量）；非数组 → 空数组。
     *
     * @param mixed $value
     * @return array<int, string>
     */
    private function normalizeIdentityTags(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value   = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($value)) {
            return array();
        }

        $out = array();
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $text = trim((string) $item);
            if ($text !== '' && !in_array($text, $out, true)) {
                $out[] = $text;
                if (count($out) >= self::MAX_IDENTITY_TAGS) {
                    break;
                }
            }
        }

        return $out;
    }

    /** 文本归一：trim + 限长；空 → null。 */
    private function clampText(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, self::MAX_REMARK);
    }

    /** 字符串归一：trim 后空串 → null（清空可空列）。 */
    private function stringOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }

    /** 真值归一为 1/0（接受 bool / 'true' / 1 / '1' 等）。 */
    private function boolInt(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }

    /**
     * 解析 id 字符串为正整数；空 / 非纯数字 / 非正 → null。
     */
    private function parseId(string $id): ?int
    {
        $trimmed = trim($id);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $value = (int) $trimmed;

        return $value > 0 ? $value : null;
    }

    /**
     * 解析必填 id，非法直接抛 404（用于「按 id 操作既有资源」场景）。
     *
     * @throws BizException
     */
    private function requireId(string $id, string $notFoundMessage): int
    {
        $value = $this->parseId($id);
        if ($value === null) {
            throw new BizException($notFoundMessage, Code::NOT_FOUND);
        }

        return $value;
    }

    /** 当前时间字符串（注入时钟，保测试确定性）。 */
    private function now(): string
    {
        return date('Y-m-d H:i:s', ($this->clock)());
    }
}
