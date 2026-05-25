<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\Util\AccountFormat;
use App\Domain\User\UserRepository;

/**
 * 交流意向提交服务（chat-detail 表单 US-054 · 商务连接域 US-049）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - 记录【目标对象 / 类型】+【提交人信息】+【留言】+【交流目的】，进后台处理池（process_status=pending）；
 *  - 目标对象当前为联系人 / 嘉宾用户（target_type=user，按 hc_user 校验存在）；展商 / 活动目标由后续 story 扩展；
 *  - 提交人姓名 / 公司 / 邮箱 / 留言为必填（对齐 chat-detail 4 个必填项），邮箱校验格式，字段限长对齐列长度；
 *  - 非聊天、非会话：单向「表单提交—进处理池」，不涉及 IM / 在线 / 已读未读。
 *
 * 鉴权由接口层放行游客（schema submitter_user_id 可空，游客以提交联系方式兜底识别）；登录态提交者
 * 写入 submitter_user_id。返回前端契约 `{success: true}`（见 app/services/social.ts submitIntention）。
 */
final class IntentionService
{
    /** 允许的交流类型（对齐前端 IntentionType）；非法值归一为 other。 */
    private const INTENTION_TYPES = array('cooperation', 'investment', 'media', 'other');

    /** 目标对象类型（本期仅联系人 / 嘉宾用户；展商 / 活动由后续 story 扩展）。 */
    private const TARGET_TYPE_USER = 'user';

    /** 字段长度上限（对齐 hc_intention 列定义，系统边界 fail-fast）。 */
    private const MAX_NAME = 128;
    private const MAX_COMPANY = 255;
    private const MAX_TITLE = 128;
    private const MAX_EMAIL = 255;
    private const MAX_MOBILE = 32;
    private const MAX_MESSAGE = 1000;
    private const MAX_PURPOSE = 512;

    public function __construct(
        private readonly IntentionRepository $intentions,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * 提交交流意向（进后台处理池）。
     *
     * @param int                  $submitterUserId 登录态提交者 user_id（游客为 0 → 写 null）
     * @param array<string, mixed> $params          前端 IntentionParams（targetUserId/type/name/company/title/email/mobile/message/purpose）
     * @return array{success: bool} 前端契约
     * @throws BizException 目标缺失 / 不存在、必填缺失、邮箱格式非法、字段超长（400 / 404）
     */
    public function submit(int $submitterUserId, array $params): array
    {
        $targetUserId = (int) ($params['targetUserId'] ?? 0);
        if ($targetUserId <= 0) {
            throw new BizException('请选择交流对象', Code::BAD_REQUEST);
        }
        if ($this->users->findById($targetUserId) === null) {
            throw new BizException('交流对象不存在', Code::NOT_FOUND);
        }

        $name    = $this->requireText($params['name'] ?? '', '请填写姓名', self::MAX_NAME, '姓名');
        $company = $this->requireText($params['company'] ?? '', '请填写公司', self::MAX_COMPANY, '公司');
        $email   = $this->requireText($params['email'] ?? '', '请填写邮箱', self::MAX_EMAIL, '邮箱');
        if (!AccountFormat::isEmail($email)) {
            throw new BizException('邮箱格式不正确', Code::BAD_REQUEST);
        }
        $message = $this->requireText($params['message'] ?? '', '请填写留言内容', self::MAX_MESSAGE, '留言内容');

        // 可选字段：限长校验，空值写 null。
        $title   = $this->optionalText($params['title'] ?? '', self::MAX_TITLE, '职务');
        $mobile  = $this->optionalText($params['mobile'] ?? '', self::MAX_MOBILE, '手机号');
        $purpose = $this->optionalText($params['purpose'] ?? '', self::MAX_PURPOSE, '交流目的');

        $this->intentions->create(array(
            'target_type'       => self::TARGET_TYPE_USER,
            'target_id'         => $targetUserId,
            'intention_type'    => $this->normalizeType($params['type'] ?? ''),
            'submitter_user_id' => $submitterUserId > 0 ? $submitterUserId : null,
            'submitter_name'    => $name,
            'submitter_company' => $company,
            'submitter_title'   => $title !== '' ? $title : null,
            'submitter_email'   => $email,
            'submitter_mobile'  => $mobile !== '' ? $mobile : null,
            'message'           => $message,
            'purpose'           => $purpose !== '' ? $purpose : null,
            'process_status'    => 'pending',
        ));

        return array('success' => true);
    }

    /**
     * 必填文本：trim 后非空 + 限长。
     *
     * @throws BizException 缺失 / 超长（400）
     */
    private function requireText(mixed $value, string $emptyMsg, int $max, string $label): string
    {
        $text = is_string($value) ? trim($value) : '';
        if ($text === '') {
            throw new BizException($emptyMsg, Code::BAD_REQUEST);
        }
        if (mb_strlen($text) > $max) {
            throw new BizException($label . '超出长度限制', Code::BAD_REQUEST);
        }

        return $text;
    }

    /**
     * 可选文本：trim + 限长（空值返回空串，由调用方落 null）。
     *
     * @throws BizException 超长（400）
     */
    private function optionalText(mixed $value, int $max, string $label): string
    {
        $text = is_string($value) ? trim($value) : '';
        if (mb_strlen($text) > $max) {
            throw new BizException($label . '超出长度限制', Code::BAD_REQUEST);
        }

        return $text;
    }

    /** 归一交流类型：非允许集合（含空）一律归 other。 */
    private function normalizeType(mixed $value): string
    {
        $type = is_string($value) ? trim($value) : '';

        return in_array($type, self::INTENTION_TYPES, true) ? $type : 'other';
    }
}
