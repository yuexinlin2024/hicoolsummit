<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Cooperation\CooperationAdminRepository;

use function PhalApi\DI;

/**
 * 合作域【后台运营】数据访问（NotORM / MySQL · US-108）
 *
 * {@see CooperationAdminRepository} 的生产实现（与 C 端读写仓储 {@see CooperationModel} 读 / 写同一批表、
 * 职责不同，各自独立 Model + DI 闭包，互不耦合，沿用 US-106 TicketAdminModel vs TicketModel 拆法）：
 *  - `DI()->notorm->cooperation_application`     ：处理池【全量 + 筛选】读、审核 / 分配 / 跟进 / 联系写；
 *  - `DI()->notorm->cooperation_follow_log`      ：跟进记录 / 操作日志时间线读写；
 *  - `DI()->notorm->cooperation_entry_config`    ：入口配置【全量】读 + 按 entry_key upsert 写。
 *
 * 在边界完成 JSON 列（申请 content_payload、入口 title/subtitle/help_text）编解码，使业务 / 展示层始终拿
 * PHP 数组（同 CooperationModel / TicketAdminModel 口径）。NotORM 连接为延时加载（bootstrap 闭包），
 * 未访问数据库不连接；本类不在构造期触碰 DB。DB 行为不写单元测试（靠 php -l + 运行时 smoke）。
 */
final class CooperationAdminModel implements CooperationAdminRepository
{
    /** 申请的 JSON 列（边界编解码）。 */
    private const APPLICATION_JSON_COLUMNS = array('content_payload');

    /** 入口配置的 JSON 列（边界编解码）。 */
    private const ENTRY_JSON_COLUMNS = array('title', 'subtitle', 'help_text');

    // ───────────────────────── 申请处理池 ─────────────────────────

    public function listApplications(array $filters): array
    {
        $result = DI()->notorm->cooperation_application;

        $type = trim((string) ($filters['applicationType'] ?? ''));
        if ($type !== '') {
            $result = $result->where('application_type', $type);
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $result = $result->where('audit_status', $status);
        }
        $assignee = (int) ($filters['assigneeUserId'] ?? 0);
        if ($assignee > 0) {
            $result = $result->where('assignee_user_id', $assignee);
        }
        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $result = $result->where('contact_name LIKE ?', '%' . $name . '%');
        }
        $mobile = trim((string) ($filters['mobile'] ?? ''));
        if ($mobile !== '') {
            $result = $result->where('contact_mobile LIKE ?', '%' . $mobile . '%');
        }
        $company = trim((string) ($filters['company'] ?? ''));
        if ($company !== '') {
            $result = $result->where('contact_company LIKE ?', '%' . $company . '%');
        }
        $dateFrom = trim((string) ($filters['dateFrom'] ?? ''));
        if ($dateFrom !== '') {
            $result = $result->where('created_at >= ?', $dateFrom);
        }
        $dateTo = trim((string) ($filters['dateTo'] ?? ''));
        if ($dateTo !== '') {
            $result = $result->where('created_at <= ?', $this->endOfDay($dateTo));
        }

        $result = $result->order('created_at DESC')->order('application_id DESC');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::APPLICATION_JSON_COLUMNS);
        }

        return $rows;
    }

    public function findApplication(int $applicationId): ?array
    {
        if ($applicationId <= 0) {
            return null;
        }

        $row = DI()->notorm->cooperation_application->where('application_id', $applicationId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::APPLICATION_JSON_COLUMNS);
    }

    public function updateApplication(int $applicationId, array $attributes): void
    {
        if ($applicationId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->cooperation_application
            ->where('application_id', $applicationId)
            ->update($this->encodeJsonColumns($attributes, self::APPLICATION_JSON_COLUMNS));
    }

    // ───────────────────────── 跟进记录 / 操作日志 ─────────────────────────

    public function appendFollowLog(array $entry): void
    {
        DI()->notorm->cooperation_follow_log->insert($entry);
    }

    public function listFollowLogs(int $applicationId): array
    {
        if ($applicationId <= 0) {
            return array();
        }

        $result = DI()->notorm->cooperation_follow_log
            ->where('application_id', $applicationId)
            ->order('log_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    // ───────────────────────── 入口配置 ─────────────────────────

    public function listAllEntries(): array
    {
        $result = DI()->notorm->cooperation_entry_config
            ->order('sort_order')
            ->order('entry_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), self::ENTRY_JSON_COLUMNS);
        }

        return $rows;
    }

    public function findEntryByKey(string $entryKey): ?array
    {
        $key = trim($entryKey);
        if ($key === '') {
            return null;
        }

        $row = DI()->notorm->cooperation_entry_config->where('entry_key', $key)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::ENTRY_JSON_COLUMNS);
    }

    public function saveEntry(string $entryKey, array $attributes): int
    {
        $key = trim($entryKey);
        if ($key === '') {
            return 0;
        }

        $payload = $this->encodeJsonColumns($attributes, self::ENTRY_JSON_COLUMNS);

        $existing = DI()->notorm->cooperation_entry_config->where('entry_key', $key)->fetch();
        if ($existing !== false && $existing !== null) {
            unset($payload['entry_key']);
            DI()->notorm->cooperation_entry_config->where('entry_key', $key)->update($payload);

            return (int) ($existing['entry_id'] ?? 0);
        }

        $payload['entry_key'] = $key;
        $result               = DI()->notorm->cooperation_entry_config->insert($payload);
        if ($result === false) {
            return 0;
        }

        return (int) ($result['id'] ?? $result['entry_id'] ?? 0);
    }

    // ───────────────────────── JSON 边界编解码 ─────────────────────────

    /**
     * 写入前：指定 JSON 列若为数组则编码为 JSON 字符串（中文不转义），其余原样（null 保持 null → 写 SQL NULL）。
     *
     * @param array<string, mixed> $attributes
     * @param array<int, string>   $columns
     * @return array<string, mixed>
     */
    private function encodeJsonColumns(array $attributes, array $columns): array
    {
        foreach ($columns as $column) {
            if (array_key_exists($column, $attributes) && is_array($attributes[$column])) {
                $attributes[$column] = json_encode($attributes[$column], JSON_UNESCAPED_UNICODE);
            }
        }

        return $attributes;
    }

    /**
     * 读取后：指定 JSON 列解码为 PHP 数组，使上层始终拿数组形态（同 CooperationModel 口径）。
     *
     * @param array<string, mixed> $row
     * @param array<int, string>   $columns
     * @return array<string, mixed>
     */
    private function decodeJsonColumns(array $row, array $columns): array
    {
        foreach ($columns as $column) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (is_string($row[$column])) {
                $decoded     = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }

    /**
     * 提交时间上界归一：仅日期（YYYY-MM-DD，10 字符）→ 补 ' 23:59:59' 含当日全时刻，否则原样。
     */
    private function endOfDay(string $dateTo): string
    {
        return strlen($dateTo) === 10 ? $dateTo . ' 23:59:59' : $dateTo;
    }
}
