<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Ticket\TicketRepository;

/**
 * 活动报名提交服务（US-032）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）。落地报名链路核心规则（§3.3 / US-033/036）：
 *  - 报名前【校验购票状态】：未购票 → 返回需购票标识（needPurchase=true，正常业务结果非异常，前端据此跳购票页）；
 *  - 已购票 → 完成报名（幂等 upsert，status=1）并【加入我的日程】（我的日程派生自有效报名记录 + 活动 live_status）。
 *
 * 活动不存在 / 已关闭（signup_enabled=0，观众不可见不可报名）→ 抛 404（与 {@see ActivityDetailService} 同口径）。
 * 返回前端 `SignupResult` 契约：{success, needPurchase, message:{zh,en}}（message 文案与前端 mock 对齐）。
 */
final class SignupService
{
    /** 未购票提示文案（与前端 submitSignupMock 一致）。 */
    private const MSG_NEED_PURCHASE = array(
        'zh' => '请先购票后再报名该活动',
        'en' => 'Please purchase a ticket before signing up.',
    );

    /** 报名成功提示文案（与前端 submitSignupMock 一致）。 */
    private const MSG_SUCCESS = array(
        'zh' => '报名成功！已加入到您的日程',
        'en' => 'Signed up! Added to your schedule.',
    );

    /** 报名表单入参键 → hc_activity_signup 列名映射（单语，缺省回退账号资料由展示层决定）。 */
    private const FORM_FIELD_COLUMNS = array(
        'name'     => 'name',
        'phone'    => 'phone',
        'identity' => 'identity_tag',
        'company'  => 'company',
        'title'    => 'title',
        'email'    => 'email',
    );

    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly TicketRepository $ticketRepository,
    ) {
    }

    /**
     * 报名提交（前端 SignupResult）。
     *
     * @param string               $activityId 活动 id（前端传入字符串 id）
     * @param int                  $userId     当前用户 id（受限接口已保证 >0；游客防御性 401）
     * @param array<string, mixed> $form       报名表单字段（SignupParams：name/phone/identity/company/title/email，均可选）
     * @return array{success: bool, needPurchase: bool, message: array{zh: string, en: string}}
     * @throws BizException 未登录（401）、活动不存在 / 已关闭（404）
     */
    public function submit(string $activityId, int $userId, array $form): array
    {
        if ($userId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        $id = $this->normalizeActivityId($activityId);
        if ($id === null) {
            throw new BizException('活动不存在', Code::NOT_FOUND);
        }
        if ($this->activityRepository->findVisibleActivity($id) === null) {
            throw new BizException('活动不存在', Code::NOT_FOUND);
        }

        // 购票校验：未购票返回需购票标识（前端据此跳购票页），不写报名。
        if (!$this->ticketRepository->hasBoundTicket($userId)) {
            return array(
                'success'      => false,
                'needPurchase' => true,
                'message'      => self::MSG_NEED_PURCHASE,
            );
        }

        // 已购票：报名（幂等）并加入我的日程。
        $this->activityRepository->upsertSignup($id, $userId, $this->sanitizeForm($form));

        return array(
            'success'      => true,
            'needPurchase' => false,
            'message'      => self::MSG_SUCCESS,
        );
    }

    /**
     * 清洗报名表单：仅纳入【实际提供且非空】的字段，按列名映射（缺省项不入库，缺省回退账号资料）。
     *
     * @param array<string, mixed> $form
     * @return array<string, string>
     */
    private function sanitizeForm(array $form): array
    {
        $sanitized = array();
        foreach (self::FORM_FIELD_COLUMNS as $inputKey => $column) {
            if (!array_key_exists($inputKey, $form) || $form[$inputKey] === null) {
                continue;
            }
            $value = trim((string) $form[$inputKey]);
            if ($value !== '') {
                $sanitized[$column] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * 活动 id 归一：非正整数 / 非数字 → null（视作不存在 → 404，与 {@see ActivityDetailService} 同规则）。
     */
    private function normalizeActivityId(string $activityId): ?int
    {
        $trimmed = trim($activityId);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $value = (int) $trimmed;

        return $value > 0 ? $value : null;
    }
}
