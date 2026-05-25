<?php

declare(strict_types=1);

namespace App\Domain\Invite;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\User\UserRepository;
use Closure;

/**
 * 邀请服务（员工关联状态查询 + 邀请生成 · US-044）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - staffRelation()：查询当前账号是否命中【有效】内部员工关联，返回前端 `StaffRelation`
 *    （linked + 命中时的 staffName/department），控制观众邀请入口显隐（AC#1）。
 *  - generate()     ：校验页面类型/语种/跳转页面/备注，生成唯一邀请码并落 hc_invite_record，
 *    返回前端 `InviteResult{link, qrContent}`——二维码内容【即】邀请链接（AC#2）。
 *  - records()      ：查询本人邀请记录（发起时间倒序），经 {@see InvitePresenter} 序列化为前端
 *    `InviteRecord[]`（含归因字段：是否内部员工/姓名/部门/页面类型/语种/跳转页面/被邀请状态/成功时间，US-045）。
 *
 * 鉴权（本人操作，未登录 → 401）由接口层 {@see \App\Common\BaseApi::loginRequired()} 前置保证；
 * 本服务对 userId<=0 仍做防御性校验（generate 抛 401 / staffRelation 视作未关联），保证可独立测试。
 *
 * 邀请链接基址（linkBase）与邀请码生成器（codeGenerator）经构造注入，使链接格式可配置、单测可确定（fromConfig 默认随机）。
 * 返回前端 `StaffRelation` / `InviteResult` 契约（见 app/types/invite.ts、app/services/invite.ts）。
 */
final class InviteService
{
    /** 允许的邀请页面类型（对齐前端 InvitePageType：英文页 / 小程序 / H5）。 */
    private const PAGE_TYPES = array('en_page', 'mp', 'h5');

    /** 允许的被邀请页语种（对齐前端 Lang）。 */
    private const LANGS = array('zh', 'en');

    /** 跳转页面 / 备注的最大字符数（对齐 hc_invite_record.target_page / remark 的 VARCHAR(512)）。 */
    private const MAX_TEXT_LEN = 512;

    /** 默认邀请链接基址（生产经 config app.invite.link_base 注入覆盖）。 */
    public const DEFAULT_LINK_BASE = 'https://hicool.com/invite';

    /** @var Closure(): string 邀请码生成器（默认 64 位随机 hex；注入以保测试确定性）。 */
    private Closure $codeGenerator;

    public function __construct(
        private readonly InviteRepository $invites,
        private readonly UserRepository $users,
        private readonly string $linkBase = self::DEFAULT_LINK_BASE,
        ?Closure $codeGenerator = null,
    ) {
        $this->codeGenerator = $codeGenerator ?? static fn (): string => bin2hex(random_bytes(8));
    }

    /**
     * 查询当前账号的内部员工关联状态（控制观众邀请入口显隐）。
     *
     * @param int $userId 当前登录用户 id
     * @return array{linked: bool, staffName?: string, department?: string} 前端 StaffRelation 契约
     */
    public function staffRelation(int $userId): array
    {
        $relation = $this->findRelation($userId);
        if ($relation === null) {
            return array('linked' => false);
        }

        $result = array('linked' => true);

        $name = trim((string) ($relation['staff_name'] ?? ''));
        if ($name !== '') {
            $result['staffName'] = $name;
        }

        $department = trim((string) ($relation['department'] ?? ''));
        if ($department !== '') {
            $result['department'] = $department;
        }

        return $result;
    }

