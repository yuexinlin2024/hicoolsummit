<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Social\AudienceCardRepository;

/**
 * 名片配置仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\User\ProfileService} 的嘉宾名片开关分支。
 * 行形态与生产实现 {@see \App\Model\AudienceCardModel} 对齐：snake_case 列名、publish_status 为整数
 * （1/0）、setPublishStatus upsert 后补 card_id 与默认时间戳，返回完整行的拷贝。
 */
final class InMemoryAudienceCardRepository implements AudienceCardRepository
{
    /** @var array<int, array<string, mixed>> 已存名片行：user_id -> 行 */
    private array $rows = array();

    private int $autoId = 500;

    /**
     * 名片交换申请行（按发起顺序追加，含 request_id；同对最近一条=后追加者）。
     *
     * @var array<int, array<string, mixed>>
     */
    private array $exchangeRequests = array();

    private int $autoRequestId = 700;

    /** @var array<string, bool> 有效联系方式授权键 "speaker:viewer" => true */
    private array $contactAccess = array();

    public function findByUserId(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        return isset($this->rows[$userId]) ? $this->rows[$userId] : null;
    }

    public function setPublishStatus(int $userId, bool $publish): array
    {
        $flag = $publish ? 1 : 0;
        $now = '2026-05-24 12:00:00';

        if (isset($this->rows[$userId])) {
            $this->rows[$userId] = array_merge(
                $this->rows[$userId],
                array('publish_status' => $flag, 'updated_at' => $now)
            );

            return $this->rows[$userId];
        }

        $this->rows[$userId] = array(
            'card_id'               => ++$this->autoId,
            'user_id'               => $userId,
            'identity_tags'         => array(),
            'card_status'           => 'active',
            'publish_status'        => $flag,
            'public_email'          => null,
            'allow_message'         => 1,
            'allow_contact'         => 0,
            'card_visibility_scope' => 'public',
            'created_at'            => $now,
            'updated_at'            => $now,
        );

        return $this->rows[$userId];
    }

    public function latestExchangeStatus(int $applicantUserId, int $targetUserId): ?string
    {
        $row = $this->findLatestExchangeRequest($applicantUserId, $targetUserId);

        return $row === null ? null : (string) ($row['status'] ?? '');
    }

    public function hasActiveContactAccess(int $speakerUserId, int $viewerUserId): bool
    {
        if ($speakerUserId <= 0 || $viewerUserId <= 0) {
            return false;
        }

        return !empty($this->contactAccess[$speakerUserId . ':' . $viewerUserId]);
    }

    public function findExchangeRequest(int $requestId): ?array
    {
        foreach ($this->exchangeRequests as $req) {
            if ($req['request_id'] === $requestId) {
                return $req;
            }
        }

        return null;
    }

    public function findLatestExchangeRequest(int $applicantUserId, int $targetUserId): ?array
    {
        if ($applicantUserId <= 0 || $targetUserId <= 0) {
            return null;
        }

        // 同对取最近一条（后追加者较新，与生产「created_at/request_id 倒序」同语义）。
        $found = null;
        foreach ($this->exchangeRequests as $req) {
            if ($req['applicant_user_id'] === $applicantUserId && $req['target_user_id'] === $targetUserId) {
                $found = $req;
            }
        }

        return $found;
    }

    public function createExchangeRequest(int $applicantUserId, int $targetUserId, ?string $applyMessage): array
    {
        $row = array(
            'request_id'        => ++$this->autoRequestId,
            'applicant_user_id' => $applicantUserId,
            'target_user_id'    => $targetUserId,
            'status'            => 'pending',
            'apply_message'     => $applyMessage,
            'processed_at'      => null,
            'processed_by'      => null,
            'created_at'        => '2026-05-24 12:00:00',
        );
        $this->exchangeRequests[] = $row;

        return $row;
    }

    public function updateExchangeStatus(int $requestId, string $status, ?int $processedBy): array
    {
        foreach ($this->exchangeRequests as $i => $req) {
            if ($req['request_id'] === $requestId) {
                $this->exchangeRequests[$i]['status'] = $status;
                $this->exchangeRequests[$i]['processed_at'] = '2026-05-24 12:00:00';
                if ($processedBy !== null && $processedBy > 0) {
                    $this->exchangeRequests[$i]['processed_by'] = $processedBy;
                }

                return $this->exchangeRequests[$i];
            }
        }

        return array('request_id' => $requestId, 'status' => $status, 'processed_by' => $processedBy);
    }

    public function grantContactAccess(int $speakerUserId, int $viewerUserId, int $requestId): array
    {
        $this->contactAccess[$speakerUserId . ':' . $viewerUserId] = true;

        return array(
            'speaker_user_id'       => $speakerUserId,
            'viewer_user_id'        => $viewerUserId,
            'granted_by_request_id' => $requestId,
            'status'                => 'active',
        );
    }

    /**
     * 测试辅助：写入/合并名片控制行（card_status / card_visibility_scope / public_email / allow_message /
     * identity_tags / publish_status 等），便于覆盖名片可见性各态（生产由后台配置写入）。
     *
     * @param array<string, mixed> $card 控制位覆盖（合并到表默认值之上）
     */
    public function seedControl(int $userId, array $card): void
    {
        if ($userId <= 0) {
            return;
        }

        $base = $this->rows[$userId] ?? array(
            'card_id'               => ++$this->autoId,
            'user_id'               => $userId,
            'identity_tags'         => array(),
            'card_status'           => 'active',
            'publish_status'        => 0,
            'public_email'          => null,
            'allow_message'         => 1,
            'allow_contact'         => 0,
            'card_visibility_scope' => 'public',
            'created_at'            => '2026-05-24 12:00:00',
            'updated_at'            => '2026-05-24 12:00:00',
        );

        $this->rows[$userId] = array_merge($base, $card, array('user_id' => $userId));
    }

    /**
     * 测试辅助：追加一条名片交换申请（按调用顺序即时间顺序），返回生成的 request_id。
     *
     * @return int 生成的 request_id（供 respond 类用例按 id 处理）
     */
    public function seedExchangeRequest(int $applicantUserId, int $targetUserId, string $status): int
    {
        $id = ++$this->autoRequestId;
        $this->exchangeRequests[] = array(
            'request_id'        => $id,
            'applicant_user_id' => $applicantUserId,
            'target_user_id'    => $targetUserId,
            'status'            => $status,
            'apply_message'     => null,
            'processed_at'      => null,
            'processed_by'      => null,
            'created_at'        => '2026-05-24 12:00:00',
        );

        return $id;
    }

    /** 测试辅助：授予 viewer 查看 speaker 完整联系方式的有效授权。 */
    public function seedContactAccess(int $speakerUserId, int $viewerUserId): void
    {
        $this->contactAccess[$speakerUserId . ':' . $viewerUserId] = true;
    }

    /** 测试辅助：统计同对（申请人→目标）的名片交换申请记录条数（验幂等 / 再次发起）。 */
    public function exchangeRequestCount(int $applicantUserId, int $targetUserId): int
    {
        $count = 0;
        foreach ($this->exchangeRequests as $req) {
            if ($req['applicant_user_id'] === $applicantUserId && $req['target_user_id'] === $targetUserId) {
                $count++;
            }
        }

        return $count;
    }
}
