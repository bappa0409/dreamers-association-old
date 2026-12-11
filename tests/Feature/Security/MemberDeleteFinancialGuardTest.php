<?php

namespace Tests\Feature\Security;

use App\Models\MemberShare;
use Database\Factories\MemberFactory;
use Tests\Support\FinanceTestCase;

class MemberDeleteFinancialGuardTest extends FinanceTestCase
{
    public function test_suspended_member_with_share_history_cannot_be_deleted(): void
    {
        $this->actingAsAnalyst();

        $member = MemberFactory::new()->create(['status' => 'suspended']);

        MemberShare::create([
            'member_id' => $member->id,
            'share_no' => 'SH-TEST-001',
            'purchase_amount' => 1000,
            'status' => 'active',
        ]);

        $this->deleteJson("/api/members/{$member->id}")
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertModelExists($member);
    }

    public function test_suspended_member_without_financial_history_can_be_deleted(): void
    {
        $this->actingAsAnalyst();

        $member = MemberFactory::new()->create(['status' => 'suspended']);
        $memberId = $member->id;

        $this->deleteJson("/api/members/{$memberId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('members', ['id' => $memberId]);
    }
}