    /**
     * 生成邀请链接 + 二维码内容（二维码内容 = 邀请链接）。
     *
     * @param int                  $userId 邀请人（当前登录用户）id
     * @param array<string, mixed> $params 前端 InviteParams（pageType/lang/targetPage/remark）
     * @return array{link: string, qrContent: string} 前端 InviteResult 契约
     * @throws BizException 未登录（401）、页面类型 / 语种非法、跳转页面缺失、字段超长（400）
     */
    public function generate(int $userId, array $params): array
    {
        if ($userId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        $pageType   = $this->requirePageType($params['pageType'] ?? '');
        $lang       = $this->normalizeLang($params['lang'] ?? '');
        $targetPage = $this->requireTargetPage($params['targetPage'] ?? '');
        $remark     = $this->normalizeRemark($params['remark'] ?? '');

        // 邀请人是否命中有效内部员工关联 → 归因快照（is_internal_staff + 姓名 / 部门）。
        $relation        = $this->findRelation($userId);
        $isInternalStaff = $relation !== null;

        $code = $this->generateCode();

        $this->invites->createInviteRecord(array(
            'invite_code'       => $code,
            'inviter_user_id'   => $userId,
            'is_internal_staff' => $isInternalStaff ? 1 : 0,
            'staff_name'        => $isInternalStaff ? $this->nullableText($relation['staff_name'] ?? null) : null,
            'staff_department'  => $isInternalStaff ? $this->nullableText($relation['department'] ?? null) : null,
            'page_type'         => $pageType,
            'lang'              => $lang,
            'target_page'       => $targetPage,
            'visit_status'      => 'not_visited',
            'remark'            => $remark !== '' ? $remark : null,
        ));

        $link = $this->buildLink($code, $pageType, $lang, $targetPage);

        return array('link' => $link, 'qrContent' => $link);
    }

    /**
     * 我的邀请记录（归因字段：是否内部员工 / 姓名 / 部门 / 页面类型 / 语种 / 跳转页面 / 被邀请状态 / 成功时间）。
     *
     * 按邀请人（当前登录用户）查 hc_invite_record，发起时间倒序，序列化为前端 `InviteRecord[]`。
     * 鉴权（未登录 → 401）由接口层 {@see \App\Common\BaseApi::loginRequired()} 前置保证；
     * userId<=0（游客）防御性返回空列表（与 staffRelation 的非抛出读路径同口径，保证可独立测试）。
     *
     * @param int $userId 当前登录用户 id
     * @return array<int, array<string, mixed>> 前端 InviteRecord[]
     */
    public function records(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        return InvitePresenter::toApiList($this->invites->listInviteRecords($userId));
    }

    /**
     * 取当前用户的有效内部员工关联：先按 user_id（已回写），无则按 mobile（过渡键）。
     *
     * @return array<string, mixed>|null
     */
    private function findRelation(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $user   = $this->users->findById($userId);
        $mobile = $user !== null ? trim((string) ($user['mobile'] ?? '')) : '';

        return $this->invites->findActiveStaffRelation($userId, $mobile !== '' ? $mobile : null);
    }

    /**
     * 校验页面类型（必填且在允许集合内）。
     *
     * @throws BizException 非法（400）
     */
    private function requirePageType(mixed $value): string
    {
        $pageType = is_string($value) ? trim($value) : '';
        if (!in_array($pageType, self::PAGE_TYPES, true)) {
            throw new BizException('页面类型不正确', Code::BAD_REQUEST);
        }

        return $pageType;
    }

    /**
     * 归一语种：缺省回退 zh；提供但非法 → 400（与 i18n 默认语口径一致）。
     *
     * @throws BizException 非法（400）
     */
    private function normalizeLang(mixed $value): string
    {
        $lang = is_string($value) ? trim($value) : '';
        if ($lang === '') {
            return 'zh';
        }
        if (!in_array($lang, self::LANGS, true)) {
            throw new BizException('语种不正确', Code::BAD_REQUEST);
        }

        return $lang;
    }

    /**
     * 校验跳转页面（必填，限长）。
     *
     * @throws BizException 缺失 / 超长（400）
     */
    private function requireTargetPage(mixed $value): string
    {
        $targetPage = is_string($value) ? trim($value) : '';
        if ($targetPage === '') {
            throw new BizException('跳转页面不能为空', Code::BAD_REQUEST);
        }
        if (mb_strlen($targetPage) > self::MAX_TEXT_LEN) {
            throw new BizException('跳转页面超出长度限制', Code::BAD_REQUEST);
        }

        return $targetPage;
    }

    /**
     * 归一备注（可空，限长）。
     *
     * @throws BizException 超长（400）
     */
    private function normalizeRemark(mixed $value): string
    {
        $remark = is_string($value) ? trim($value) : '';
        if (mb_strlen($remark) > self::MAX_TEXT_LEN) {
            throw new BizException('备注超出长度限制', Code::BAD_REQUEST);
        }

        return $remark;
    }

    /** 生成非空邀请码（生成器返回空时兜底随机，保证 invite_code 不为空）。 */
    private function generateCode(): string
    {
        $code = trim((string) ($this->codeGenerator)());

        return $code !== '' ? $code : bin2hex(random_bytes(8));
    }

    /** 把可能为空的快照文本归一为 string|null（空串视作无值）。 */
    private function nullableText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text !== '' ? $text : null;
    }

    /** 构造邀请链接（二维码内容即此链接）：基址 + 邀请码 + 页面类型 + 语种 + 跳转页面。 */
    private function buildLink(string $code, string $pageType, string $lang, string $targetPage): string
    {
        $query = http_build_query(array(
            'code' => $code,
            'p'    => $pageType,
            'lang' => $lang,
            'to'   => $targetPage,
        ));

        return $this->linkBase . '?' . $query;
    }
}
