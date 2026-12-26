<?php

namespace App\Console\Commands\TestWorld;

use Database\Seeders\TestWorld\TestWorldBuilder;
use Illuminate\Console\Command;
use RuntimeException;

/** Takes the shops, goods, customers and sales out of the declared test database again. The platform, its markets and their settings stay. */
class WorldEmptyCommand extends Command
{
    protected $signature = 'world:empty {--yes : Do it without asking}';

    protected $description = 'Empties the declared test database of everything that was done in it';

    public function handle(TestWorldBuilder $builder): int
    {
        if (!$this->option('yes') && !$this->confirm('Every order, customer, seller and product of the test world is deleted. Go on?')) {
            return self::FAILURE;
        }

        try {
            $this->info("{$builder->empty()} tables emptied.");
        } catch (RuntimeException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
