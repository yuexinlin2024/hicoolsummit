<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Social\AudienceCardRepository;

use function PhalApi\DI;

/**
 * 名片配置数据访问（NotORM / MySQL · hc_audience_card 表）
 *
 * {@see AudienceCardRepository} 的生产实现，沿用 {@see UserModel} 既有范式：
 *  - 经 `DI()->notorm->audience_card` 访问 hc_audience_card（表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界完成 JSON 列（identity_tags）的解码，使上层始终拿到 PHP 数组；
 *  - upsert 后按 user_id 回查完整行（拿到自增 card_id 与数据库默认时间戳）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class AudienceCardModel implements AudienceCardRepository
{
    /** 需要在 JSON 列与 PHP 数组之间编解码的列。 */
    private const JSON_COLUMNS = array('identity_tags');

    public function findByUserId(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = DI()->notorm->audience_card->where('user_id', $userId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeRow(iterator_to_array($row));
    }

    public function setPublishStatus(int $userId, bool $publish): array
    {
        $flag = $publish ? 1 : 0;

        $existing = DI()->notorm->audience_card->where('user_id', $userId)->fetch();
        if ($existing === false || $existing === null) {
            // 无名片行：创建一条仅落 user_id + publish_status，其余控制位走表默认（card_status/scope 等）。
            DI()->notorm->audience_card->insert(array(
                'user_id'        => $userId,
                'publish_status' => $flag,
            ));
        } else {
            DI()->notorm->audience_card->where('user_id', $userId)->update(array(
                'publish_status' => $flag,
            ));
        }

        // 统一回查完整行（NotORM update 在值未变化时返回 0，仍需返回当前行）。
        $row = $this->findByUserId($userId);
        if ($row !== null) {
            return $row;
        }

        // 回查兜底（理论上不达；upsert 成功即应可查回）。
        return array('user_id' => $userId, 'publish_status' => $flag);
    }

    public function latestExchangeStatus(int $applicantUserId, int $targetUserId): ?string
    {
        $row = $this->findLatestExchangeRequest($applicantUserId, $targetUserId);
        if ($row === null) {
            return null;
        }

        $status = trim((string) ($row['status'] ?? ''));

        return $status !== '' ? $status : null;
    }

    public function hasActiveContactAccess(int $speakerUserId, int $viewerUserId): bool
    {
        if ($speakerUserId <= 0 || $viewerUserId <= 0) {
            return false;
        }

        $row = DI()->notorm->contact_access
            ->where('speaker_user_id', $speakerUserId)
            ->where('viewer_user_id', $viewerUserId)
            ->where('status', 'active')
            ->fetch();

        return !($row === false || $row === null);
    }

    public function findExchangeRequest(int $requestId): ?array
    {
        if ($requestId <= 0) {
            return null;
        }

        $row = DI()->notorm->card_exchange_request->where('request_id', $requestId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function findLatestExchangeRequest(int $applicantUserId, int $targetUserId): ?array
    {
        if ($applicantUserId <= 0 || $targetUserId <= 0) {
            return null;
        }

        // 同一对（申请人→目标）允许撤回/拒绝后再次发起 → 取最近一条（按发起时间、主键倒序）。
        $row = DI()->notorm->card_exchange_request
            ->where('applicant_user_id', $applicantUserId)
            ->where('target_user_id', $targetUserId)
            ->order('created_at DESC')
            ->order('request_id DESC')
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function createExchangeRequest(int $applicantUserId, int $targetUserId, ?string $applyMessage): array
    {
        $insert = array(
            'applicant_user_id' => $applicantUserId,
            'target_user_id'    => $targetUserId,
            'status'            => 'pending',
        );
        if ($applyMessage !== null) {
            $insert['apply_message'] = $applyMessage;
        }

        DI()->notorm->card_exchange_request->insert($insert);

        // dbs `key=id` 与本表 PK request_id 不一致 → 自增返回不可靠，按申请人/目标回查最近一条（即刚插入行）。
        $row = $this->findLatestExchangeRequest($applicantUserId, $targetUserId);
        if ($row !== null) {
            return $row;
        }

        return array_merge($insert, array('apply_message' => $applyMessage));
    }

    public function updateExchangeStatus(int $requestId, string $status, ?int $processedBy): array
    {
        $payload = array(
            'status'       => $status,
            'processed_at' => date('Y-m-d H:i:s'),
        );
        if ($processedBy !== null && $processedBy > 0) {
            $payload['processed_by'] = $processedBy;
        }

        DI()->notorm->card_exchange_request->where('request_id', $requestId)->update($payload);

        $row = $this->findExchangeRequest($requestId);
        if ($row !== null) {
            return $row;
        }

        return array_merge(array('request_id' => $requestId), $payload);
    }

    public function grantContactAccess(int $speakerUserId, int $viewerUserId, int $requestId): array
    {
        // upsert（uniq speaker_user_id+viewer_user_id）：无则插入、有则置回 active（撤回后再次同意复用同一行）。
        $existing = DI()->notorm->contact_access
            ->where('speaker_user_id', $speakerUserId)
            ->where('viewer_user_id', $viewerUserId)
            ->fetch();

        if ($existing === false || $existing === null) {
            DI()->notorm->contact_access->insert(array(
                'speaker_user_id'       => $speakerUserId,
                'viewer_user_id'        => $viewerUserId,
                'granted_by_request_id' => $requestId,
                'status'                => 'active',
            ));
        } else {
            DI()->notorm->contact_access
                ->where('speaker_user_id', $speakerUserId)
                ->where('viewer_user_id', $viewerUserId)
                ->update(array(
                    'granted_by_request_id' => $requestId,
                    'status'                => 'active',
                ));
        }

        $row = DI()->notorm->contact_access
            ->where('speaker_user_id', $speakerUserId)
            ->where('viewer_user_id', $viewerUserId)
            ->fetch();
        if ($row === false || $row === null) {
            return array(
                'speaker_user_id'       => $speakerUserId,
                'viewer_user_id'        => $viewerUserId,
                'granted_by_request_id' => $requestId,
                'status'                => 'active',
            );
        }

        return iterator_to_array($row);
    }

    /**
     * 读取后：把 JSON 列解码为 PHP 数组，使上层始终拿到数组形态。
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decodeRow(array $row): array
    {
        foreach (self::JSON_COLUMNS as $column) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (is_string($row[$column])) {
                $decoded = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }
}
