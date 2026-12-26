<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class FilePermissionProcess extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'file:permission';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Give the published sitemap and robots.txt the permissions of a file that others read and only its owner writes';

    private const PUBLISHED_FILES = ['sitemap.xml', 'robots.txt'];

    private const FILE_MODE = 0644;

    public function handle(): void
    {
        foreach (self::PUBLISHED_FILES as $name) {
            foreach ([public_path($name), base_path($name)] as $path) {
                if (is_file($path)) {
                    @chmod($path, self::FILE_MODE);
                }
            }
        }
    }
}
