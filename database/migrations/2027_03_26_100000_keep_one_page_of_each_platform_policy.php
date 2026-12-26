<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An old update could write a policy page of the platform twice, and opening the list of the pages deleted the later ones. The list deletes nothing any more.
 *
 * The first page of an address is the one customers have always been shown, and it stays as it is. A later one with the same text is deleted; one whose text
 * differs was written by somebody and is kept, unpublished and under an address of its own, for the staff to read and to delete.
 */
return new class extends Migration {
    private const ADDRESSES = ['about-us', 'terms-and-conditions', 'privacy-policy', 'refund-policy', 'return-policy', 'cancellation-policy', 'shipping-policy'];

    public function up(): void
    {
        if (!Schema::hasTable('business_pages')) {
            return;
        }

        foreach (self::ADDRESSES as $address) {
            $pages = DB::table('business_pages')->where('slug', $address)->orderBy('id')->get(['id', 'description']);
            foreach ($pages->skip(1) as $later) {
                $row = DB::table('business_pages')->where('id', $later->id);
                if (trim((string) $later->description) === '' || $later->description === $pages->first()->description) {
                    $row->delete();
                } else {
                    $row->update(['slug' => "$address-copy-$later->id", 'status' => 0, 'default_status' => 0]);
                }
            }
        }
    }

    /** Which pages stood twice is not known any more. */
    public function down(): void
    {
    }
};
