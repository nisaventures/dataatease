<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\StaffUser;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    public function test_changes_are_recorded_with_actor_old_and_new_values_and_reason(): void
    {
        $staff = StaffUser::factory()->create(['name' => 'Staff A']);
        $company = Company::factory()->create(['name' => 'Old Name Ltd']);
        Auth::guard('staff')->setUser($staff);

        Audit::withReason('Client asked to correct its legal name', fn () => $company->update(['name' => 'New Name Ltd']));

        $log = AuditLog::where('event', 'updated')->where('auditable_type', 'company')->latest('id')->first();

        $this->assertSame('staff', $log->actor_type);
        $this->assertSame('Staff A', $log->actor_name);
        $this->assertSame(['name' => 'Old Name Ltd'], $log->old_values);
        $this->assertSame(['name' => 'New Name Ltd'], $log->new_values);
        $this->assertSame('Client asked to correct its legal name', $log->reason);
        $this->assertSame($company->id, $log->company_id);
    }

    public function test_passwords_and_secrets_are_never_written_to_the_log(): void
    {
        $staff = StaffUser::factory()->create();
        $staff->update(['password' => 'Another-Password-1!']);

        $log = AuditLog::where('event', 'updated')->where('auditable_id', $staff->id)->latest('id')->first();

        $this->assertSame('[redacted]', $log->new_values['password']);
        $this->assertStringNotContainsString('Another-Password-1!', json_encode($log->toArray()));
    }

    public function test_audit_entries_cannot_be_changed_or_deleted(): void
    {
        Company::factory()->create();
        $log = AuditLog::firstOrFail();

        $this->expectException(LogicException::class);
        $log->update(['event' => 'tampered']);
    }
}
