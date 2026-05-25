<?php

declare(strict_types=1);

namespace App\Domain\Cooperation;

use App\Common\Code;
use App\Common\Exception\BizException;

/**
 * 合作域服务（入口配置只读 + 四类申请统一提交 · US-064）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - {@see entries()}：读取合作入口页 4 入口配置（显隐/排序由仓储过滤），序列化为前端 CooperationEntry[]
 *    供 US-065 cooperation.html 渲染（AC#4）。
 *  - {@see submit()}：合作页四类申请（成为展商/项目路演/新产品/赞助商）统一提交——校验 application_type、
 *    把差异化表单字段整体落 content_payload（AC#1），从 payload 提取常用联系字段冗余存（便于后台筛选），
 *    新记录审核状态为 pending（字典：待处理/跟进中/已通过/未通过/已关闭，AC#2）；同一用户可多次提交（AC#3）。
 *
 * 鉴权由接口层放行游客（schema submitter_user_id 可空，游客以提交联系方式兜底识别，同交流意向口径）；
 * 登录态提交者写入 submitter_user_id。返回前端契约 `{success, message}`（见 app/services/cooperation.ts
 * submitCooperation → CooperationSubmitResult），并附提交记录摘要（applicationType/status，AC#2 超集）。
 */
final class CooperationService
{
    /** 合法申请类型（对齐前端 ApplicationType + hc_cooperation_application.application_type）。 */
    private const APPLICATION_TYPES = array('become_exhibitor', 'roadshow', 'product', 'sponsor');

    /** 新提交记录的初始审核/跟进状态（字典：pending/following/approved/rejected/closed，AC#2）。 */
    private const STATUS_PENDING = 'pending';

    /** content_payload 字段数上限（防滥用；四类表单字段均远小于此）。 */
    private const MAX_PAYLOAD_FIELDS = 50;

    /** 联系字段提取的候选 payload 键（前端四表单统一用 name/phone/email/company）。 */
    private const CONTACT_NAME_KEYS = array('name', 'contactName', 'contact_name');
    private const CONTACT_MOBILE_KEYS = array('phone', 'mobile', 'contactMobile', 'contact_mobile');
    private const CONTACT_EMAIL_KEYS = array('email', 'contactEmail', 'contact_email');
    private const CONTACT_COMPANY_KEYS = array('company', 'companyName', 'company_name', 'organization', 'org');

    /** 冗余联系字段长度上限（对齐 hc_cooperation_application 列定义）。 */
    private const MAX_CONTACT_NAME = 128;
    private const MAX_CONTACT_MOBILE = 32;
    private const MAX_CONTACT_EMAIL = 255;
    private const MAX_CONTACT_COMPANY = 255;

    public function __construct(
        private readonly CooperationRepository $cooperation,
    ) {
    }

    /**
     * 读取合作入口页配置（4 入口，可见 + 已排序）。
     *
     * @return array<int, array<string, mixed>> 前端 CooperationEntry[]
     */
    public function entries(): array
    {
        $entries = array();
        foreach ($this->cooperation->listVisibleEntries() as $row) {
            if (is_array($row)) {
                $entries[] = CooperationEntryPresenter::toApi($row);
            }
        }

        return $entries;
    }

    /**
     * 统一合作申请提交（进后台处理池）。
     *
     * @param int                  $submitterUserId 登录态提交者 user_id（游客为 0 → 写 null）
     * @param string               $applicationType 申请类型（become_exhibitor/roadshow/product/sponsor）
     * @param array<string, mixed> $contentPayload  差异化表单字段（按类型不同，整体落 content_payload）
     * @return array{success: bool, message: array{zh: string, en: string}, application: array{applicationType: string, status: string}}
     * @throws BizException 申请类型非法 / 申请内容为空（400）
     */
    public function submit(int $submitterUserId, string $applicationType, array $contentPayload): array
    {
        $type = trim($applicationType);
        if (!in_array($type, self::APPLICATION_TYPES, true)) {
            throw new BizException('不支持的申请类型', Code::BAD_REQUEST);
        }

        if ($contentPayload === array()) {
            throw new BizException('请填写申请信息', Code::BAD_REQUEST);
        }
        if (count($contentPayload) > self::MAX_PAYLOAD_FIELDS) {
            throw new BizException('申请内容字段过多', Code::BAD_REQUEST);
        }

        $this->cooperation->createApplication(array(
            'application_type'  => $type,
            'content_payload'   => $contentPayload,
            'submitter_user_id' => $submitterUserId > 0 ? $submitterUserId : null,
            'contact_name'      => $this->extractContact($contentPayload, self::CONTACT_NAME_KEYS, self::MAX_CONTACT_NAME),
            'contact_mobile'    => $this->extractContact($contentPayload, self::CONTACT_MOBILE_KEYS, self::MAX_CONTACT_MOBILE),
            'contact_email'     => $this->extractContact($contentPayload, self::CONTACT_EMAIL_KEYS, self::MAX_CONTACT_EMAIL),
            'contact_company'   => $this->extractContact($contentPayload, self::CONTACT_COMPANY_KEYS, self::MAX_CONTACT_COMPANY),
            'audit_status'      => self::STATUS_PENDING,
        ));

        return array(
            'success'     => true,
            'message'     => array('zh' => '提交成功，我们会尽快与您联系。', 'en' => 'Submitted, we will contact you soon.'),
            'application' => array(
                'applicationType' => $type,
                'status'          => self::STATUS_PENDING,
            ),
        );
    }

    /**
     * 从 payload 按候选键提取首个非空标量联系字段（trim + 限长，便于后台列表筛选）；无则 null。
     *
     * @param array<string, mixed> $payload
     * @param array<int, string>   $keys
     */
    private function extractContact(array $payload, array $keys, int $max): ?string
    {
        foreach ($keys as $key) {
            if (isset($payload[$key]) && is_scalar($payload[$key])) {
                $value = trim((string) $payload[$key]);
                if ($value !== '') {
                    return mb_substr($value, 0, $max);
                }
            }
        }

        return null;
    }
}
