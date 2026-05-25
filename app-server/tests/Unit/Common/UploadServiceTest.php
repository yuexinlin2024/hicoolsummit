<?php

declare(strict_types=1);

namespace App\Tests\Unit\Common;

use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\StorageAdapter;
use App\Common\Adapter\InMemoryAdapterLogger;
use App\Common\Adapter\Mock\MockStorageAdapter;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Common\UploadService;
use PHPUnit\Framework\TestCase;

final class UploadServiceTest extends TestCase
{
    private function service(): UploadService
    {
        return new UploadService(new MockStorageAdapter(new InMemoryAdapterLogger()));
    }

    /**
     * 用给定存储适配器构造服务（测试存储失败 / 空 URL 分支）。
     */
    private function serviceWith(StorageAdapter $storage): UploadService
    {
        return new UploadService($storage);
    }

    /** 断言执行 $fn 抛出携指定 ret 码的 BizException。 */
    private function assertBizCode(int $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail('应抛出 BizException，ret=' . $code);
        } catch (BizException $e) {
            $this->assertSame($code, $e->getCode());
        }
    }

    public function testUploadValidPngReturnsUrlAndDegraded(): void
    {
        $r = $this->service()->upload('avatar.png', 'image/png', 1024, '/tmp/php_x');

        // 存储未接入 → 占位 URL + degraded=true，但上传主链路成功（AC#2）。
        $this->assertTrue($r['degraded']);
        $this->assertStringStartsWith('https://', $r['url']);
        $this->assertStringEndsWith('.png', $r['url']);
        $this->assertSame('avatar.png', $r['name']);
        $this->assertSame(1024, $r['size']);
        $this->assertSame('image/png', $r['mime']);
    }

    public function testUploadAcceptsAllSupportedTypes(): void
    {
        $cases = array(
            array('logo.jpg', 'image/jpeg'),
            array('photo.jpeg', 'image/jpeg'),
            array('icon.svg', 'image/svg+xml'),
            array('banner.webp', 'image/webp'),
        );

        foreach ($cases as [$name, $mime]) {
            $r = $this->service()->upload($name, $mime, 2048, '/tmp/x');
            $this->assertNotSame('', $r['url'], $name . ' 应上传成功');
        }
    }

    public function testUploadAcceptsEmptyMime(): void
    {
        // 客户端 MIME 缺失（部分端不上送）→ 按扩展名放行。
        $r = $this->service()->upload('avatar.PNG', '', 512, '/tmp/x');
        $this->assertNotSame('', $r['url']);
        $this->assertSame('', $r['mime']);
    }

    public function testUploadAtMaxSizeAccepted(): void
    {
        $r = $this->service()->upload('big.webp', 'image/webp', UploadService::MAX_SIZE, '/tmp/x');
        $this->assertNotSame('', $r['url']);
    }

    public function testRejectsEmptyFileName(): void
    {
        $this->assertBizCode(Code::UPLOAD_EMPTY, fn () => $this->service()->upload('   ', 'image/png', 100));
    }

    public function testRejectsZeroSize(): void
    {
        $this->assertBizCode(Code::UPLOAD_EMPTY, fn () => $this->service()->upload('avatar.png', 'image/png', 0));
    }

    public function testRejectsUnsupportedExtension(): void
    {
        $this->assertBizCode(Code::UPLOAD_TYPE_INVALID, fn () => $this->service()->upload('doc.pdf', 'application/pdf', 100));
        $this->assertBizCode(Code::UPLOAD_TYPE_INVALID, fn () => $this->service()->upload('anim.gif', 'image/gif', 100));
        $this->assertBizCode(Code::UPLOAD_TYPE_INVALID, fn () => $this->service()->upload('evil.php', 'image/png', 100));
    }

    public function testRejectsMissingExtension(): void
    {
        $this->assertBizCode(Code::UPLOAD_TYPE_INVALID, fn () => $this->service()->upload('noext', 'image/png', 100));
    }

    public function testRejectsMimeMismatch(): void
    {
        // 扩展名合法但声明的 MIME 与之不符（防 .png 改名混入）→ 拒绝。
        $this->assertBizCode(Code::UPLOAD_TYPE_INVALID, fn () => $this->service()->upload('avatar.png', 'application/pdf', 100));
    }

    public function testRejectsOversize(): void
    {
        $this->assertBizCode(Code::UPLOAD_TOO_LARGE, fn () => $this->service()->upload('big.png', 'image/png', UploadService::MAX_SIZE + 1));
    }

    public function testStorageFailureMapsToUploadFailed(): void
    {
        $failing = new class implements StorageAdapter {
            public function upload(string $fileName, string $mimeType, string $sourcePath = ''): AdapterResult
            {
                return AdapterResult::failure('对象存储调用异常');
            }
        };

        $this->assertBizCode(Code::UPLOAD_FAILED, fn () => $this->serviceWith($failing)->upload('avatar.png', 'image/png', 100));
    }

    public function testStorageEmptyUrlMapsToUploadFailed(): void
    {
        $emptyUrl = new class implements StorageAdapter {
            public function upload(string $fileName, string $mimeType, string $sourcePath = ''): AdapterResult
            {
                return AdapterResult::degraded('无 URL', array('url' => ''));
            }
        };

        $this->assertBizCode(Code::UPLOAD_FAILED, fn () => $this->serviceWith($emptyUrl)->upload('avatar.png', 'image/png', 100));
    }
}
