<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Domain\Auth\RoleResolver;
use App\Domain\Auth\RoleSources;
use PHPUnit\Framework\TestCase;

final class RoleResolverTest extends TestCase
{
    private RoleResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new RoleResolver();
    }

    public function testNoSourceFallsBackToAudienceFloor(): void
    {
        $this->assertSame(Role::AUDIENCE, $this->resolver->resolve(new RoleSources()));
    }

    public function testTicketAudienceMappingStaysAudience(): void
    {
        $sources = new RoleSources(ticketRoleCode: Role::AUDIENCE);
        $this->assertSame(Role::AUDIENCE, $this->resolver->resolve($sources));
    }

    public function testTicketGuestMappingProducesGuest(): void
    {
        $sources = new RoleSources(ticketRoleCode: Role::GUEST);
        $this->assertSame(Role::GUEST, $this->resolver->resolve($sources));
    }

    public function testExhibitorBindingProducesExhibitor(): void
    {
        $sources = new RoleSources(exhibitorBound: true);
        $this->assertSame(Role::EXHIBITOR, $this->resolver->resolve($sources));
    }

    public function testInternalStaffInviteProducesStaff(): void
    {
        $sources = new RoleSources(internalStaffInvite: true);
        $this->assertSame(Role::STAFF, $this->resolver->resolve($sources));
    }

    public function testHighestPriorityWinsAcrossMultipleSources(): void
    {
        // 票种=嘉宾、绑定展商、内部员工 同时存在 → 取最高优先级 工作人员
        $sources = new RoleSources(
            ticketRoleCode: Role::GUEST,
            exhibitorBound: true,
            internalStaffInvite: true
        );
        $this->assertSame(Role::STAFF, $this->resolver->resolve($sources));
    }

    public function testExhibitorOutranksGuestTicket(): void
    {
        $sources = new RoleSources(ticketRoleCode: Role::GUEST, exhibitorBound: true);
        $this->assertSame(Role::EXHIBITOR, $this->resolver->resolve($sources));
    }

    public function testAdminAssignedRoleConsidered(): void
    {
        $sources = new RoleSources(ticketRoleCode: Role::AUDIENCE, adminRoleCode: Role::STAFF);
        $this->assertSame(Role::STAFF, $this->resolver->resolve($sources));
    }

    public function testInvalidSourceCodesIgnored(): void
    {
        $sources = new RoleSources(ticketRoleCode: 'bogus', adminRoleCode: Role::VISITOR);
        // 两个来源均非法业务角色 → 回退地板观众
        $this->assertSame(Role::AUDIENCE, $this->resolver->resolve($sources));
    }

    public function testResolveRoleCodesIncludesFloorAndAscending(): void
    {
        $sources = new RoleSources(ticketRoleCode: Role::GUEST, exhibitorBound: true);
        $this->assertSame(
            array(Role::AUDIENCE, Role::GUEST, Role::EXHIBITOR),
            $this->resolver->resolveRoleCodes($sources)
        );
    }

    public function testResolveRoleCodesNoSourceIsJustFloor(): void
    {
        $this->assertSame(array(Role::AUDIENCE), $this->resolver->resolveRoleCodes(new RoleSources()));
    }

    public function testResolveRoleCodesDeduplicates(): void
    {
        // 票种=观众 与地板观众重复，只保留一项
        $sources = new RoleSources(ticketRoleCode: Role::AUDIENCE, internalStaffInvite: true);
        $this->assertSame(
            array(Role::AUDIENCE, Role::STAFF),
            $this->resolver->resolveRoleCodes($sources)
        );
    }

    public function testCandidateRoleCodesCollectsValidSources(): void
    {
        $sources = new RoleSources(
            ticketRoleCode: Role::GUEST,
            adminRoleCode: Role::STAFF,
            internalStaffInvite: true,
            exhibitorBound: true
        );
        $codes = $sources->candidateRoleCodes();
        $this->assertContains(Role::GUEST, $codes);
        $this->assertContains(Role::STAFF, $codes);
        $this->assertContains(Role::EXHIBITOR, $codes);
        $this->assertTrue($sources->hasAnySource());
    }

    public function testHasAnySourceFalseWhenEmpty(): void
    {
        $this->assertFalse((new RoleSources())->hasAnySource());
        $this->assertFalse((new RoleSources(ticketRoleCode: 'bogus'))->hasAnySource());
    }
}
