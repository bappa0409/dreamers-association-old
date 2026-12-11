<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Models\MemberNominee;
use App\Models\Notice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Copy identity files off the public disk. A public file is deleted only
 * after the private copy exists and has the same size.
 */
class MovePrivateIdentityFiles extends Command
{
    protected $signature = 'identity-files:move-private';

    protected $description = 'Move member NID documents, nominee photos, and notice attachments onto the private disk';

    public function handle(): int
    {
        $moved = 0;
        $already = 0;
        $missing = 0;
        $conflicts = 0;

        Member::query()
            ->whereNotNull('nid_document')
            ->where('nid_document', '!=', '')
            ->orderBy('id')
            ->each(function (Member $member) use (&$moved, &$already, &$missing, &$conflicts) {
                $this->move($member->nid_document, 'member '.$member->id.' NID', $moved, $already, $missing, $conflicts);
            });

        if (\Illuminate\Support\Facades\Schema::hasColumn('member_nominees', 'photo')) {
            MemberNominee::query()
                ->whereNotNull('photo')
                ->where('photo', '!=', '')
                ->orderBy('id')
                ->each(function (MemberNominee $nominee) use (&$moved, &$already, &$missing, &$conflicts) {
                    $this->move($nominee->photo, 'nominee '.$nominee->id.' photo', $moved, $already, $missing, $conflicts);
                });
        }

        Notice::query()
            ->whereNotNull('attachment')
            ->where('attachment', '!=', '')
            ->orderBy('id')
            ->each(function (Notice $notice) use (&$moved, &$already, &$missing, &$conflicts) {
                $this->move($notice->attachment, 'notice '.$notice->id.' attachment', $moved, $already, $missing, $conflicts);
            });

        $this->info("Moved {$moved}, already private {$already}, missing {$missing}, size conflicts {$conflicts}.");

        return $conflicts > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function move(
        string $path,
        string $label,
        int &$moved,
        int &$already,
        int &$missing,
        int &$conflicts
    ): void {
        $public = Storage::disk('public');
        $local = Storage::disk('local');

        $publicExists = $public->exists($path);
        $localExists = $local->exists($path);

        if ($localExists && !$publicExists) {
            $already++;

            return;
        }

        if (!$publicExists && !$localExists) {
            $this->warn("{$label}: file not found at {$path}");
            $missing++;

            return;
        }

        if ($localExists && $publicExists) {
            if ($local->size($path) === $public->size($path)) {
                $public->delete($path);
                $already++;

                return;
            }

            $this->error("{$label}: private and public copies differ in size. Public file kept.");
            $conflicts++;

            return;
        }

        $contents = $public->get($path);

        if ($contents === null) {
            $this->error("{$label}: could not read {$path}. Public file kept.");
            $conflicts++;

            return;
        }

        $local->put($path, $contents);

        if (!$local->exists($path) || $local->size($path) !== strlen($contents)) {
            if ($local->exists($path)) {
                $local->delete($path);
            }

            $this->error("{$label}: private copy failed. Public file kept.");
            $conflicts++;

            return;
        }

        $public->delete($path);
        $moved++;
    }
}
