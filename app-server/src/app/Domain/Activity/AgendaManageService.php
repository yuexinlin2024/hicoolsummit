<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 议程管理服务（US-074 · 议程列表与编辑页 US-079）
 *
 * 业务规则下沉的纯类。议程 CRUD（分类库中单选、关联嘉宾多选），归属当前活动不可转移：
 *  - list()    ：当前活动议程列表（前端 ManagedAgenda[]，按 start_time 升序，仓储已排序）；非负责人 → 空数组（门控态）。
 *  - editable()：可编辑议程回填（前端 ManagedAgenda）；议程不存在 → 404，非负责人 → 403。
 *  - create()  ：归属指定活动新增（归属校验）；返回 {id}。
 *  - update()  ：编辑议程（经议程 → 所属活动归属校验）；返回 {id}。
 *  - delete()  ：删除议程（归属校验）；返回 {deleted}。
 *
 * 单语表单输入 → {@see Lang::make} 包装 {zh,en}；speaker_ids 关联嘉宾以 int 数组传仓储；
 * 归属鉴权统一经 {@see ActivityManageGuard}（活动负责人，非角色）。议程无拖动排序（恒按 start_time，区别嘉宾）。
 */
final class AgendaManageService
{
    public function __construct(
        private readonly ActivityRepository $repository,
    ) {
    }

    /**
     * 当前活动议程列表（前端 ManagedAgenda[]）；非负责人 / 无负责活动 → 空数组（门控态）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(string $activityId, int $userId): array
    {
        $id = $this->resolveOwnedActivityId($activityId, $userId);
        if ($id === null) {
            return array();
        }

        $agendas = array();
        foreach ($this->repository->listAgendas($id) as $row) {
            $agendas[] = ActivityMgmtPresenter::managedAgenda($row);
        }

        return $agendas;
    }

    /**
     * 可编辑议程回填（前端 ManagedAgenda）。
     *
     * @return array<string, mixed>
     * @throws BizException 议程不存在（404）/ 非负责人（403）
     */
    public function editable(string $agendaId, int $userId): array
    {
        return ActivityMgmtPresenter::managedAgenda($this->requireOwnedAgenda($agendaId, $userId));
    }

    /**
     * 新增议程（归属指定活动）。
     *
     * @param array<string, mixed> $input 前端 AgendaEditInput
     * @return array{id: string}
     * @throws BizException 非负责人（403）/ 标题为空（422）
     */
    public function create(string $activityId, array $input, int $userId): array
    {
        $id = (int) ActivityId::parse($activityId);
        ActivityManageGuard::requireOwnedActivity($this->repository, $id, $userId);

        $newId = $this->repository->createAgenda($id, $this->buildAttributes($input));

        return array('id' => (string) $newId);
    }

    /**
     * 编辑议程。
     *
     * @param array<string, mixed> $input 前端 AgendaEditInput
     * @return array{id: string}
     * @throws BizException 议程不存在（404）/ 非负责人（403）/ 标题为空（422）
     */
    public function update(string $agendaId, array $input, int $userId): array
    {
        $row = $this->requireOwnedAgenda($agendaId, $userId);
        $id  = (int) ($row['agenda_id'] ?? 0);

        $this->repository->updateAgenda($id, $this->buildAttributes($input));

        return array('id' => (string) $id);
    }

    /**
     * 删除议程。
     *
     * @return array{deleted: bool}
     * @throws BizException 议程不存在（404）/ 非负责人（403）
     */
    public function delete(string $agendaId, int $userId): array
    {
        $row = $this->requireOwnedAgenda($agendaId, $userId);
        $this->repository->deleteAgenda((int) ($row['agenda_id'] ?? 0));

        return array('deleted' => true);
    }

    /**
     * 议程 → 所属活动归属校验，返回议程行。
     *
     * @return array<string, mixed>
     * @throws BizException 议程不存在（404）/ 非负责人（403）
     */
    private function requireOwnedAgenda(string $agendaId, int $userId): array
    {
        $id  = ActivityId::parse($agendaId);
        $row = $id !== null ? $this->repository->findAgenda($id) : null;
        if ($row === null) {
            throw new BizException('议程不存在', Code::NOT_FOUND);
        }

        ActivityManageGuard::requireOwnedActivity($this->repository, (int) ($row['activity_id'] ?? 0), $userId);

        return $row;
    }

    /**
     * 前端 AgendaEditInput → hc_agenda 列属性（category_id 库中单选、speaker_ids 关联嘉宾多选）。
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws BizException 标题为空（422）
     */
    private function buildAttributes(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            throw new BizException('请填写议程标题', Code::BIZ_ERROR);
        }

        $speakerIds = is_array($input['speakerIds'] ?? null) ? $input['speakerIds'] : array();

        return array(
            'category_id' => ActivityId::parse((string) ($input['categoryId'] ?? '')),
            'title'       => Lang::make($title),
            'start_time'  => trim((string) ($input['startTime'] ?? '')),
            'end_time'    => trim((string) ($input['endTime'] ?? '')),
            'speaker_ids' => ActivityId::parseList($speakerIds),
            'description' => Lang::make(trim((string) ($input['description'] ?? ''))),
            'bp_url'      => trim((string) ($input['bpUrl'] ?? '')),
        );
    }

    /**
     * 归一并校验受管活动 id（空 → 取本人负责首个活动）；非负责人 / 无负责活动 → null（门控态）。
     */
    private function resolveOwnedActivityId(string $activityId, int $userId): ?int
    {
        if ($userId <= 0) {
            return null;
        }

        $id = ActivityId::parse($activityId);
        if ($id === null) {
            $id = $this->repository->firstOwnedActivityId($userId);
            if ($id === null) {
                return null;
            }
        }

        return $this->repository->findOwnedActivity($id, $userId) !== null ? $id : null;
    }
}
