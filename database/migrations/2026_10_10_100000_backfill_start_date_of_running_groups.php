<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An empty groups.start_date now means "not started yet" (لم تبدأ بعد): a group
 * can be created and filled with students before its start date is known.
 *
 * Until now an empty start date only meant "nobody typed one in" for groups that
 * were already running. Give those groups the date they actually started — their
 * first attendance, or failing that the day they were created — so they keep
 * behaving as running groups instead of suddenly showing as not started.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('groups')->whereNull('start_date')->orderBy('id')->each(function ($group) {
            $firstLecture = DB::table('attendances')->where('group_id', $group->id)->min('date');

            DB::table('groups')->where('id', $group->id)->update([
                'start_date' => $firstLecture ?? substr((string) $group->created_at, 0, 10),
            ]);
        });
    }

    public function down(): void
    {
        // The backfilled dates cannot be told apart from typed-in ones.
    }
};
