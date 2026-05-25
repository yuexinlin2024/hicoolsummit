<?php

declare(strict_types=1);

namespace App\Api;

use App\Common\Auth\Role;
use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\Notice\NotificationService;

use function PhalApi\DI;

/**
 * 通知创建 / 发送接口（写入 · 通知域 · US-101 AC#1）
 *
 * service=App.Notify.create → \App\Api\Notify::create（前端 service：POST /notify/create）
 *
 * 受限接口（后台运营）：登录 + 工作人员角色（Role::STAFF）方可创建发送 —— 未登录由
 * BaseApi::userCheck() 抛 401、角色不足由 PermissionGuard 抛 403（admin RBAC US-082 落地后再细化）。
 * 供 admin 通知推送（US-097）调用：指定 类型/标题/内容/跳转/目标页/发送对象/发送时间/通道，
 * 向每个目标用户写一条站内通知并按通道做站外推送。业务规则（校验 / 多目标写入 / 旁路推送）下沉
 * 纯类 {@see NotificationService}，本接口仅负责传输层（鉴权 / 复杂入参边界解码）。
 *
 * 复杂入参（title/content/related 等 {zh,en} 对象、targetUserIds/channels 数组）经系统边界读取后
 * 归一为数组（数组原样 / JSON 字符串解码 / 非法→空，交由 service 校验），沿用
 * {@see \App\Api\Cooperation\Apply} 「复杂 POST 体边界解码」口径。
 *
 * ⚠️ REST 路径（/notify/create）→ service 映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Notify extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array(
            'create' => array(
                'type'       => array('name' => 'type', 'type' => 'string', 'require' => true),
                'link'       => array('name' => 'link', 'type' => 'string', 'default' => ''),
                'targetPage' => array('name' => 'targetPage', 'type' => 'string', 'default' => ''),
                'tone'       => array('name' => 'tone', 'type' => 'string', 'default' => ''),
                'icon'       => array('name' => 'icon', 'type' => 'string', 'default' => ''),
                'sendAt'     => array('name' => 'sendAt', 'type' => 'string', 'default' => ''),
            ),
        );
    }

    /**
     * 创建并发送通知（仅工作人员 / 后台运营）。
     *
     * @return array<string, mixed> 发送结果（{created, noticeIds, channels, sent, sendAt, delivery}）
     * @throws BizException 类型非法 / 标题或内容为空 / 缺少发送对象（400）；越权（401/403）
     */
    public function create(): array
    {
        $this->access()->requireRole(Role::STAFF);

        return $this->service()->create(array(
            'type'          => (string) $this->type,
            'title'         => $this->readArray('title'),
            'content'       => $this->readArray('content'),
            'targetUserIds' => $this->readArray('targetUserIds'),
            'link'          => (string) $this->link,
            'targetPage'    => (string) $this->targetPage,
            'tone'          => (string) $this->tone,
            'icon'          => (string) $this->icon,
            'actionLabel'   => $this->readArray('actionLabel'),
            'sender'        => $this->readArray('sender'),
            'related'       => $this->readArray('related'),
            'tip'           => $this->readArray('tip'),
            'channels'      => $this->readArray('channels'),
            'sendAt'        => (string) $this->sendAt,
        ));
    }

    /**
     * 读取一个复杂入参并归一为数组：数组原样 / JSON 字符串解码 / 其它（缺失/非法）→ 空数组。
     * 具体非空 / 形态校验交由 {@see NotificationService::create}。
     *
     * @return array<mixed>
     */
    private function readArray(string $key): array
    {
        $raw = DI()->request->get($key, null);

        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        return is_array($raw) ? $raw : array();
    }

    private function service(): NotificationService
    {
        return new NotificationService(DI()->noticeRepository, DI()->notificationPushSender);
    }
}
