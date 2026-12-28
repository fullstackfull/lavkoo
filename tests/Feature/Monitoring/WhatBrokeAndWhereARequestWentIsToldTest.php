<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\FaultInWords;
use App\Services\Monitoring\InWords;
use App\Services\Monitoring\Panels\ApisPanel;
use App\Services\Monitoring\Support\FlightPath;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The error page says what broke in words and never invents them for an exception it does not know; the trace page draws a request as an arc whose width is its time. */
class WhatBrokeAndWhereARequestWentIsToldTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        clearWebConfigCacheKeys();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_settings');
        clearWebConfigCacheKeys();
        parent::tearDown();
    }

    public function test_a_known_exception_is_said_in_words_and_an_unknown_one_keeps_its_name(): void
    {
        $this->assertSame(translate('the_database_refused'), FaultInWords::of(exception: QueryException::class));
        $this->assertSame(translate('the_code_stumbled'), FaultInWords::of(exception: 'TypeError'));
        $this->assertSame('StockLedgerException', FaultInWords::of(exception: 'App\Exceptions\StockLedgerException'));
        $this->assertSame(translate('something_broke'), FaultInWords::of(exception: null));
    }

    public function test_a_time_shorter_than_a_second_is_never_said_as_no_time(): void
    {
        $this->assertSame(InWords::took(milliseconds: 300), InWords::lasting(seconds: .3));
        $this->assertSame(countOf(of: 'second', count: 0), InWords::lasting(seconds: 0));
        $this->assertSame(InWords::counted(of: 'second', count: 1), InWords::lasting(seconds: 1.2));
    }

    public function test_a_moment_of_a_request_stands_at_its_share_of_the_way(): void
    {
        $this->assertSame([3.0, 88.0], FlightPath::at(percent: 0));
        $this->assertSame([97.0, 88.0], FlightPath::at(percent: 100));
        $this->assertSame([50.0, 22.0], FlightPath::at(percent: 50));
        $this->assertSame(FlightPath::at(percent: 100), FlightPath::at(percent: 260), 'a step that ended after the answer stays on the field');
    }

    public function test_two_pieces_of_the_way_meet_where_one_ends_and_the_other_begins(): void
    {
        $first = explode(' ', FlightPath::between(from: 0, to: 30));
        $second = explode(' ', FlightPath::between(from: 30, to: 100));

        $this->assertSame(end($first), $second[0]);
        $this->assertSame('3,88', $first[0]);
        $this->assertSame('97,88', end($second));
    }

    public function test_a_figure_nobody_measured_is_no_figure_and_never_a_fault(): void
    {
        $this->assertNull(InWords::figure(value: null));
        $this->assertSame('0', InWords::figure(value: 0));
    }

    public function test_two_of_a_thing_is_a_word_of_its_own(): void
    {
        session()->put('local', 'sa');
        $this->assertSame('ساعتين', InWords::lasting(seconds: 7200));
        $this->assertSame('مرتين', InWords::counted(of: 'time', count: 2));
        $this->assertSame(countOf(of: 'hour', count: 3), InWords::lasting(seconds: 10800));
    }

    public function test_the_room_of_the_doors_opens_while_nothing_is_counted(): void
    {
        $panel = app(ApisPanel::class)->data(range: '1h', request: request());
        $this->assertNotEmpty($panel['versions']['rows']);
        // What the panel answers once the measurements stop arriving: the versions of the manual, and no figure for any of them.
        $panel['versions']['measured'] = false;
        $panel['versions']['rows'] = array_map(
            static fn (array $row): array => array_replace($row, array_fill_keys(['endpoints_called', 'endpoints_called_undocumented', 'endpoints_silent', 'hits', 'errors', 'client_errors', 'timeouts', 'share'], null)),
            $panel['versions']['rows'],
        );

        $this->view('admin-views.monitoring.sections.apis', ['panel' => $panel, 'range' => '1h'])
            ->assertSee(translate('every_version_in_figures'));
    }

    public function test_an_empty_time_offers_the_next_longer_one(): void
    {
        $this->blade('<x-mon.sky range="1h" :points="[]" name="requests" empty="nothing" />')
            ->assertSee('nothing')->assertSee('range=24h', escape: false);
        $this->blade('<x-mon.sky range="90d" :points="[]" name="requests" />')->assertDontSee('range=', escape: false);
    }
}
