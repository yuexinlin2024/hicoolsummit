<?php

declare(strict_types=1);

namespace App\Api\Common;

use App\Common\BaseApi;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Common\UploadService;

use function PhalApi\DI;

/**
 * 统一文件 / 图片上传接口（公共域 · US-100 / FR-9）
 *
 * service=App.Common_Upload.image → \App\Api\Common\Upload::image（前端 service：POST /common/upload）
 *
 * 受限接口（loginRequired()=true）：上传为已登录用户操作（头像 / CMS 图片 / 展商 / 活动图片等），
 * 未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401，避免匿名上传被滥用。
 *
 * 文件经 multipart/form-data 的 `file` 字段提交（PhalApi getRules 不解析 $_FILES，故在动作内读取）；
 * 类型 / 大小校验与存储适配层调用下沉纯类 {@see UploadService}，本接口仅负责传输层与 PHP 上传错误归一。
 *
 * 返回 {url, name, size, mime, degraded}：url 为可访问地址（存储未接入时为占位 URL，degraded=true）。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Upload extends BaseApi
{
    /** 上传文件的表单字段名。 */
    private const FIELD = 'file';

    protected function loginRequired(): bool
    {
        return true;
    }

    public function getRules(): array
    {
        return array();
    }

    /**
     * 上传图片，返回可访问 URL。
     *
     * @return array{url:string, name:string, size:int, mime:string, degraded:bool}
     * @throws BizException 未选择文件 / PHP 上传错误 / 类型 / 大小 / 存储失败
     */
    public function image(): array
    {
        $file = $_FILES[self::FIELD] ?? null;
        if (!is_array($file)) {
            throw new BizException('请选择要上传的文件', Code::UPLOAD_EMPTY);
        }

        $this->assertPhpUploadOk((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE));

        return $this->service()->upload(
            (string) ($file['name'] ?? ''),
            (string) ($file['type'] ?? ''),
            (int) ($file['size'] ?? 0),
            (string) ($file['tmp_name'] ?? ''),
        );
    }

    /**
     * 把 PHP 原生上传错误码归一为明确业务错误码。
     *
     * @throws BizException 非 UPLOAD_ERR_OK 时
     */
    private function assertPhpUploadOk(int $error): void
    {
        if ($error === UPLOAD_ERR_OK) {
            return;
        }

        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new BizException('请选择要上传的文件', Code::UPLOAD_EMPTY);
        }

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new BizException('文件大小不能超过 5MB', Code::UPLOAD_TOO_LARGE);
        }

        throw new BizException('文件上传失败，请稍后重试', Code::UPLOAD_FAILED);
    }

    private function service(): UploadService
    {
        return new UploadService(DI()->thirdParty->storage());
    }
}
