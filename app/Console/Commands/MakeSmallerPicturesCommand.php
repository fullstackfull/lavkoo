<?php

namespace App\Console\Commands;

use App\Services\Media\UploadedPictures;
use Illuminate\Console\Command;

/** Makes the smaller copies of the pictures that were uploaded before there were any, a part of them each time. The pictures themselves are not touched. */
class MakeSmallerPicturesCommand extends Command
{
    protected $signature = 'pictures:sizes {--most=1500 : how many pictures one run looks after}';

    protected $description = 'Make the smaller copies of uploaded pictures that phones are served';

    public function handle(UploadedPictures $pictures): int
    {
        $made = $left = 0;
        foreach ($pictures->waiting() as $path) {
            if ($made + $left >= max(1, (int) $this->option('most'))) {
                break;
            }
            if (!$pictures->hasRoom()) {
                $this->warn('The disk is nearly full, so no more copies are made.');
                break;
            }
            $pictures->make(path: $path) ? $made++ : $left++;
        }
        $this->info("{$made} pictures have their smaller copies now, {$left} could not be opened.");

        return self::SUCCESS;
    }
}
