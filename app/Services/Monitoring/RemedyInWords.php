<?php

namespace App\Services\Monitoring;

/**
 * What has to be done so that a reading comes back, as the person in front of the page is told it. The server's own line, with the command and the file it names,
 * stays beside it for whoever looks after the server; here stands what kind of work it is and whose. The first shape that fits speaks.
 */
final class RemedyInWords
{
    public static function of(?string $remedy): ?string
    {
        $line = trim((string) $remedy);
        $speaksOf = static fn (string $shape): bool => preg_match('~' . $shape . '~i', $line) === 1;

        return match (true) {
            $line === '' => null,
            $speaksOf('^Nothing to run') => translate('nothing_has_to_be_run_correct_the_product_in_the_stock_and_leave_its_movements'),
            $speaksOf('^Widen the range') => translate('choose_a_longer_time_and_if_nothing_comes_then_either_see_whether_the_server_does_its_tasks'),
            $speaksOf('commission') => translate('set_a_rule_of_the_commission_or_leave_this_if_none_is_reckoned_line_by_line'),
            $speaksOf('electricity price') => translate('write_the_price_of_the_electricity_into_the_settings_of_this_room'),
            $speaksOf('notify_|recipient') => translate('say_in_the_rule_who_is_to_be_told_or_set_the_address_the_shop_writes_from'),
            $speaksOf('X-Platform') => translate('the_app_has_to_say_its_name_and_version_with_every_request'),
            $speaksOf('^(Add|Emit|Increment|Register|Record which|Extend|Mirror|Count these|Report hangs|Write the history|Recording|Listen|Wrap|Only the app|A per-platform|Both tables|Set last_|Country needs|No producer)(?!.*(backup-recorded|deploy-recorded|performance_schema))|globalMiddleware|middleware|^Same wrapper|send\(\) methods|HTTP client') => translate('this_needs_new_code_give_these_lines_to_the_developer'),
            $speaksOf('BACKUP_KEY') => translate('the_owner_writes_a_key_for_the_copies_into_the_file_env_the_shop_makes_none'),
            $speaksOf('backup') => translate('let_the_script_that_makes_the_copy_report_here_when_it_is_done'),
            $speaksOf('deploy-recorded|version\.json|deployed sha|\.git\b') => translate('let_the_last_step_of_a_release_report_here'),
            $speaksOf('synthetic') => translate('name_the_pages_that_are_to_be_visited_by_themselves'),
            $speaksOf('sla') => translate('set_a_goal_for_each_service_first'),
            $speaksOf('queue:work|queue worker|supervisor') => translate('let_the_worker_of_the_waiting_tasks_run_without_a_break'),
            $speaksOf('search:reindex') => translate('have_the_index_of_the_search_written_anew'),
            $speaksOf('schedule|monitoring:|cron') => translate('the_server_has_to_do_its_tasks_every_minute_have_that_looked_at'),
            $speaksOf('migrat|database\.sql') => translate('a_step_of_the_database_is_missing_have_it_run'),
            $speaksOf('modprobe|bare metal|smartmontools|nvme|ipmi|sensors|powercap|ECC ') => translate('only_a_machine_of_its_own_has_this_gauge_a_rented_one_cannot_show_it_and_nothing_is_wrong'),
            $speaksOf('GRANT |performance_schema|my\.cnf|slow_query|INFORMATION_SCHEMA') => translate('the_database_has_to_be_allowed_to_say_how_it_works'),
            $speaksOf('maxmemory|redis') => translate('this_is_set_in_the_fast_store_of_the_server'),
            $speaksOf('fpm|nginx|apache|status page|NODE_EXPORTER') => translate('open_the_page_on_which_the_web_server_says_how_it_is_to_this_machine_only'),
            $speaksOf('APP_URL') => translate('write_the_public_address_of_the_shop_into_the_settings_of_the_server'),
            $speaksOf('mkdir|chown|chmod|file:permission|remount|writable|disk|space') => translate('the_server_cannot_write_here_give_it_the_right_and_the_room'),
            $speaksOf('apt install|pecl|extension|opcache|php\.ini|install ') => translate('a_part_is_missing_on_the_server_have_it_installed'),
            $speaksOf('\.env|config[/:]|^[A-Z_]+=') => translate('this_is_set_in_the_settings_of_the_server'),
            default => translate('give_these_lines_to_whoever_looks_after_the_server'),
        };
    }
}
