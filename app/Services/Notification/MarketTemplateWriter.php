<?php

namespace App\Services\Notification;

use App\Models\EmailTemplate;
use App\Models\Translation;
use App\Traits\FileManagerTrait;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * The WRITE path of a market's own e-mail template (I1-03), which is what the override column lacked.
 *
 * {@see MarketEmailTemplate} reads a market's template and `2027_01_11_100000` makes a place to put one; until this, nothing in the
 * application could create one, so the column was reachable from a database client and from nowhere else. This is the half that makes it
 * usable: the market chooser on the e-mail template screen writes through here, and nothing else writes the column.
 *
 * **A market's template is a COPY of the platform's, made the first time that market is saved.** The push side writes one string per
 * message and can leave the rest to the platform; a template is five translated fields, a design, a button, its link and three images,
 * and the resolver reads a market's template WHOLE -- so a market's row that started empty would send a blank subject under a blank
 * footer. It therefore starts as what that market is sent today, and the operator edits from there. Opening the market's tab creates
 * nothing: only a save does.
 *
 * **The copy is a copy, files included.** The platform's images are copied byte for byte into files of the market's own
 * ({@see FileManagerTrait::copyStoredFile}), because two rows that point at one file mean the market's e-mail loses its artwork the day
 * the platform replaces it -- `FileManagerTrait::update()` deletes the file it replaces. The platform's translations are copied too, so a
 * market that has just been given a template still writes to every recipient in their own language rather than falling back to English
 * on the day it is created.
 *
 * **It writes one market and never the platform.** Every statement here carries the market, and the platform's rows are reached by
 * {@see MarketEmailTemplate::thePlatformsOwnRow()}, which this never passes.
 */
#[Singleton]
final class MarketTemplateWriter
{
    use FileManagerTrait;

    /** The image columns of a template, and the directory their files live in. */
    private const IMAGE_FILES = ['image', 'logo', 'banner_image'];

    private const DIRECTORY = 'email-template/';

    public function __construct(private readonly MarketChooser $chooser, private readonly MarketEmailTemplate $resolver)
    {
    }

    /**
     * The markets this screen offers, empty while the mechanism is unavailable.
     *
     * @return list<string>
     */
    public function choices(): array
    {
        return $this->chooser->choices($this->resolver);
    }

    /** The market this request is editing, or null for the platform's own template, which is the screen as it has always been. */
    public function chosen(mixed $asked): ?string
    {
        return $this->chooser->chosen($asked, $this->resolver);
    }

    /** Whether the form named a market at all, whatever this employee may do with it. See {@see MarketChooser::namesAMarket()}. */
    public function namesAMarket(mixed $asked): bool
    {
        return $this->chooser->namesAMarket($asked);
    }

    /** One market's own template, or null while that market has none and follows the platform's. */
    public function rowFor(string $market, string $templateName, string $userType): ?EmailTemplate
    {
        return EmailTemplate::query()
            ->where('template_name', $templateName)
            ->where('user_type', $userType)
            ->where(MarketEmailTemplate::COLUMN, $market)
            ->orderBy('id')
            ->first();
    }

    /**
     * The market's own template, made from the platform's if this market has none yet.
     *
     * The two statements are one action: a row created without its market would be a SECOND platform row, read by every market, which is
     * the worst shape a failure here could take. `storefront_country` is not on the model's fillable list -- nothing but this writes it --
     * so the row is created through the model, which runs its events and stores the disks of its new files, and the market is then set by
     * the query builder.
     */
    public function openedFor(string $market, EmailTemplate $platform): EmailTemplate
    {
        $own = $this->rowFor(market: $market, templateName: (string) $platform->template_name, userType: (string) $platform->user_type);

        if ($own !== null) {
            return $own;
        }

        return DB::transaction(function () use ($market, $platform): EmailTemplate {
            $made = $this->copyOf($platform);
            $made->save();
            EmailTemplate::query()->whereKey($made->id)->update([MarketEmailTemplate::COLUMN => $market]);
            $this->copyTheTranslationsOf(source: $platform, into: $made);

            return $made->refresh();
        });
    }

    /** Takes one market's template away, with its translations and the image files that are its own, so it follows the platform again. */
    public function forget(string $market, string $templateName, string $userType): void
    {
        $own = $this->rowFor(market: $market, templateName: $templateName, userType: $userType);

        if ($own === null) {
            return;
        }

        $files = array_values(array_filter(array_map(
            static fn (string $column): ?string => is_string($own->getAttributes()[$column] ?? null) ? $own->getAttributes()[$column] : null,
            self::IMAGE_FILES,
        )));

        DB::transaction(static function () use ($own): void {
            Translation::query()
                ->where('translationable_type', EmailTemplate::class)
                ->where('translationable_id', $own->id)
                ->delete();
            DB::table('storages')->where('data_type', EmailTemplate::class)->where('data_id', $own->id)->delete();
            $own->delete();
        });

        foreach ($files as $file) {
            $this->delete(filePath: self::DIRECTORY . $file);
        }
    }

    /**
     * The market's first row, unsaved: the platform's own columns, with each image replaced by a file of the market's own.
     *
     * `replicate()` rather than a hand-written column list, because a column added to this table later belongs to a market's copy too and
     * nobody would remember to add it here -- and because it carries the stored values as they are stored, where `create()` would encode
     * an already-encoded `pages`, `social_media` or `hide_field` a second time.
     */
    private function copyOf(EmailTemplate $platform): EmailTemplate
    {
        $copy = $platform->replicate();

        foreach (self::IMAGE_FILES as $column) {
            $name = $platform->getAttributes()[$column] ?? null;
            $copied = $this->copyStoredFile(
                dir: self::DIRECTORY,
                fileName: is_string($name) ? $name : null,
                storageType: $this->diskOf(template: $platform, column: $column),
            );
            $copy->setAttribute($column, $copied['name'] ?? null);
        }

        return $copy;
    }

    /** The disk the platform's row remembers one of its files on, as its `storages` row records it. */
    private function diskOf(EmailTemplate $template, string $column): ?string
    {
        $disk = DB::table('storages')
            ->where('data_type', EmailTemplate::class)
            ->where('data_id', $template->id)
            ->where('key', $column)
            ->value('value');

        return is_string($disk) && $disk !== '' ? $disk : null;
    }

    /** The source's translations, as rows of the copy's own: a market given a template still writes in every language it already did. */
    private function copyTheTranslationsOf(EmailTemplate $source, EmailTemplate $into): void
    {
        foreach (Translation::query()->where('translationable_type', EmailTemplate::class)->where('translationable_id', $source->id)->get() as $translation) {
            Translation::query()->create([
                'translationable_type' => EmailTemplate::class,
                'translationable_id' => $into->id,
                'locale' => $translation->locale,
                'key' => $translation->key,
                'value' => $translation->value,
            ]);
        }
    }
}
