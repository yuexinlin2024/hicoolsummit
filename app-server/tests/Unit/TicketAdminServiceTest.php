<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Ticket\TicketAdminService;
use App\Tests\Support\InMemoryTicketAdminRepository;
use PHPUnit\Framework\TestCase;

final class TicketAdminServiceTest extends TestCase
{
    private InMemoryTicketAdminRepository $repo;

    private TicketAdminService $service;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryTicketAdminRepository();
        $this->service = new TicketAdminService($this->repo);
    }

    // ───────────────────────── 票种：列表 ─────────────────────────

    public function testListTicketTypesReturnsAllIncludingDisabledSortedAndPresented(): void
    {
        $this->repo->seedTicketType(array(
            'ticket_type_id' => 1, 'name' => array('zh' => '通票', 'en' => 'General'),
            'supplier_ticket_code' => 'SUP-G', 'sort_order' => 2, 'enabled' => 1,
        ));
        $this->repo->seedTicketType(array(
            'ticket_type_id' => 2, 'name' => array('zh' => 'VIP', 'en' => 'VIP'),
            'supplier_ticket_code' => 'SUP-V', 'sort_order' => 1, 'enabled' => 0,
        ));

        $list = $this->service->listTicketTypes();

        // 含停用项、按 sort_order 升序（票种 2 在前），并已序列化为后台契约。
        $this->assertCount(2, $list);
        $this->assertSame('2', $list[0]['id']);
        $this->assertSame(array('zh' => 'VIP', 'en' => 'VIP'), $list[0]['name']);
        $this->assertFalse($list[0]['enabled']);
        $this->assertSame('1', $list[1]['id']);
        $this->assertTrue($list[1]['enabled']);
    }

    // ───────────────────────── 票种：保存（create / update） ─────────────────────────

    public function testSaveTicketTypeCreatesWithFullFields(): void
    {
        $result = $this->service->saveTicketType('', array(
            'code'               => 'VIP',
            'supplierTicketCode' => 'SUP-VIP-001',
            'nameZh'             => '贵宾票',
            'nameEn'             => 'VIP Pass',
            'descriptionZh'      => '尊享通道',
            'descriptionEn'      => 'Fast lane',
            'benefitZh'          => '专属休息区',
            'benefitEn'          => 'Lounge',
            'defaultRoleCode'    => 'guest',
            'themePrimary'       => '#4f46e5',
            'themeGradientFrom'  => '#4f46e5',
            'themeGradientTo'    => '#2563eb',
            'themeTextColor'     => '#ffffff',
            'themeBadgeColor'    => '#f59e0b',
            'price'              => '1999.00',
            'sortOrder'          => 3,
            'enabled'            => true,
        ));

        $newId = (int) $result['id'];
        $this->assertGreaterThan(0, $newId);
        $this->assertSame(1, $this->repo->ticketTypeCount());

        $row = $this->repo->findTicketType($newId);
        $this->assertNotNull($row);
        $this->assertSame('VIP', $row['code']);
        $this->assertSame('SUP-VIP-001', $row['supplier_ticket_code']);
        $this->assertSame('guest', $row['default_role_code']);
        $this->assertSame(array('zh' => '贵宾票', 'en' => 'VIP Pass'), $row['name']);
        $this->assertSame(array('zh' => '尊享通道', 'en' => 'Fast lane'), $row['description']);
        $this->assertSame(array('zh' => '专属休息区', 'en' => 'Lounge'), $row['benefit']);
        $this->assertSame(array('primary' => '#4f46e5', 'gradient' => array('#4f46e5', '#2563eb'), 'textColor' => '#ffffff', 'badgeColor' => '#f59e0b'), $row['theme_colors']);
        $this->assertSame(1999.0, $row['price']);
        $this->assertSame(3, (int) $row['sort_order']);
        $this->assertSame(1, (int) $row['enabled']);
    }

    public function testSaveTicketTypeUpdatesExisting(): void
    {
        $this->repo->seedTicketType(array(
            'ticket_type_id' => 7, 'name' => array('zh' => '旧名', 'en' => ''),
            'supplier_ticket_code' => 'OLD', 'enabled' => 1,
        ));

        $result = $this->service->saveTicketType('7', array(
            'nameZh'             => '新名',
            'nameEn'             => 'New',
            'supplierTicketCode' => 'NEW',
            'enabled'            => false,
        ));

        $this->assertSame('7', $result['id']);
        $this->assertSame(1, $this->repo->ticketTypeCount());
        $row = $this->repo->findTicketType(7);
        $this->assertSame(array('zh' => '新名', 'en' => 'New'), $row['name']);
        $this->assertSame('NEW', $row['supplier_ticket_code']);
        $this->assertSame(0, (int) $row['enabled']);
    }

    public function testSaveTicketTypeUpdateMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->saveTicketType('999', array('nameZh' => '不存在', 'supplierTicketCode' => 'X'));
    }

    public function testSaveTicketTypeEmptyNameThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveTicketType('', array('nameZh' => '   ', 'supplierTicketCode' => 'X'));
    }

    public function testSaveTicketTypeEmptySupplierCodeThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveTicketType('', array('nameZh' => '有名', 'supplierTicketCode' => '  '));
    }

    public function testSaveTicketTypeInvalidRoleThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveTicketType('', array(
            'nameZh' => '有名', 'supplierTicketCode' => 'X', 'defaultRoleCode' => 'superman',
        ));
    }

    public function testSaveTicketTypeFreeTicketStoresNullPriceAndEmptyRoleAllowed(): void
    {
        $result = $this->service->saveTicketType('', array(
            'nameZh'             => '免费票',
            'supplierTicketCode' => 'FREE-1',
            'defaultRoleCode'    => '',
            'price'              => '0',
        ));

        $row = $this->repo->findTicketType((int) $result['id']);
        $this->assertNull($row['price']);
        $this->assertNull($row['default_role_code']);
        // 渐变仅一端 → 不写入；空色不入 theme_colors。
        $this->assertSame(array(), $row['theme_colors']);
    }

    public function testSaveTicketTypeGradientRequiresBothEnds(): void
    {
        $result = $this->service->saveTicketType('', array(
            'nameZh'             => '半渐变',
            'supplierTicketCode' => 'HALF',
            'themePrimary'       => '#111111',
            'themeGradientFrom'  => '#222222',
            // themeGradientTo 缺失 → gradient 不写入
        ));

        $row = $this->repo->findTicketType((int) $result['id']);
        $this->assertSame(array('primary' => '#111111'), $row['theme_colors']);
    }

    // ───────────────────────── 票种：启停 ─────────────────────────

    public function testToggleTicketTypeFlipsEnabled(): void
    {
        $this->repo->seedTicketType(array('ticket_type_id' => 3, 'name' => array('zh' => 'A', 'en' => ''), 'enabled' => 1));

        $result = $this->service->toggleTicketType('3', false);

        $this->assertFalse($result['enabled']);
        $this->assertSame(0, (int) $this->repo->findTicketType(3)['enabled']);
    }

    public function testToggleTicketTypeMissingThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->toggleTicketType('404', true);
    }

    // ───────────────────────── 供应商映射 ─────────────────────────

    public function testSaveSupplierMapCreatesMappingForExistingTicketType(): void
    {
        $this->repo->seedTicketType(array('ticket_type_id' => 5, 'name' => array('zh' => 'B', 'en' => ''), 'enabled' => 1));

        $result = $this->service->saveSupplierMap('POLY-001', '5', '保利威渠道');

        $this->assertGreaterThan(0, (int) $result['id']);
        $this->assertSame(1, $this->repo->supplierMapCount());
        $row = $this->repo->findSupplierMapByCode('POLY-001');
        $this->assertSame(5, (int) $row['ticket_type_id']);
        $this->assertSame('mapped', $row['status']);
        $this->assertSame('保利威渠道', $row['remark']);
    }

    public function testSaveSupplierMapUpsertsExistingCode(): void
    {
        $this->repo->seedTicketType(array('ticket_type_id' => 5, 'name' => array('zh' => 'B', 'en' => ''), 'enabled' => 1));
        $this->repo->seedTicketType(array('ticket_type_id' => 6, 'name' => array('zh' => 'C', 'en' => ''), 'enabled' => 1));

        $first  = $this->service->saveSupplierMap('DUP', '5', '');
        $second = $this->service->saveSupplierMap('DUP', '6', '改绑');

        // 同码 upsert：记录数不变、map_id 复用，映射目标更新。
        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(1, $this->repo->supplierMapCount());
        $row = $this->repo->findSupplierMapByCode('DUP');
        $this->assertSame(6, (int) $row['ticket_type_id']);
        $this->assertSame('改绑', $row['remark']);
    }

    public function testSaveSupplierMapEmptyCodeThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveSupplierMap('   ', '5', '');
    }

    public function testSaveSupplierMapEmptyTicketTypeThrowsBizError(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveSupplierMap('CODE', '', '');
    }

    public function testSaveSupplierMapMissingTicketTypeThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->saveSupplierMap('CODE', '888', '');
    }

    public function testSaveSupplierMapResolvesPriorException(): void
    {
        $this->repo->seedTicketType(array('ticket_type_id' => 5, 'name' => array('zh' => 'B', 'en' => ''), 'enabled' => 1));
        // 先记录异常，再由运营补映射 → 翻转为 mapped。
        $this->service->recordSupplierException('NEEDS-MAP');
        $this->assertCount(1, $this->service->listSupplierExceptions());

        $this->service->saveSupplierMap('NEEDS-MAP', '5', '');

        $this->assertCount(0, $this->service->listSupplierExceptions());
        $row = $this->repo->findSupplierMapByCode('NEEDS-MAP');
        $this->assertSame('mapped', $row['status']);
        $this->assertSame(5, (int) $row['ticket_type_id']);
    }

    // ───────────────────────── 异常映射记录 ─────────────────────────

    public function testRecordSupplierExceptionCreatesAndIncrements(): void
    {
        $this->service->recordSupplierException('UNKNOWN-1');
        $this->service->recordSupplierException('UNKNOWN-1');
        $this->service->recordSupplierException('UNKNOWN-2');

        $exceptions = $this->service->listSupplierExceptions();
        $this->assertCount(2, $exceptions);

        // hit_count 降序：UNKNOWN-1（2 次）在前。
        $this->assertSame('UNKNOWN-1', $exceptions[0]['supplierTicketCode']);
        $this->assertSame(2, $exceptions[0]['hitCount']);
        $this->assertSame('exception', $exceptions[0]['status']);
        $this->assertSame('', $exceptions[0]['ticketTypeId']);
        $this->assertSame('UNKNOWN-2', $exceptions[1]['supplierTicketCode']);
        $this->assertSame(1, $exceptions[1]['hitCount']);
    }

    public function testRecordSupplierExceptionEmptyCodeIgnored(): void
    {
        $this->service->recordSupplierException('   ');

        $this->assertSame(0, $this->repo->supplierMapCount());
        $this->assertCount(0, $this->service->listSupplierExceptions());
    }

    public function testListSupplierMapsReturnsMappedAndExceptionPresented(): void
    {
        $this->repo->seedTicketType(array('ticket_type_id' => 5, 'name' => array('zh' => 'B', 'en' => ''), 'enabled' => 1));
        $this->service->saveSupplierMap('MAP-1', '5', '');
        $this->service->recordSupplierException('EXC-1');

        $all = $this->service->listSupplierMaps();

        $this->assertCount(2, $all);
        $statuses = array_column($all, 'status');
        $this->assertContains('mapped', $statuses);
        $this->assertContains('exception', $statuses);
    }
}
