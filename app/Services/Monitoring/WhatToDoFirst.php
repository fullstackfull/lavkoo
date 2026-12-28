<?php

namespace App\Services\Monitoring;

/** A signal that is not well, as a sentence about the shop and what it means for the people in it. */
final class WhatToDoFirst
{
    /**
     * @param  array<string, mixed>  $item  one of the things OverviewPanel says need attention
     * @return array{0: string, 1: string} the sentence, and what follows from it
     */
    public static function of(array $item): array
    {
        if ($item['severity'] === 'info') {
            return [strtr(translate(':signal_is_not_measured'), [':signal' => translate($item['title'])]), translate('so_nobody_would_be_told_if_something_were_wrong_with_it')];
        }

        $value = $item['value'] ?? null;
        $said = static fn (string $sentence, ?string $figure): string => strtr($sentence, [':figure' => $figure ?? '']);

        return match ($item['signal'] ?? null) {
            'availability' => [$said(translate('only_:figure_of_the_requests_succeed'), InWords::share(percent: $value)), translate('customers_see_an_error_page_instead_of_the_shop')],
            'latency' => [$said(translate('the_slowest_pages_take_:figure'), InWords::took(milliseconds: $value)), translate('a_customer_who_waits_leaves')],
            'database' => [$said(translate('the_database_answers_after_:figure'), InWords::took(milliseconds: $value)), translate('every_page_waits_for_it')],
            'cpu' => [$said(translate('the_processor_is_:figure_busy'), InWords::share(percent: $value)), translate('everything_the_shop_does_takes_longer_until_it_is_free_again')],
            'memory' => [$said(translate('the_memory_is_:figure_full'), InWords::share(percent: $value)), translate('when_it_is_full_the_server_ends_programs_to_go_on')],
            'disk' => [$said(translate('the_disk_is_:figure_full'), InWords::share(percent: $value)), translate('when_it_is_full_no_order_and_no_picture_can_be_saved')],
            'queue' => [$said(translate('the_first_in_the_queue_has_waited_for_:figure'), $value === null ? null : InWords::lasting(seconds: $value)), translate('letters_and_messages_to_customers_wait_with_it')],
            'scheduler' => $value > 0
                ? [$said(translate('tasks_that_did_not_run_as_planned_:figure'), InWords::figure(value: $value)), translate('reminders_reports_and_clean_ups_belong_to_them')]
                : [translate('the_planned_tasks_no_longer_run'), translate('reminders_reports_and_clean_ups_belong_to_them')],
            'redis' => [$said(translate('the_fast_memory_answers_after_:figure'), InWords::took(milliseconds: $value)), translate('every_page_waits_for_it')],
            'dependencies' => [$said(translate(':figure_of_the_calls_to_other_services_fail'), InWords::share(percent: $value)), translate('payment_shipping_and_messages_go_through_them')],
            'errors' => [$said(translate('errors_nobody_solved_yet_:figure'), InWords::figure(value: $value ?? 0)), translate('each_of_them_was_seen_within_the_last_hour')],
            'ssl' => [$said(translate('the_certificate_ends_in_:figure'), InWords::counted(of: 'day', count: (int) $value)), translate('after_that_browsers_warn_every_visitor')],
            default => [translate($item['title']), $item['detail'] ?? ''],
        };
    }
}
