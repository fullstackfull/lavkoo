<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Models\DirectFile;
use App\Models\DirectParcel;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Providers\Mylerz\MylerzAccount;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fulfillment\Aramex\AramexTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\OpensPanelPages;

/** The parcels that wait go out to the person who asks and are kept nowhere; what comes back is looked at first and taken once. */
class MylerzsFilesAreCarriedByHandTest extends AramexTestCase
{
    use BuildsAdminEmployees;
    use OpensPanelPages;

    private MylerzAccount $byHand;

    private DirectParcel $parcel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePanel();
        Http::preventStrayRequests();
        $this->byHand = $this->mylerzAccount(open: [CarrierOperation::BookParcel, CarrierRole::DeliveryInside, CarrierRole::CashAtTheDoor, CarrierRole::Tracking]);
        $this->parcel = $this->directParcel($this->orderOf([1 => [1, 400.0]]), $this->byHand->config);
    }

    public function test_the_waiting_parcels_are_handed_over_and_no_copy_stays(): void
    {
        $before = glob(sys_get_temp_dir() . '/*.{csv,xlsx}', GLOB_BRACE);
        $this->get($this->at(''))->assertOk()->assertSee(translate('download_as_excel'));
        $file = $this->post($this->at('.waiting'), ['as' => 'csv'])->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString($this->parcel->reference, $file->getContent());
        $this->assertStringContainsString('no-store', (string) $file->headers->get('Cache-Control'));
        $this->assertSame($before, glob(sys_get_temp_dir() . '/*.{csv,xlsx}', GLOB_BRACE));
        $this->assertStringStartsWith('PK', $this->post($this->at('.empty', ['steps']))->assertOk()->getContent());
    }

    public function test_a_parcel_is_in_one_file_and_a_lost_file_is_given_again(): void
    {
        $this->post($this->at('.waiting'), ['as' => 'csv'])->assertOk();

        $this->post($this->at('.waiting'), ['as' => 'csv'])->assertRedirect();
        $this->get($this->at(''))->assertOk()->assertDontSee(translate('download_as_excel'))->assertSee(translate('i_lost_the_file_give_it_again'));
        $this->assertStringContainsString($this->parcel->reference, $this->post($this->at('.waiting'), ['as' => 'csv', 'lost' => 1])->assertOk()->getContent());
        $this->assertStringStartsWith('PK', $this->post($this->at('.waiting'), ['as' => 'xlsx', 'lost' => 1])->assertOk()->getContent());
    }

    public function test_a_file_is_looked_at_first_and_taken_once(): void
    {
        $sheet = UploadedFile::fake()->createWithContent('back.csv', "reference,waybill_number\n{$this->parcel->reference},00123\nELSEWHERE,9\n");
        $answer = $this->post($this->at('.look', ['waybills']), ['waybills' => $sheet]);
        $file = DirectFile::sole();
        $answer->assertRedirect($this->at('.file', [$file->id]));
        $this->assertNull($this->parcel->refresh()->waybill_number);

        $this->get($this->at('.file', [$file->id]))->assertOk()->assertSee('00123')->assertSee(translate('direct_row_unknown_parcel'))->assertSee(translate('take_the_new_lines'));
        $this->post($this->at('.take', [$file->id]))->assertRedirect();
        $this->post($this->at('.take', [$file->id]))->assertRedirect();
        $this->assertSame(['00123', 1], [$this->parcel->refresh()->waybill_number, $file->refresh()->rows_taken]);
        $this->get($this->at('.file', [$file->id]))->assertOk()->assertDontSee(translate('take_the_new_lines'));
        $this->get($this->at(''))->assertOk()->assertSee('back.csv');
        Http::assertNothingSent();
    }

    public function test_a_file_that_is_none_is_refused_in_words(): void
    {
        $this->post($this->at('.look', ['steps']), ['steps' => UploadedFile::fake()->createWithContent('x.csv', "a,b\n1,2\n")])->assertRedirect();
        $this->assertSame(0, DirectFile::count());
        $this->post(str_replace('/steps', '/statement', $this->at('.look', ['steps'])))->assertNotFound();
    }

    public function test_the_file_of_one_account_is_not_opened_or_taken_under_another(): void
    {
        $this->post($this->at('.look', ['waybills']), ['waybills' => UploadedFile::fake()->createWithContent('back.csv', "reference,waybill_number\n{$this->parcel->reference},00123\n")]);
        $file = DirectFile::sole();
        $other = $this->mylerzAccount(open: [], name: 'another')->config->accountId;

        $this->get(route('admin.fulfillment-providers.who-ships.files.file', ['mylerz', $other, $file->id]))->assertNotFound();
        $this->post(route('admin.fulfillment-providers.who-ships.files.take', ['mylerz', $other, $file->id]))->assertNotFound();
        $this->assertNull($this->parcel->refresh()->waybill_number);
    }

    public function test_addresses_are_given_only_to_whoever_may_book(): void
    {
        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Accounts->value]), 'admin');

        $this->get($this->at(''))->assertOk()->assertDontSee(translate('download_as_excel'));
        $this->post($this->at('.waiting'), ['as' => 'csv'])->assertRedirect(route('admin.fulfillment-providers.index'));
    }

    /** @param list<int|string> $more */
    private function at(string $step, array $more = []): string
    {
        return route('admin.fulfillment-providers.who-ships.files' . $step, ['mylerz', $this->byHand->config->accountId, ...$more]);
    }
}
