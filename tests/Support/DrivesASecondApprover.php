<?php

namespace Tests\Support;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Services\Approvals\SecondApprover;
use App\Services\Staff\AdminStepUp;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;

/**
 * Two administrators and the inbox between them: what every test of a change that waits for a second person drives (G-14).
 *
 * The approval tables are made by the SHIPPED migrations and never by hand, so what passes here passes on the tables an installation gets. The
 * second person answers through the inbox's own route, so the rule of who may decide is the real one in every test that uses this.
 */
trait DrivesASecondApprover
{
    /** What the person who asks types: the words the second person reads in the inbox. */
    protected const WHY = 'Agreed with the finance team on Monday';

    protected const PANEL_PASSWORD = 'Their#Own1Password';

    private const APPROVAL_MIGRATIONS = [
        '2027_02_22_083000_create_approval_requests_and_decisions_tables.php',
        '2027_02_22_083100_add_the_change_to_approval_requests_table.php',
    ];

    protected function buildTheApprovalTables(): void
    {
        foreach (self::APPROVAL_MIGRATIONS as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
    }

    protected function dropTheApprovalTables(): void
    {
        Schema::dropIfExists('approval_decisions');
        Schema::dropIfExists('approval_requests');
    }

    /**
     * The panel on the core schema of {@see BuildsFulfillmentSchema}: every account of it with the columns staff management writes and with one
     * password, the stand-in shell the panel's tests render in, and nothing that reaches outside.
     */
    protected function openThePanel(): void
    {
        $this->buildCoreSchema();
        $this->letTheAdministratorsIn();
    }

    /** The same, on a world whose own fixture has already built the core schema. */
    protected function letTheAdministratorsIn(): void
    {
        Schema::table('admins', static function (Blueprint $table): void {
            foreach (['phone', 'password', 'image', 'identify_type', 'identify_number'] as $column) {
                $table->string($column)->nullable();
            }
            $table->text('identify_image')->nullable();
        });
        DB::table('admins')->update(['password' => bcrypt(self::PANEL_PASSWORD), 'phone' => '0500000000']);
        // The staff lists page by the shop's own limit, and the repository's parameter is typed.
        DB::table('business_settings')->insert(['type' => 'pagination_limit', 'value' => '25']);
        $this->buildTheApprovalTables();
        $this->leaveOutWhatNeedsAnInstallation();
    }

    protected function leaveOutWhatNeedsAnInstallation(): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
        Http::preventStrayRequests();
        ToastMagic::clear();
    }

    /** An administrator of the master role beside the first one, so that one can ask and the other can answer. */
    protected function anotherMaster(string $name = 'Another master'): int
    {
        return (int) DB::table('admins')->insertGetId([
            'name' => $name, 'email' => strtolower(str_replace(' ', '-', $name)) . '@example.test', 'admin_role_id' => 1, 'status' => 1,
            'password' => bcrypt(self::PANEL_PASSWORD), 'phone' => '0500000009',
        ]);
    }

    /** The panel asks its administrators who they are again before a sensitive write, which ships off. */
    protected function askForThePasswordAgain(): void
    {
        config()->set('gcc.staff.step_up', ['enabled' => true, 'minutes' => 10, 'attempts_per_minute' => 5]);
    }

    /**
     * A setting of the shop as its own page leaves it. Nothing of the value before it is remembered: the whole-table cache goes, and so does
     * the controller an earlier request of the same test built, which a request of an installation never shares with another.
     */
    protected function theShopSets(string $setting, int|float|string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => (string) $value]);
        cache()->flush();

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }
    }

    protected function signedInAs(int $admin): static
    {
        ToastMagic::clear();

        return $this->actingAs(Admin::query()->findOrFail($admin), 'admin');
    }

    /** @return array<string, string> the proof of who is asking, as the field beside the button carries it */
    protected function theirPassword(): array
    {
        return [AdminStepUp::PASSWORD_FIELD => self::PANEL_PASSWORD];
    }

    /** @return array<string, string> why they ask, as the field beside the button carries it */
    protected function theirReason(string $words = self::WHY): array
    {
        return [SecondApprover::REASON_FIELD => $words];
    }

    protected function theLastRequest(): ?ApprovalRequest
    {
        return ApprovalRequest::query()->latest('id')->first();
    }

    protected function howManyRequests(): int
    {
        return ApprovalRequest::query()->count();
    }

    protected function approvedBy(int $admin, ?ApprovalRequest $request = null): TestResponse
    {
        return $this->answeredBy(admin: $admin, answer: 'approve', request: $request);
    }

    protected function rejectedBy(int $admin, ?ApprovalRequest $request = null): TestResponse
    {
        return $this->answeredBy(admin: $admin, answer: 'reject', request: $request);
    }

    /** The answer as the inbox posts it, through the inbox's own route. */
    private function answeredBy(int $admin, string $answer, ?ApprovalRequest $request): TestResponse
    {
        $request ??= $this->theLastRequest();
        $this->assertNotNull($request, 'there is a request to answer');

        return $this->signedInAs($admin)->post(route('admin.marketplace.approvals.' . $answer, ['id' => $request->id]), ['note' => 'read and agreed']);
    }

    /** What the panel told the person who sent a request: the sentence of its JSON answer, or its toasts. */
    protected function toldBy(TestResponse $answer): string
    {
        if (str_contains((string) $answer->headers->get('content-type'), 'json')) {
            return (string) ($answer->json('message') ?? $answer->json('error'));
        }

        return implode(' ', array_map(
            static fn (mixed $toast): string => (string) data_get($toast, 'message'),
            (array) session('laravel-toaster-magic::messages', []),
        ));
    }

    /**
     * The statements a request ran, so that a test can say what a switched-off question costs.
     *
     * @return list<string>
     */
    protected function statementsOf(callable $request): array
    {
        $statements = [];
        $listening = true;
        DB::listen(static function ($query) use (&$statements, &$listening): void {
            if ($listening) {
                $statements[] = $query->sql;
            }
        });

        $request();
        $listening = false;

        return $statements;
    }

    /**
     * What a request stored, apart from the request it opened for a second person and the line of the trail that says so.
     *
     * @param list<string> $statements
     * @return list<string>
     */
    protected function whatWasStoredBy(array $statements): array
    {
        $writes = preg_grep('/^\s*(insert|update|delete|replace)\b/i', $statements);

        return array_values(preg_grep('/\b(approval_requests|approval_decisions|audit_logs)\b/', $writes, PREG_GREP_INVERT));
    }

    /** @param list<string> $statements */
    protected function assertNoApprovalWasRead(array $statements): void
    {
        $this->assertSame([], preg_grep('/approval_(requests|decisions)/', $statements), 'with everything off nothing of the approvals is read or written');
    }
}
