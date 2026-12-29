<?php

namespace Tests\Feature\Core;

use App\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use App\Services\ApprovalService;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(CoreSampleSeeder::class);
    }

    private function user(string $name): User
    {
        return User::where('email', "$name@aaib.test")->sole();
    }

    private function service(): ApprovalService
    {
        return app(ApprovalService::class);
    }

    private function sample(string $title): ApprovalRequest
    {
        return ApprovalRequest::where('title', $title)->sole();
    }

    public function test_request_goes_through_its_steps_in_order(): void
    {
        $request = $this->sample('Buy 5 laptops for Kandy');
        $url = "/core/approvals/{$request->id}";
        $statuses = [];
        ApprovalRequest::updated(function (ApprovalRequest $approval) use (&$statuses) {
            if ($approval->wasChanged('status')) {
                $statuses[] = $approval->status;
            }
        });

        $this->actingAs($this->user('kandy.manager'));
        $this->get('/core/approvals')->assertOk()->assertSee($request->title);
        $this->get($url)->assertOk()->assertSee('Your decision');
        $this->post("$url/approve", ['step' => 1, 'comment' => 'Fine for me'])->assertSessionHasNoErrors();
        $this->assertSame([2, ApprovalStatus::Pending], [$request->fresh()->current_step, $request->fresh()->status]);
        $this->assertSame([], $statuses);
        $this->get($url)->assertOk()->assertDontSee('Your decision');
        // The next step belongs to someone else.
        $this->post("$url/approve", ['step' => 2])->assertForbidden();

        $this->actingAs($this->user('admin'));
        // A late double click on step 1 must not approve step 2.
        $this->post("$url/approve", ['step' => 1])->assertSessionHasErrors('status');
        $this->post("$url/approve", ['step' => 2])->assertSessionHasNoErrors();
        $this->assertSame(ApprovalStatus::Approved, $request->fresh()->status);
        $this->assertNotNull($request->fresh()->completed_at);
        $this->assertSame([ApprovalStatus::Approved], $statuses);
        $this->post("$url/approve", ['step' => 2])->assertSessionHasErrors('status');
        $this->get($url)->assertSee('Fine for me');
        $this->assertDatabaseHas('audit_logs', ['action' => 'approval.approved', 'auditable_id' => $request->id]);
    }

    public function test_reject_needs_a_comment_and_closes_every_step(): void
    {
        $request = $this->sample('Buy 5 laptops for Kandy');
        $this->actingAs($this->user('kandy.manager'));
        $this->post("/core/approvals/{$request->id}/reject", ['step' => 1])->assertSessionHasErrors('comment');
        $this->assertSame(ApprovalStatus::Pending, $request->fresh()->status);

        $this->post("/core/approvals/{$request->id}/reject", ['step' => 1, 'comment' => 'Too expensive'])->assertSessionHasNoErrors();
        $this->assertSame(ApprovalStatus::Rejected, $request->fresh()->status);
        $this->assertSame([ApprovalStatus::Rejected, ApprovalStatus::Cancelled], $request->steps()->get()->pluck('status')->all());

        $this->actingAs($this->user('kandy.storekeeper'))->get('/core/approvals?status=rejected')->assertSee($request->title);
        $this->get("/core/approvals/{$request->id}")->assertSee('Too expensive');
    }

    public function test_nobody_approves_their_own_request(): void
    {
        // Not even an administrator, who may decide everything else.
        foreach (['manager', 'admin'] as $name) {
            $user = $this->user($name);
            $request = $this->service()->submit($user, "Request of $name", ['office-manager']);
            $this->actingAs($user);
            $this->get("/core/approvals/{$request->id}")->assertOk()->assertDontSee('Your decision')->assertSee('Cancel request');
            $this->post("/core/approvals/{$request->id}/approve", ['step' => 1])->assertForbidden();
            $this->post("/core/approvals/{$request->id}/reject", ['step' => 1, 'comment' => 'x'])->assertForbidden();
            $this->assertSame(ApprovalStatus::Pending, $request->fresh()->status);
        }

        $this->expectException(ValidationException::class);
        $this->service()->submit($user, 'Mine', [$user]);
    }

    public function test_only_the_requester_cancels_a_pending_request(): void
    {
        $request = $this->sample('Repair the store room door');
        $this->actingAs($this->user('manager'))->post("/core/approvals/{$request->id}/cancel")->assertForbidden();
        $this->actingAs($this->user('storekeeper'))->post("/core/approvals/{$request->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(ApprovalStatus::Cancelled, $request->fresh()->status);
        $this->post("/core/approvals/{$request->id}/cancel")->assertSessionHasErrors('status');
        $this->assertSame(0, $this->service()->waitingFor($this->user('manager'))->count());
    }

    public function test_other_offices_and_roles_are_kept_out(): void
    {
        $request = $this->sample('Repair the store room door');
        $url = "/core/approvals/{$request->id}";

        $this->actingAs($this->user('kandy.manager'))->get('/core/approvals')->assertDontSee($request->title);
        $this->get($url)->assertForbidden();
        $this->post("$url/approve", ['step' => 1])->assertForbidden();

        $this->actingAs($this->user('kandy.storekeeper'))->get($url)->assertForbidden();
        $this->post("$url/approve", ['step' => 1])->assertForbidden();
        $this->actingAs($this->user('employee'))->get('/core/approvals')->assertForbidden();
    }

    public function test_named_approver_and_inactive_user(): void
    {
        $manager = $this->user('manager');
        $request = $this->service()->submit($this->user('storekeeper'), 'Named', [$manager], office: Office::where('code', 'GLE')->sole());

        $this->assertTrue($this->service()->canDecide($request, $manager));
        $this->assertFalse($this->service()->canDecide($request, $this->user('kandy.manager')));
        $manager->update(['is_active' => false]);
        $this->assertFalse($this->service()->canDecide($request, $manager));
    }

    public function test_module_mistakes_are_refused(): void
    {
        $storekeeper = $this->user('storekeeper');
        $subject = Office::where('code', 'GLE')->sole();
        $first = $this->service()->submit($storekeeper, 'First', ['office-manager'], $subject);

        $this->assertRefused(fn () => $this->service()->submit($storekeeper, 'Second', ['office-manager'], $subject));
        $this->assertRefused(fn () => $this->service()->submit($storekeeper, 'Bad role', ['technician']));
        $this->assertRefused(fn () => $this->service()->submit($storekeeper, 'Bad user', [$this->user('employee')]));
        $this->assertRefused(fn () => $this->service()->reject($first, $this->user('manager'), ' '));
        $this->assertRefused(fn () => $this->service()->approve($first, $this->user('technician')), AuthorizationException::class);
        $this->assertRefused(fn () => $this->service()->submit($storekeeper, 'No steps', []), InvalidArgumentException::class);
        $this->assertRefused(fn () => $this->service()->submit($storekeeper, 'No role', ['nobody']), InvalidArgumentException::class);

        // A closed request makes room for a new one.
        $this->service()->cancel($first, $storekeeper);
        $this->assertTrue($this->service()->submit($storekeeper, 'Again', ['office-manager'], $subject)->exists);
    }

    public function test_requests_made_without_the_service_can_be_decided(): void
    {
        // Member 03 creates its spare part requests like this.
        $request = ApprovalRequest::create([
            'requested_by' => $this->user('technician')->id, 'office_id' => $this->user('technician')->office_id,
            'title' => 'Spare part', 'status' => ApprovalStatus::Pending,
        ]);
        $request->steps()->create(['step_order' => 1, 'status' => ApprovalStatus::Pending, 'role_id' => Role::where('slug', 'office-manager')->sole()->id]);

        $this->actingAs($this->user('manager'))->post("/core/approvals/{$request->id}/approve", ['step' => 1])->assertSessionHasNoErrors();
        $this->assertSame(ApprovalStatus::Approved, $request->fresh()->status);
    }

    private function assertRefused(callable $action, string $exception = ValidationException::class): void
    {
        try {
            $action();
            $this->fail('This should be refused.');
        } catch (ValidationException|AuthorizationException|InvalidArgumentException $caught) {
            $this->assertInstanceOf($exception, $caught);
        }
    }
}
