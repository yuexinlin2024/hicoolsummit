<?php

declare(strict_types=1);

namespace App\Api\Invite;

use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\Invite\InviteService;

use function PhalApi\DI;

/**
 * 邀请接口（内部员工关联状态 + 邀请生成 · 邀请域 · US-044）
 *
 * service=App.Invite_Invite.staffRelation → \App\Api\Invite\Invite::staffRelation（前端 service：GET  /invite/staff-relation）
 * service=App.Invite_Invite.generate      → \App\Api\Invite\Invite::generate     （前端 service：POST /invite/generate）
 * service=App.Invite_Invite.records       → \App\Api\Invite\Invite::records      （前端 service：GET  /invite/records · US-045）
 *
 * 受限接口（loginRequired()=true）：本人操作，未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 * 任意已登录账号均可发起邀请（邀请生成无额外角色门槛）；员工关联仅控制观众邀请入口的【显隐】，非鉴权门槛。
 * 业务规则下沉纯类 {@see InviteService}（关联查询 / 校验 / 邀请码生成 / 落库 / 链接拼装），本接口仅负责传输层。
 * 返回前端 `StaffRelation` / `InviteResult` 契约（camelCase；二维码内容 = 邀请链接）。
 *
 * ⚠️ REST 路径（/invite/staff-relation、/invite/generate）→ service 的映射由部署层（Nginx 重写）承载，
 *    不在本 story 收口范围。
 */
class Invite extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'generate' => array(
                'pageType'   => array('name' => 'pageType', 'type' => 'string', 'default' => ''),
                'lang'       => array('name' => 'lang', 'type' => 'string', 'default' => ''),
                'targetPage' => array('name' => 'targetPage', 'type' => 'string', 'default' => ''),
                'remark'     => array('name' => 'remark', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 查询当前账号的内部员工关联状态（控制观众邀请入口显隐）。
     *
     * @return array{linked: bool, staffName?: string, department?: string} 前端 StaffRelation
     */
    public function staffRelation(): array
    {
        return $this->service()->staffRelation($this->currentUserId());
    }

    /**
     * 生成邀请链接 + 二维码内容（二维码内容 = 邀请链接）。
     *
     * @return array{link: string, qrContent: string} 前端 InviteResult
     * @throws BizException 页面类型 / 语种非法、跳转页面缺失、字段超长（400）
     */
    public function generate(): array
    {
        return $this->service()->generate($this->currentUserId(), array(
            'pageType'   => (string) $this->pageType,
            'lang'       => (string) $this->lang,
            'targetPage' => (string) $this->targetPage,
            'remark'     => (string) $this->remark,
        ));
    }

    /**
     * 我的邀请记录（归因字段：是否内部员工/姓名/部门/页面类型/语种/跳转页面/被邀请状态/成功时间）。
     *
     * 无入参（按当前登录用户聚合）；故 getRules 无需为本动作声明规则。
     *
     * @return array<int, array<string, mixed>> 前端 InviteRecord[]
     */
    public function records(): array
    {
        return $this->service()->records($this->currentUserId());
    }

    private function service(): InviteService
    {
        $linkBase = (string) DI()->config->get('app.invite.link_base', InviteService::DEFAULT_LINK_BASE);
        if ($linkBase === '') {
            $linkBase = InviteService::DEFAULT_LINK_BASE;
        }

        return new InviteService(DI()->inviteRepository, DI()->userRepository, $linkBase);
    }
}
