<?php

namespace Tests\Unit;

use Tests\TestCase;

class AuditRedactLoginTest extends TestCase
{
    public function test_redacts_email_and_mobile_to_stable_hash_prefix(): void
    {
        $a = audit_redact_login('User@Example.com');
        $b = audit_redact_login('user@example.com');

        $this->assertSame($a, $b);
        $this->assertStringStartsWith('id:', $a);
        $this->assertSame(15, strlen($a));
        $this->assertStringNotContainsString('@', $a);
        $this->assertSame('unknown', audit_redact_login(''));
    }
}