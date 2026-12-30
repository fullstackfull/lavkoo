<?php

namespace App\Services\Monitoring;

/** What the diary of the house wrote down, as a person tells it: the diary keeps English titles for whoever looks after the server. */
final class EventsInWords
{
    /** @var array<string, array{0: string, 1: string}> the kinds of events: what they are called and the picture that stands for them */
    private const KINDS = [
        EventLog::DEPLOY => ['a_new_version_of_the_shop', 'upload'],
        EventLog::INCIDENT => ['an_incident', 'alert'],
        EventLog::ALERT => ['a_bell_that_rang', 'bell'],
        EventLog::SCHEDULER => ['a_task_that_failed', 'calendar'],
        EventLog::CHECK => ['a_check_from_outside', 'scan'],
        EventLog::BACKUP => ['a_backup_copy', 'copy'],
        EventLog::CONFIG => ['a_changed_setting', 'sliders'],
        EventLog::ANNOTATION => ['a_note_somebody_wrote', 'edit'],
    ];

    /** @var array<string, string> titles that say everything already */
    private const WHOLE = [
        'Alert rules installed' => 'the_bells_of_the_shop_were_hung',
        'Monitoring settings changed' => 'the_settings_of_the_monitoring_were_changed',
        'Synthetic journey added' => 'a_visitor_was_sent_on_a_walk',
        'Synthetic journey removed' => 'a_visitor_was_called_back',
        'Backup restore test passed' => 'a_copy_was_tried_back_and_worked',
        'Backup restore test failed' => 'a_copy_was_tried_back_and_did_not_work',
    ];

    /** @var array<string, string> a pattern of the title => the sentence it becomes, with what the pattern caught in the place of :name */
    private const SAID = [
        '/^\S+ opened — (?<rule>.+)$/u' => 'an_incident_began_:name',
        '/^\S+ resolved — (?<rule>.+)$/u' => 'an_incident_is_over_:name',
        '/^Incident #(?<name>\d+) acknowledged$/' => 'somebody_took_incident_:name',
        '/^Incident #(?<name>\d+) noted$/' => 'a_note_was_written_on_incident_:name',
        '/^Incident #(?<name>\d+) cause recorded$/' => 'the_cause_of_incident_:name_was_written_down',
        '/^Incident #(?<name>\d+) resolved$/' => 'incident_:name_was_closed_by_hand',
        '/^(?<rule>.+) — critical$/u' => 'a_bell_rang_loudly_:name',
        '/^(?<rule>.+) — warning$/u' => 'a_bell_rang_softly_:name',
        '/^(?<rule>.+) — recovered$/u' => 'a_bell_went_quiet_:name',
        '/^Alert rule created: (?<name>.+)$/' => 'a_bell_was_hung_:name',
        '/^Alert rule changed: (?<name>.+)$/' => 'a_bell_was_changed_:name',
        '/^Alert rule enabled: (?<name>.+)$/' => 'a_bell_may_ring_again_:name',
        '/^Alert rule silenced: (?<name>.+)$/' => 'a_bell_was_silenced_:name',
        '/^Alert rule deleted: (?<name>.+)$/' => 'a_bell_was_taken_down_:name',
        '/^Scheduled task failed: (?<task>.+)$/' => 'a_planned_task_failed_:name',
        '/^Synthetic journey defined: (?<name>.+)$/' => 'a_visitor_was_sent_on_a_walk_:name',
        '/^Synthetic journey removed: (?<name>.+)$/' => 'a_visitor_was_called_back_:name',
        '/^Large export: (?<name>.+)$/' => 'an_unusually_long_list_was_taken_:name',
        '/^Deployed (?<name>.+)$/' => 'version_:name_was_put_in_place',
        '/^(?<copy>\w+) backup success$/' => 'a_backup_copy_was_made_:name',
        '/^(?<copy>\w+) backup (failed|failure)$/' => 'a_backup_copy_failed_:name',
        '/^(?<copy>\w+) backup \w+$/' => 'a_backup_copy_is_under_way_:name',
        '/^(?<name>.+) is failing$/' => 'a_check_does_not_succeed_:name',
        '/^(?<name>.+) recovered$/' => 'a_check_succeeds_again_:name',
    ];

    /** What the kind of an event is called; one this build does not know keeps the name it was given. */
    public static function kind(string $kind): string
    {
        return isset(self::KINDS[$kind]) ? translate(self::KINDS[$kind][0]) : $kind;
    }

    public static function icon(string $kind): string
    {
        return self::KINDS[$kind][1] ?? 'info';
    }

    public static function loudness(string $severity): string
    {
        return match ($severity) {
            EventLog::CRITICAL => translate('it_was_grave'),
            'major', EventLog::WARNING => translate('it_wants_attention'),
            EventLog::SUCCESS => translate('it_went_well'),
            EventLog::INFO, 'minor' => translate('only_to_know'),
            default => $severity,
        };
    }

    /** The title as a sentence. What somebody wrote by hand, and what no pattern knows, stays as it was written. */
    public static function said(string $title): string
    {
        if (isset(self::WHOLE[$title])) {
            return translate(self::WHOLE[$title]);
        }
        foreach (self::SAID as $pattern => $sentence) {
            if (preg_match($pattern, $title, $parts)) {
                return strtr(translate($sentence), [':name' => self::named(parts: $parts)]);
            }
        }

        return $title;
    }

    /** @param  array<string, string>  $parts */
    private static function named(array $parts): string
    {
        return match (true) {
            isset($parts['rule']) => AlarmsInWords::title(title: $parts['rule'])[0],
            isset($parts['task']) => ScheduleInWords::name(task: $parts['task']) ?? $parts['task'],
            isset($parts['copy']) => self::copy(kind: strtolower($parts['copy'])),
            default => $parts['name'],
        };
    }

    /** What a backup copy holds. */
    public static function copy(string $kind): string
    {
        return match ($kind) {
            'database' => translate('copy_of_the_database'),
            'files' => translate('copy_of_the_files'),
            default => $kind,
        };
    }

    /** The part of the house an incident touched. */
    public static function place(string $service): string
    {
        return match ($service) {
            'application' => translate('the_pages_of_the_shop'),
            'server' => translate('the_server'),
            'database' => translate('the_database'),
            'queue' => translate('the_queue_of_work'),
            'cache' => translate('the_fast_memory'),
            'scheduler' => translate('the_planned_tasks'),
            'redis' => translate('the_fast_memory'),
            'ssl' => translate('the_certificate_of_the_address'),
            'storage' => translate('the_room_for_files'),
            'backup' => translate('the_backup_copies'),
            'installation' => translate('how_this_server_is_set_up'),
            'maps' => translate('the_search_for_an_address_on_the_map'),
            'availability' => translate('whether_the_shop_can_be_reached'),
            'unknown' => translate('an_unknown_part'),
            default => $service,
        };
    }
}
