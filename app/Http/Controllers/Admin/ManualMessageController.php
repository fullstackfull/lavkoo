<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ManualWhatsAppMessageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class ManualMessageController extends Controller
{
    public function index(): View
    {
        return view('admin-views.integrations.manual-message');
    }

    public function check(Request $request): RedirectResponse
    {
        $validated = $request->validate(['phone' => ['required', 'string', 'max:30']]);

        try {
            $eligibility = app(ManualWhatsAppMessageService::class)->checkEligibility(phone: $validated['phone']);
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->route('admin.integrations.manual-message.index')->withInput()
                ->with('error', translate('the_number_could_not_be_checked_look_at_the_settings_of_the_chat_integration'));
        }

        return redirect()->route('admin.integrations.manual-message.index')->withInput()->with('eligibility', $eligibility);
    }

    public function send(Request $request): RedirectResponse
    {
        $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'conversation_id' => ['required', 'integer'],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        return redirect()->route('admin.integrations.manual-message.index')->withInput()
            ->with('error', translate('nothing_was_sent_because_sending_from_this_screen_is_not_available_yet'));
    }
}
