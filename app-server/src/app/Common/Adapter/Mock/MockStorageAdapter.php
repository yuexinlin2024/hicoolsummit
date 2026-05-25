<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\StorageAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * 对象存储 Mock：返回开发期占位 URL，对象存储 / CDN 未接入时不阻塞上传主链路。
 *
 * 不真正搬运文件，仅按 文件名 + MIME 推断一个稳定的占位对象 key 与可访问 URL，
 * 供头像 / CMS 图片 / 展商图片等场景在开发期回填预览。真实实现接入后替换为
 * 把 $sourcePath 上传到对象存储并返回真实 URL。
 */
final class MockStorageAdapter extends AbstractMockAdapter implements StorageAdapter
{
    /** 占位 URL 主机（仅开发期 Mock，真实实现走对象存储 / CDN 域名）。 */
    private const MOCK_HOST = 'https://mock-storage.hicool.local';

    protected function key(): string
    {
        return FeatureFlags::STORAGE;
    }

    public function upload(string $fileName, string $mimeType, string $sourcePath = ''): AdapterResult
    {
        return $this->run('upload', static function () use ($fileName, $mimeType): AdapterResult {
            $ext = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
            $ext = $ext !== '' ? $ext : 'bin';

            // 由 文件名 + MIME 推导稳定对象 key（Mock 不搬运文件，仅产出可访问占位 URL）。
            $object = substr(sha1($fileName . '|' . $mimeType), 0, 16) . '.' . $ext;
            $path   = 'uploads/' . $object;
            $url    = self::MOCK_HOST . '/' . $path;

            return AdapterResult::degraded(
                '对象存储未接入，返回开发期占位 URL',
                array(
                    'url'  => $url,
                    'path' => $path,
                    'name' => $fileName,
                    'mime' => $mimeType,
                )
            );
        });
    }
}
