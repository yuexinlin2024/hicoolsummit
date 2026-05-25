<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 嘉宾管理服务（US-074 · 嘉宾列表与编辑页 US-078）
 *
 * 业务规则下沉的纯类。嘉宾 CRUD + 排序，归属当前活动不可转移：
 *  - list()    ：当前活动嘉宾列表（前端 ManagedSpeaker[]，按 sort_weight 升序，仓储已排序）；非负责人 → 空数组（门控态）。
 *  - editable()：可编辑嘉宾回填（前端 ManagedSpeaker）；嘉宾不存在 → 404，非负责人 → 403。
 *  - create()  ：归属指定活动新增（归属校验）；返回 {id}。
 *  - update()  ：编辑嘉宾（经嘉宾 → 所属活动归属校验）；返回 {id}。
 *  - delete()  ：删除嘉宾（归属校验）；返回 {deleted}。
 *  - reorder() ：拖动排序后按 orderedIds 重写 sort_weight（归属校验）；返回 {success}。
 *
 * 单语表单输入 → {@see Lang::make} 包装 {zh,en}；归属鉴权统一经 {@see ActivityManageGuard}（活动负责人，非角色）。
 */
final class SpeakerManageService
{
    public function __construct(
        private readonly ActivityRepository $repository,
    ) {
    }

    /**
     * 当前活动嘉宾列表（前端 ManagedSpeaker[]）；非负责人 / 无负责活动 → 空数组（门控态）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(string $activityId, int $userId): array
    {
        $id = $this->resolveOwnedActivityId($activityId, $userId);
        if ($id === null) {
            return array();
        }

        $speakers = array();
        foreach ($this->repository->listSpeakers($id) as $row) {
            $speakers[] = ActivityMgmtPresenter::managedSpeaker($row);
        }

        return $speakers;
    }

    /**
     * 可编辑嘉宾回填（前端 ManagedSpeaker）。
     *
     * @return array<string, mixed>
     * @throws BizException 嘉宾不存在（404）/ 非负责人（403）
     */
    public function editable(string $speakerId, int $userId): array
    {
        return ActivityMgmtPresenter::managedSpeaker($this->requireOwnedSpeaker($speakerId, $userId));
    }

    /**
     * 新增嘉宾（归属指定活动）。
     *
     * @param array<string, mixed> $input 前端 SpeakerEditInput（单语字段）
     * @return array{id: string}
     * @throws BizException 非负责人（403）/ 姓名为空（422）
     */
    public function create(string $activityId, array $input, int $userId): array
    {
        $id = (int) ActivityId::parse($activityId);
        ActivityManageGuard::requireOwnedActivity($this->repository, $id, $userId);

        $newId = $this->repository->createSpeaker($id, $this->buildAttributes($input));

        return array('id' => (string) $newId);
    }

    /**
     * 编辑嘉宾。
     *
     * @param array<string, mixed> $input 前端 SpeakerEditInput
     * @return array{id: string}
     * @throws BizException 嘉宾不存在（404）/ 非负责人（403）/ 姓名为空（422）
     */
    public function update(string $speakerId, array $input, int $userId): array
    {
        $row = $this->requireOwnedSpeaker($speakerId, $userId);
        $id  = (int) ($row['speaker_id'] ?? 0);

        $this->repository->updateSpeaker($id, $this->buildAttributes($input));

        return array('id' => (string) $id);
    }

    /**
     * 删除嘉宾。
     *
     * @return array{deleted: bool}
     * @throws BizException 嘉宾不存在（404）/ 非负责人（403）
     */
    public function delete(string $speakerId, int $userId): array
    {
        $row = $this->requireOwnedSpeaker($speakerId, $userId);
        $this->repository->deleteSpeaker((int) ($row['speaker_id'] ?? 0));

        return array('deleted' => true);
    }

    /**
     * 拖动排序持久化（按 orderedIds 顺序重写 sort_weight）。
     *
     * @param array<int|string, mixed> $orderedIds 拖动后的完整嘉宾 id 序列
     * @return array{success: bool}
     * @throws BizException 非负责人（403）
     */
    public function reorder(string $activityId, array $orderedIds, int $userId): array
    {
        $id = (int) ActivityId::parse($activityId);
        ActivityManageGuard::requireOwnedActivity($this->repository, $id, $userId);

        $this->repository->reorderSpeakers($id, ActivityId::parseList($orderedIds));

        return array('success' => true);
    }

    /**
     * 嘉宾 → 所属活动归属校验，返回嘉宾行。
     *
     * @return array<string, mixed>
     * @throws BizException 嘉宾不存在（404）/ 非负责人（403）
     */
    private function requireOwnedSpeaker(string $speakerId, int $userId): array
    {
        $id  = ActivityId::parse($speakerId);
        $row = $id !== null ? $this->repository->findSpeaker($id) : null;
        if ($row === null) {
            throw new BizException('嘉宾不存在', Code::NOT_FOUND);
        }

        ActivityManageGuard::requireOwnedActivity($this->repository, (int) ($row['activity_id'] ?? 0), $userId);

        return $row;
    }

    /**
     * 前端 SpeakerEditInput → hc_speaker 列属性。
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws BizException 姓名为空（422）
     */
    private function buildAttributes(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw new BizException('请填写嘉宾姓名', Code::BIZ_ERROR);
        }

        return array(
            'name'        => Lang::make($name),
            'avatar'      => trim((string) ($input['avatar'] ?? '')),
            'company'     => Lang::make(trim((string) ($input['company'] ?? ''))),
            'title'       => Lang::make(trim((string) ($input['title'] ?? ''))),
            'phone'       => trim((string) ($input['phone'] ?? '')),
            'email'       => trim((string) ($input['email'] ?? '')),
            'topic'       => Lang::make(trim((string) ($input['topic'] ?? ''))),
            'bio'         => Lang::make(trim((string) ($input['bio'] ?? ''))),
            'sort_weight' => (int) ($input['sortWeight'] ?? 0),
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
