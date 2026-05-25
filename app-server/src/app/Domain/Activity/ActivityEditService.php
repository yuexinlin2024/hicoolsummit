<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 活动编辑服务（US-074 · 编辑活动页 US-077 / 活动报名开关 US-076）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）。覆盖活动 CRUD 的读（editable）/ 写（save）与报名开关（toggle）：
 *  - ownerOptions()    ：负责人候选用户列表（前端 ActivityOwnerOption[]）。
 *  - editableActivity()：可编辑活动回填（前端 EditableActivity）；空 id → 新增空白模板（create 模式），
 *                        非空 id → 归属校验后回填（非负责人抛 403）。
 *  - saveActivity()    ：create（空 id）或 update（非空 id，归属校验）+ 重置负责人；分舞台单选、负责人多选≥1、
 *                        前台人数基数、直播开关/房间号/回放配置（AC#1）。返回 {id}。
 *  - toggleOpen()      ：活动报名开关（signup_enabled），归属校验后写入。返回 {open}。
 *
 * 单语表单输入 → {@see Lang::make} 包装 {zh,en}（en 留空，前端 pickText 回退 zh，同 normalize 标量口径）。
 * 归属鉴权统一经 {@see ActivityManageGuard}（活动负责人 hc_activity_owner，非角色）。
 */
final class ActivityEditService
{
    public function __construct(
        private readonly ActivityRepository $repository,
    ) {
    }

    /**
     * 负责人候选用户列表（前端 ActivityOwnerOption[]）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function ownerOptions(): array
    {
        $options = array();
        foreach ($this->repository->listOwnerCandidates() as $row) {
            $options[] = ActivityMgmtPresenter::ownerOption($row);
        }

        return $options;
    }

    /**
     * 可编辑活动回填（前端 EditableActivity）。
     *
     * @param string $activityId 活动 id（空 → 新增空白模板）
     * @param int    $userId     当前用户 id
     * @return array<string, mixed>
     * @throws BizException 指定 id 但非本人负责（403）
     */
    public function editableActivity(string $activityId, int $userId): array
    {
        $id = ActivityId::parse($activityId);
        if ($id === null) {
            return $this->blankEditable();
        }

        $row      = ActivityManageGuard::requireOwnedActivity($this->repository, $id, $userId);
        $ownerIds = $this->repository->listActivityOwnerIds($id);

        return ActivityMgmtPresenter::editableActivity($row, $ownerIds);
    }

    /**
     * 保存活动（create / update）+ 重置负责人。
     *
     * @param string               $activityId 活动 id（空 → 新增）
     * @param array<string, mixed> $input      前端 ActivityEditInput（单语字段 + ownerIds 数组）
     * @param int                  $userId     当前用户 id
     * @return array{id: string}
     * @throws BizException 未登录（401）/ 负责人为空（422）/ 名称为空（422）/ 编辑非本人负责活动（403）
     */
    public function saveActivity(string $activityId, array $input, int $userId): array
    {
        if ($userId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        $ownerIds = ActivityId::parseList($this->asArray($input['ownerIds'] ?? array()));
        if ($ownerIds === array()) {
            throw new BizException('请至少选择一名活动负责人', Code::BIZ_ERROR);
        }

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw new BizException('请填写活动名称', Code::BIZ_ERROR);
        }

        $attributes = $this->buildAttributes($input, $name);

        $id = ActivityId::parse($activityId);
        if ($id === null) {
            $id = $this->repository->createActivity($attributes);
        } else {
            ActivityManageGuard::requireOwnedActivity($this->repository, $id, $userId);
            $this->repository->updateActivity($id, $attributes);
        }

        $this->repository->setActivityOwners($id, $ownerIds);

        return array('id' => (string) $id);
    }

    /**
     * 活动报名开关（signup_enabled）。
     *
     * @return array{open: bool}
     * @throws BizException 非本人负责活动（403）
     */
    public function toggleOpen(string $activityId, bool $open, int $userId): array
    {
        $id = (int) ActivityId::parse($activityId);
        ActivityManageGuard::requireOwnedActivity($this->repository, $id, $userId);
        $this->repository->setSignupEnabled($id, $open);

        return array('open' => $open);
    }

    /**
     * 前端 ActivityEditInput → hc_activity 列属性（多语言以 {zh,en} 数组传给仓储，由 Model 边界编码 JSON）。
     *
     * 仅写可编辑字段：signup_status / live_status（三层状态独立）与 signup_enabled（报名开关）不在此重置。
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function buildAttributes(array $input, string $name): array
    {
        return array(
            'title'            => Lang::make($name),
            'stage_id'         => ActivityId::parse((string) ($input['stageId'] ?? '')),
            'activity_date'    => trim((string) ($input['date'] ?? '')),
            'start_time'       => trim((string) ($input['startTime'] ?? '')),
            'end_time'         => trim((string) ($input['endTime'] ?? '')),
            'location'         => Lang::make(trim((string) ($input['location'] ?? ''))),
            'capacity'         => max(0, (int) ($input['capacity'] ?? 0)),
            'front_base_count' => max(0, (int) ($input['frontBaseCount'] ?? 0)),
            'intro'            => Lang::make(trim((string) ($input['intro'] ?? ''))),
            'cover_image'      => trim((string) ($input['cover'] ?? '')),
            'can_live'         => $this->boolInt($input['liveEnabled'] ?? false),
            'live_room_id'     => trim((string) ($input['liveRoomId'] ?? '')),
            'replay_enabled'   => $this->boolInt($input['replayEnabled'] ?? false),
            'replay_url'       => trim((string) ($input['replayUrl'] ?? '')),
        );
    }

    /** 新增模式空白回填（前端 create 表单初始态）。 */
    private function blankEditable(): array
    {
        return array(
            'id'             => '',
            'cover'          => '',
            'stageId'        => '',
            'name'           => Lang::make(''),
            'ownerIds'       => array(),
            'date'           => '',
            'startTime'      => '',
            'endTime'        => '',
            'location'       => Lang::make(''),
            'capacity'       => 0,
            'frontBaseCount' => 0,
            'intro'          => Lang::make(''),
            'liveEnabled'    => false,
            'liveRoomId'     => '',
            'replayEnabled'  => false,
            'replayUrl'      => '',
        );
    }

    /** 真值归一为 1/0（接受 bool / 'true' / 1 / '1' 等）。 */
    private function boolInt(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }

    /**
     * 入参归一为数组（前端可能传数组；防御性接受标量包成单元素数组、null → 空数组）。
     *
     * @param mixed $value
     * @return array<int|string, mixed>
     */
    private function asArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return ($value === null || $value === '') ? array() : array($value);
    }
}
