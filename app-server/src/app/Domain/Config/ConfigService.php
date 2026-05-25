<?php

declare(strict_types=1);

namespace App\Domain\Config;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 配置服务（后台分舞台 / 议程分类 CRUD · US-105 / admin US-086）
 *
 * 业务规则下沉的纯类（与存储解耦经 {@see ConfigRepository}，便于以内存替身单测）。覆盖：
 *  - listStages() / listAgendaCategories()：全量列表（含停用），序列化为前端管理契约（{@see ConfigPresenter}）。
 *  - saveStage() / saveAgendaCategory()    ：create（空 id）或 update（非空 id，存在性校验）；
 *    名称含 {zh,en}（zh 必填）、排序、启用、备注（仅分舞台）。返回 {id}。
 *  - toggleStage() / toggleAgendaCategory() ：启停开关（enabled），存在性校验后写入。返回 {enabled}。
 *  - deleteStage() / deleteAgendaCategory() ：删除前【引用校验】——分舞台被活动引用 / 议程分类被议程引用则拒删（422）。
 *
 * 多语言入参以 {zh,en} 传给仓储、由 Model 边界编码 JSON（同活动域 {@see \App\Domain\Activity\ActivityEditService} 口径）。
 * 写操作的【后台运营 / 管理者角色鉴权】是接口层关注点（{@see \App\Api\Admin\Config} 经 AdminAccessGuard 校验），
 * 本服务只承载校验 / 落库的业务规则，保持纯类可测。错误一律 {@see BizException} 携明确错误码
 * （名称为空 422 / 资源不存在 404 / 被引用不可删除 422），由 PhalApi::response() 自动捕获。
 */
final class ConfigService
{
    public function __construct(
        private readonly ConfigRepository $repository,
    ) {
    }

    // ───────────────────────── 分舞台 ─────────────────────────

    /**
     * 全部分舞台（含停用，已序列化为前端管理契约）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listStages(): array
    {
        $list = array();
        foreach ($this->repository->listStages() as $row) {
            $list[] = ConfigPresenter::stage($row);
        }

        return $list;
    }

    /**
     * 保存分舞台（create / update）。
     *
     * @param string               $stageId 分舞台 id（空 → 新增）
     * @param array<string, mixed> $input   {nameZh, nameEn, sortOrder, enabled, remark}
     * @return array{id: string}
     * @throws BizException 名称（zh）为空（422）/ 指定 id 不存在（404）
     */
    public function saveStage(string $stageId, array $input): array
    {
        $nameZh = trim((string) ($input['nameZh'] ?? ''));
        if ($nameZh === '') {
            throw new BizException('请填写分舞台名称', Code::BIZ_ERROR);
        }

        $attributes = array(
            'name'       => Lang::make($nameZh, trim((string) ($input['nameEn'] ?? ''))),
            'sort_order' => (int) ($input['sortOrder'] ?? 0),
            'enabled'    => $this->boolInt($input['enabled'] ?? true),
            'remark'     => trim((string) ($input['remark'] ?? '')),
        );

        $id = $this->parseId($stageId);
        if ($id === null) {
            $id = $this->repository->createStage($attributes);
        } else {
            $this->requireStage($id);
            $this->repository->updateStage($id, $attributes);
        }

        return array('id' => (string) $id);
    }

    /**
     * 分舞台启停。
     *
     * @return array{enabled: bool}
     * @throws BizException 分舞台不存在（404）
     */
    public function toggleStage(string $stageId, bool $enabled): array
    {
        $id = $this->parseId($stageId);
        if ($id === null) {
            $this->denyMissingStage();
        }
        $this->requireStage($id);
        $this->repository->updateStage($id, array('enabled' => $enabled ? 1 : 0));

        return array('enabled' => $enabled);
    }

    /**
     * 删除分舞台（删除前校验是否被活动引用）。
     *
     * @return array{deleted: true}
     * @throws BizException 分舞台不存在（404）/ 已被活动引用（422）
     */
    public function deleteStage(string $stageId): array
    {
        $id = $this->parseId($stageId);
        if ($id === null) {
            $this->denyMissingStage();
        }
        $this->requireStage($id);

        if ($this->repository->countActivitiesByStage($id) > 0) {
            throw new BizException('该分舞台已被活动引用，不可删除', Code::BIZ_ERROR);
        }
        $this->repository->deleteStage($id);

        return array('deleted' => true);
    }

