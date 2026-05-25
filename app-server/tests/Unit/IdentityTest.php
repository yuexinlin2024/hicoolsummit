<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Identity;
use PHPUnit\Framework\TestCase;

final class IdentityTest extends TestCase
{
    public function testFromClaimsBuildsIdentity(): void
    {
        $identity = Identity::fromClaims(array(
            'uid' => 99,
            'erc' => 'exhibitor',
            'rcs' => array('audience', 'exhibitor'),
        ));

        $this->assertInstanceOf(Identity::class, $identity);
        $this->assertSame(99, $identity->userId);
        $this->assertSame('exhibitor', $identity->effectiveRoleCode);
        $this->assertSame(array('audience', 'exhibitor'), $identity->roleCodes);
        $this->assertFalse($identity->isGuest());
    }

    public function testFromClaimsDefaultsRoleToGuest(): void
    {
        $identity = Identity::fromClaims(array('uid' => 5));

        $this->assertInstanceOf(Identity::class, $identity);
        $this->assertSame(Identity::GUEST_ROLE, $identity->effectiveRoleCode);
        $this->assertSame(array(), $identity->roleCodes);
    }

    /**
     * @dataProvider invalidUidProvider
     */
    public function testFromClaimsReturnsNullWithoutValidUid(mixed $uid): void
    {
        $this->assertNull(Identity::fromClaims(array('uid' => $uid, 'erc' => 'audience')));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidUidProvider(): array
    {
        return array(
            'zero'        => array(0),
            'negative'    => array(-3),
            'non numeric' => array('abc'),
        );
    }

    public function testFromClaimsMissingUidReturnsNull(): void
    {
        $this->assertNull(Identity::fromClaims(array('erc' => 'audience')));
    }

    public function testFromClaimsFiltersNonStringRoleCodes(): void
    {
        $identity = Identity::fromClaims(array(
            'uid' => 1,
            'rcs' => array('audience', '', 0, null, 'staff'),
        ));

        $this->assertInstanceOf(Identity::class, $identity);
        $this->assertSame(array('audience', 'staff'), $identity->roleCodes);
    }

    public function testToClaimsRoundTrip(): void
    {
        $original = new Identity(7, 'staff', array('staff'));
        $rebuilt = Identity::fromClaims($original->toClaims());

        $this->assertInstanceOf(Identity::class, $rebuilt);
        $this->assertSame($original->userId, $rebuilt->userId);
        $this->assertSame($original->effectiveRoleCode, $rebuilt->effectiveRoleCode);
        $this->assertSame($original->roleCodes, $rebuilt->roleCodes);
    }

    public function testGuestWhenUserIdNonPositive(): void
    {
        $this->assertTrue((new Identity(0, Identity::GUEST_ROLE))->isGuest());
    }
}
