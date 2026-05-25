<?php

declare(strict_types=1);

namespace App\Domain\Common;

use App\Common\Adapter\Contract\StorageAdapter;
use App\Common\Code;
use App\Common\Exception\BizException;

/**
 * 统一文件 / 图片上传业务（US-100 · FR-9）
 *
 * 纯业务类（不碰 HTTP / $_FILES）：校验【类型】(PNG/JPG/SVG/WEBP) 与【大小】(≤5MB) 后，
 * 经存储适配层（{@see StorageAdapter} + feature flag + Mock 兜底）落库并返回可访问 URL。
 *
 * 供头像、CMS 图片、展商 / 活动图片、嘉宾头像、活动头图等上传场景统一调用。
 * 校验失败抛 {@see BizException} 携明确错误码（框架自动归一为 {ret,msg}）；
 * 存储未接入时适配器返回 degraded 占位 URL，上传主链路不被阻塞（AC#2）。
 */
final class UploadService
{
    /** 单文件大小上限：5MB。 */
    public const MAX_SIZE = 5 * 1024 * 1024;

    /**
     * 允许的扩展名 → 可接受的 MIME 列表。
     *
     * 校验以【扩展名】为主（客户端 MIME 可伪造 / 可缺失，仅当非空时作交叉校验）。
     *
     * @var array<string, string[]>
     */
    private const ALLOWED = array(
        'png'  => array('image/png'),
        'jpg'  => array('image/jpeg', 'image/jpg', 'image/pjpeg'),
        'jpeg' => array('image/jpeg', 'image/jpg', 'image/pjpeg'),
        'svg'  => array('image/svg+xml', 'text/xml', 'application/xml'),
        'webp' => array('image/webp'),
    );

    public function __construct(private readonly StorageAdapter $storage)
    {
    }

    /**
     * 校验并上传单个文件，返回可访问 URL 与元信息。
     *
     * @param string $originalName 原始文件名（含扩展名）
     * @param string $mimeType     客户端声明的 MIME（可空）
     * @param int    $size         文件字节数
     * @param string $sourcePath   本地临时文件路径（$_FILES tmp_name；适配层据此搬运）
     * @return array{url:string, name:string, size:int, mime:string, degraded:bool}
     * @throws BizException 类型不支持 / 超过大小 / 空文件 / 存储失败
     */
    public function upload(string $originalName, string $mimeType, int $size, string $sourcePath = ''): array
    {
        $originalName = trim($originalName);
        if ($originalName === '' || $size <= 0) {
            throw new BizException('请选择要上传的文件', Code::UPLOAD_EMPTY);
        }

        $ext = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === '' || !isset(self::ALLOWED[$ext])) {
            throw new BizException('仅支持 PNG / JPG / SVG / WEBP 格式', Code::UPLOAD_TYPE_INVALID);
        }

        $mimeType = strtolower(trim($mimeType));
        if ($mimeType !== '' && !in_array($mimeType, self::ALLOWED[$ext], true)) {
            throw new BizException('文件类型与扩展名不一致', Code::UPLOAD_TYPE_INVALID);
        }

        if ($size > self::MAX_SIZE) {
            throw new BizException('文件大小不能超过 5MB', Code::UPLOAD_TOO_LARGE);
        }

        $result = $this->storage->upload($originalName, $mimeType, $sourcePath);
        $url = $result->ok && isset($result->data['url']) ? (string) $result->data['url'] : '';
        if (!$result->ok || $url === '') {
            throw new BizException('文件上传失败，请稍后重试', Code::UPLOAD_FAILED);
        }

        return array(
            'url'      => $url,
            'name'     => $originalName,
            'size'     => $size,
            'mime'     => $mimeType,
            'degraded' => $result->degraded,
        );
    }
}
