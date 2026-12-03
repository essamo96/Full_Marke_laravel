<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Student;
use Carbon\Carbon;

class DeleteUnverifiedStudents extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'students:delete-unverified';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete students who have not verified their email within 24 hours';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $cutoff = Carbon::now()->subHours(24);
        
        // Abandoned signups never become real accounts: remove them for good
        // (a plain delete() would only archive them now that students soft-delete).
        $count = Student::withTrashed()
                        ->whereNull('email_verified_at')
                        ->where('created_at', '<', $cutoff)
                        ->forceDelete();
                        
        $this->info("Deleted {$count} unverified students.");
    }
}
