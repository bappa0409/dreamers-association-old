<?php

namespace Tests\Feature\Security;

use App\Models\ApprovalRequest;
use App\Models\ApprovalStep;
use App\Services\ApprovalService;
use Database\Factories\AccountFactory;
use Illuminate\Validation\ValidationException;
use Tests\Support\FinanceTestCase;

class ApprovalSelfApproveTest extends FinanceTestCase
{
    public function test_requester_cannot_approve_their_own_pending_request(): void
    {
        $user = $this->actingAsAnalyst();
        $account = AccountFactory::new()->cash()->create();

        $approvalRequest = ApprovalRequest::create([
            'approvable_type' => $account->getMorphClass(),
            'approvable_id' => $account->id,
            'module' => 'Account',
            'action' => 'create',
            'status' => 'pending',
            'current_step' => 1,
            'total_steps' => 1,
            'requested_by' => $user->id,
        ]);

        ApprovalStep::create([
            'approval_request_id' => $approvalRequest->id,
            'step_no' => 1,
            'approver_user_id' => $user->id,
            'status' => 'pending',
        ]);

        try {
            app(ApprovalService::class)->approve($approvalRequest, $user->id);
            $this->fail('Requester was allowed to approve their own request.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('approval', $e->errors());
        }

        $this->assertSame('pending', $approvalRequest->fresh()->status);
    }
}