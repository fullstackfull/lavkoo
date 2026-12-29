<?php

namespace Tests\Feature\Support;

use App\Models\Contact;
use App\Services\Support\Letters;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** A letter of the contact page: what it was answered with stays on it, an answer that did not go out stays in the form, and the list counts what lies in it. */
class ALetterKeepsEveryAnswerTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const LETTER = 1;

    private const STAFF = 71;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        Schema::dropIfExists('contacts');
        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->boolean('seen')->nullable()->default(false);
            foreach (['name', 'email', 'subject', 'message', 'mobile_number', 'feedback', 'reply'] as $column) {
                $table->text($column)->nullable();
            }
            $table->timestamps();
        });
        foreach ([['Noura', null, 0], ['Sara', '{"subject":"Re","body":"Yes."}', 0], ['Omar', null, 1]] as [$name, $reply, $seen]) {
            DB::table('contacts')->insert(['name' => $name, 'email' => "$name@world.test", 'subject' => 'A question', 'message' => 'Do you deliver?', 'reply' => $reply, 'seen' => $seen]);
        }
        DB::table('business_settings')->insert(['type' => 'company_name', 'value' => 'LAVKOO']);
        $this->mailIs(on: true);
        $this->insertStaffEmployee(self::STAFF, ['people']);
        $this->signInAsStaff(self::STAFF);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        Schema::dropIfExists('contacts');

        parent::tearDown();
    }

    public function test_a_second_answer_does_not_wipe_the_first_away(): void
    {
        Mail::shouldReceive('send')->twice();

        $this->answer(words: 'We look into it.')->assertRedirect();
        $this->answer(words: 'It comes on Friday.')->assertRedirect();

        $answers = Letters::answersOf(contact: Contact::query()->findOrFail(self::LETTER));
        $this->assertSame(['We look into it.', 'It comes on Friday.'], array_column($answers, 'body'));
        $this->assertNotNull(Letters::sentAt(answer: $answers[0]));
    }

    public function test_an_answer_of_before_is_read_as_it_was_written(): void
    {
        $answers = Letters::answersOf(contact: Contact::query()->findOrFail(2));

        $this->assertSame([['subject' => 'Re', 'body' => 'Yes.', 'at' => null]], $answers);
        $this->assertNull(Letters::sentAt(answer: $answers[0]));
        $this->assertSame([], Letters::answersOf(contact: Contact::query()->findOrFail(self::LETTER)));
    }

    public function test_an_answer_that_did_not_go_out_stays_in_the_form_and_not_on_the_letter(): void
    {
        Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('The post is closed.'));
        $this->answer(words: 'A long answer.')->assertSessionHasInput('mail_body', 'A long answer.');

        $this->mailIs(on: false);
        $this->answer(words: 'Another one.')->assertSessionHasInput('mail_body', 'Another one.');

        $this->assertNull(DB::table('contacts')->where('id', self::LETTER)->value('reply'));
    }

    public function test_a_letter_that_is_not_there_is_not_found(): void
    {
        $this->get(route('admin.contact.view', 99))->assertNotFound();
        $this->post(route('admin.contact.send-mail', 99), ['subject' => 'Re', 'mail_body' => 'Yes.'])->assertNotFound();
    }

    public function test_the_letters_are_counted_and_lie_next_to_each_other(): void
    {
        $this->assertSame(['all' => 3, 'not_replied' => 2, 'replied' => 1, 'unseen' => 2], Letters::inNumbers());
        $this->assertEquals(['newer' => 3, 'older' => 1], Letters::beside(contact: Contact::query()->findOrFail(2)));
        $this->assertEquals(['newer' => null, 'older' => 2], Letters::beside(contact: Contact::query()->findOrFail(3)));
    }

    public function test_the_filter_holds_to_what_was_searched_and_counts_every_page(): void
    {
        $this->postJson(route('admin.contact.filter'), ['status' => 'not_replied'])->assertOk()->assertJsonPath('count', 2);
        $answer = $this->postJson(route('admin.contact.filter'), ['status' => 'not_replied', 'searchValue' => 'Omar'])->assertOk()->assertJsonPath('count', 1);

        $this->assertStringContainsString('Omar', $answer->json('view'));
        $this->assertStringNotContainsString('Noura', $answer->json('view'));
    }

    public function test_a_letter_is_found_by_the_words_that_stand_in_it(): void
    {
        DB::table('contacts')->where('id', self::LETTER)->update(['subject' => 'A broken jar', 'message' => 'The serum leaked.']);

        foreach (['broken jar', 'serum'] as $words) {
            $this->postJson(route('admin.contact.filter'), ['searchValue' => $words])->assertOk()->assertJsonPath('count', 1);
        }
        $this->postJson(route('admin.contact.filter'), ['searchValue' => 'nobody wrote this'])->assertOk()->assertJsonPath('count', 0);
    }

    private function answer(string $words): TestResponse
    {
        return $this->from(route('admin.contact.view', self::LETTER))->post(route('admin.contact.send-mail', self::LETTER), ['subject' => 'Re: A question', 'mail_body' => $words]);
    }

    private function mailIs(bool $on): void
    {
        DB::table('business_settings')->whereIn('type', ['mail_config', 'mail_config_sendgrid'])->delete();
        DB::table('business_settings')->insert([['type' => 'mail_config', 'value' => json_encode(['status' => (int) $on])], ['type' => 'mail_config_sendgrid', 'value' => json_encode(['status' => 0])]]);
        cache()->flush();
    }
}
