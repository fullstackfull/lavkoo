<?php

namespace Lavkoo\Validation\Readers;

use App\Console\ScheduleDefinition;
use App\Enums\EmailTemplateKey;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\PushNotificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Event;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Tree;
use ReflectionFunction;

/** What runs without a page: the clock, the queue, the console, and what is said to people by mail and on their phones. */
final class Background
{
    public function __construct(private readonly Tree $tree)
    {
    }

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        return array_merge($this->schedule(), $this->commands(), $this->jobs(), $this->events(), $this->mail(), $this->notifications());
    }

    /** @return list<array<string, mixed>> */
    private function schedule(): array
    {
        $schedule = new Schedule();
        ScheduleDefinition::define($schedule);
        $features = [];
        foreach ($schedule->events() as $event) {
            $command = trim((string) preg_replace(['/^.*artisan[\'"]?\s+/', '/\s*>.*$/'], '', (string) $event->command)) ?: (string) $event->description;
            $features[] = $this->feature('schedule', $command . ' @ ' . $event->expression, $command, 'app/Console/ScheduleDefinition.php', ['when' => $event->expression, 'role' => 'the clock']);
        }
        preg_match_all('/->(?:command|call|job)\(\s*[\'"]([^\'"]+)[\'"]/', $this->tree->code('app/Console/ScheduleDefinition.php'), $written);
        $listed = implode("\n", array_column($features, 'key'));
        foreach (array_unique($written[1]) as $command) {
            if (!str_contains($listed, $command)) {
                $features[] = $this->feature('schedule', $command . ' @ while its switch is on', $command, 'app/Console/ScheduleDefinition.php', ['when' => 'while its switch is on', 'role' => 'the clock', 'needs' => 'its switch turned on']);
            }
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function commands(): array
    {
        $features = [];
        foreach (app(Kernel::class)->all() as $name => $command) {
            $class = $command::class;
            if (!preg_match('/^(App|Modules)\\\\/', $class)) {
                continue;
            }
            $features[] = $this->feature('command', $name, $name . ': ' . rtrim((string) $command->getDescription(), '.'), str_replace(['App\\', 'Modules\\', '\\'], ['app/', 'Modules/', '/'], $class) . '.php', ['role' => 'whoever runs the server']);
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function jobs(): array
    {
        $features = [];
        foreach (array_merge($this->tree->files('app', '.php'), $this->tree->files('Modules', '.php')) as $file) {
            $code = $this->tree->code($file);
            if (preg_match('/^(?:final |readonly )*class (\w+)[^{]*\bShouldQueue\b/m', $code, $class)) {
                $features[] = $this->feature('job', $file, Feature::words((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $class[1])), $file, ['role' => 'the queue']);
            }
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function events(): array
    {
        $features = [];
        foreach ($this->tree->files('app/Events', '.php') as $file) {
            $class = 'App\\Events\\' . str_replace(['app/Events/', '/', '.php'], ['', '\\', ''], $file);
            $listeners = [];
            foreach (Event::getRawListeners()[$class] ?? [] as $listener) {
                $listeners[] = is_string($listener) ? class_basename(strtok($listener, '@')) : (is_array($listener) ? class_basename($listener[0]) : (new ReflectionFunction($listener))->getName());
            }
            $features[] = $this->feature('event', $file, Feature::words((string) preg_replace('/(?<!^)[A-Z]/', ' $0', basename($file, 'Event.php'))), $file, ['listeners' => $listeners]);
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function mail(): array
    {
        $features = [];
        foreach (['ADMIN' => 'employee', 'VENDOR' => 'shop owner or staff', 'CUSTOMER' => 'customer', 'DELIVERY_MAN' => 'courier'] as $reader => $role) {
            foreach (constant(EmailTemplateKey::class . "::{$reader}_EMAIL_LIST") as $template) {
                $who = strtolower($reader);
                $features[] = $this->feature('mail', "$who $template", Feature::words("mail to $who: " . str_replace('-', ' ', $template)), 'app/Enums/EmailTemplateKey.php', ['role' => $role, 'market' => Feature::EACH_MARKET, 'needs' => 'a mail account']);
            }
        }
        foreach ($this->tree->files('app/Mail', '.php') as $file) {
            $features[] = $this->feature('mail', $file, Feature::words((string) preg_replace('/(?<!^)[A-Z]/', ' $0', basename($file, '.php'))), $file, ['market' => Feature::EACH_MARKET, 'needs' => 'a mail account']);
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function notifications(): array
    {
        $features = [];
        foreach (['customer' => 'customer', 'seller' => 'shop owner or staff', 'delivery_man' => 'courier'] as $reader => $role) {
            foreach (app(PushNotificationService::class)->getMessageKeyData($reader) as $key) {
                $features[] = $this->feature('notification', "push $reader $key", Feature::words("to $reader: $key"), 'app/Services/PushNotificationService.php', [
                    'role' => $role, 'market' => Feature::EACH_MARKET, 'needs' => 'a Firebase project of the test installation',
                    'untestable' => str_starts_with($key, 'auction_') ? 'The Auction add-on is not in the repository' : '',
                ]);
            }
        }
        foreach (NotificationTypeRegistry::all() as $channel => $types) {
            foreach ($types as $type => $class) {
                $features[] = $this->feature('notification', "$channel type $type", Feature::words("$channel: $type"), 'app/Services/Notification/NotificationTypeRegistry.php', ['class' => $class, 'market' => Feature::EACH_MARKET]);
            }
        }

        return $features;
    }

    /**
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private function feature(string $kind, string $key, string $name, string $source, array $facts): array
    {
        return Feature::of(kind: $kind, surface: 'platform', key: $key, name: $name, source: $source, facts: $facts + ['market' => Feature::PLATFORM]);
    }
}
