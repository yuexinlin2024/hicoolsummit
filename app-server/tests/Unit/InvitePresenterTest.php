<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Invite\InvitePresenter;
use PHPUnit\Framework\TestCase;

final class InvitePresenterTest extends TestCase
{
    /** 完整行 → 全字段 camelCase 映射（含归因 + 可选字段）。 */
    public function testToApiMapsAllFields(): void
    {
        $api = InvitePresenter::toApi(array(
            'id'                => 7001,
            'page_type'         => 'mp',
            'lang'              => 'en',
            'target_page'       => '/pages/activity/list',
            'visit_status'      => 'registered',
            'is_internal_staff' => 1,
            'staff_name'        => '王运营',
            'staff_department'  => '运营部',
            'remark'            => '朋友圈推广',
            'success_at'        => '2026-08-10 12:00:00',
            'created_at'        => '2026-08-09 09:00:00',
        ));

        $this->assertSame('7001', $api['id']); // id 转字符串（前端契约 id:string）
        $this->assertSame('mp', $api['pageType']);
        $this->assertSame('en', $api['lang']);
        $this->assertSame('/pages/activity/list', $api['targetPage']);
        $this->assertSame('registered', $api['status']);
        $this->assertTrue($api['isInternalStaff']);
        $this->assertSame('王运营', $api['staffName']);
        $this->assertSame('运营部', $api['department']);
        $this->assertSame('朋友圈推广', $api['remark']);
        $this->assertSame('2026-08-10 12:00:00', $api['succeededAt']);
        $this->assertSame('2026-08-09 09:00:00', $api['createdAt']);
    }

    /** 空 / null 可选字段被省略键；isInternalStaff 恒输出布尔。 */
    public function testToApiOmitsEmptyOptionalFields(): void
    {
        $api = InvitePresenter::toApi(array(
            'id'                => 7002,
            'page_type'         => 'h5',
            'lang'              => 'zh',
            'target_page'       => '/pages/index/index',
            'visit_status'      => 'not_visited',
            'is_internal_staff' => 0,
            'staff_name'        => null,
            'staff_department'  => '   ',
            'remark'            => '',
            'success_at'        => null,
            'created_at'        => '2026-08-11 10:00:00',
        ));

        $this->assertFalse($api['isInternalStaff']);
        $this->assertArrayNotHasKey('staffName', $api);
        $this->assertArrayNotHasKey('department', $api);
        $this->assertArrayNotHasKey('remark', $api);
        $this->assertArrayNotHasKey('succeededAt', $api);
    }

    /** 未知 / 缺失 visit_status 兜底为 not_visited。 */
    public function testToApiNormalizesUnknownStatus(): void
    {
        $this->assertSame('not_visited', InvitePresenter::toApi(array('visit_status' => 'weird'))['status']);
        $this->assertSame('not_visited', InvitePresenter::toApi(array())['status']);
        $this->assertSame('visited', InvitePresenter::toApi(array('visit_status' => 'visited'))['status']);
    }

    /** 缺失 lang 回退 zh；缺失 id/target_page 降级空串。 */
    public function testToApiDefaultsForMissingFields(): void
    {
        $api = InvitePresenter::toApi(array('page_type' => 'en_page'));

        $this->assertSame('', $api['id']);
        $this->assertSame('en_page', $api['pageType']);
        $this->assertSame('zh', $api['lang']);
        $this->assertSame('', $api['targetPage']);
        $this->assertSame('', $api['createdAt']);
    }

    /** 批量序列化：逐行映射，跳过非数组元素。 */
    public function testToApiListMapsRowsAndSkipsNonArray(): void
    {
        $list = InvitePresenter::toApiList(array(
            array('id' => 1, 'page_type' => 'h5', 'visit_status' => 'visited', 'created_at' => '2026-08-09 09:00:00'),
            'not-an-array',
            array('id' => 2, 'page_type' => 'mp', 'visit_status' => 'registered', 'created_at' => '2026-08-10 09:00:00'),
        ));

        $this->assertCount(2, $list);
        $this->assertSame('1', $list[0]['id']);
        $this->assertSame('2', $list[1]['id']);
    }
}