    // ───────────────────────── 议程分类 ─────────────────────────

    /**
     * 全部议程分类（含停用，已序列化为前端管理契约）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listAgendaCategories(): array
    {
        $list = array();
        foreach ($this->repository->listAgendaCategories() as $row) {
            $list[] = ConfigPresenter::agendaCategory($row);
        }

        return $list;
    }

    /**
     * 保存议程分类（create / update）。
     *
     * @param string               $categoryId 议程分类 id（空 → 新增）
     * @param array<string, mixed> $input      {nameZh, nameEn, sortOrder, enabled}
     * @return array{id: string}
     * @throws BizException 名称（zh）为空（422）/ 指定 id 不存在（404）
     */
    public function saveAgendaCategory(string $categoryId, array $input): array
    {
        $nameZh = trim((string) ($input['nameZh'] ?? ''));
        if ($nameZh === '') {
            throw new BizException('请填写议程分类名称', Code::BIZ_ERROR);
        }

        $attributes = array(
            'name'       => Lang::make($nameZh, trim((string) ($input['nameEn'] ?? ''))),
            'sort_order' => (int) ($input['sortOrder'] ?? 0),
            'enabled'    => $this->boolInt($input['enabled'] ?? true),
        );

        $id = $this->parseId($categoryId);
        if ($id === null) {
            $id = $this->repository->createAgendaCategory($attributes);
        } else {
            $this->requireAgendaCategory($id);
            $this->repository->updateAgendaCategory($id, $attributes);
        }

        return array('id' => (string) $id);
    }

    /**
     * 议程分类启停。
     *
     * @return array{enabled: bool}
     * @throws BizException 议程分类不存在（404）
     */
    public function toggleAgendaCategory(string $categoryId, bool $enabled): array
    {
        $id = $this->parseId($categoryId);
        if ($id === null) {
            $this->denyMissingCategory();
        }
        $this->requireAgendaCategory($id);
        $this->repository->updateAgendaCategory($id, array('enabled' => $enabled ? 1 : 0));

        return array('enabled' => $enabled);
    }

    /**
     * 删除议程分类（删除前校验是否被议程引用）。
     *
     * @return array{deleted: true}
     * @throws BizException 议程分类不存在（404）/ 已被议程引用（422）
     */
    public function deleteAgendaCategory(string $categoryId): array
    {
        $id = $this->parseId($categoryId);
        if ($id === null) {
            $this->denyMissingCategory();
        }
        $this->requireAgendaCategory($id);

        if ($this->repository->countAgendasByCategory($id) > 0) {
            throw new BizException('该议程分类已被议程引用，不可删除', Code::BIZ_ERROR);
        }
        $this->repository->deleteAgendaCategory($id);

        return array('deleted' => true);
    }

    // ───────────────────────── 内部工具 ─────────────────────────

    /**
     * 校验分舞台存在，不存在抛 404。
     *
     * @throws BizException
     */
    private function requireStage(int $stageId): void
    {
        if ($this->repository->findStage($stageId) === null) {
            $this->denyMissingStage();
        }
    }

    /**
     * 校验议程分类存在，不存在抛 404。
     *
     * @throws BizException
     */
    private function requireAgendaCategory(int $categoryId): void
    {
        if ($this->repository->findAgendaCategory($categoryId) === null) {
            $this->denyMissingCategory();
        }
    }

    /**
     * @throws BizException 分舞台不存在（404）
     */
    private function denyMissingStage(): never
    {
        throw new BizException('分舞台不存在', Code::NOT_FOUND);
    }

    /**
     * @throws BizException 议程分类不存在（404）
     */
    private function denyMissingCategory(): never
    {
        throw new BizException('议程分类不存在', Code::NOT_FOUND);
    }

    /**
     * 解析 id 字符串为正整数；空 / 非纯数字 / 非正 → null（新增模式 / 非法）。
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

    /** 真值归一为 1/0（接受 bool / 'true' / 1 / '1' 等）。 */
    private function boolInt(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }
}
