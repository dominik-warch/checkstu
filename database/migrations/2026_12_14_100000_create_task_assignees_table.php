<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A task can belong to several people at once (one shared todo: whoever ticks it off, it's done
 * for all). Replaces tasks.default_assignee_id and task_occurrences.assignee_id; the task's
 * current assignee is carried over. No assignees = "Für alle", as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_assignees', function (Blueprint $table) {
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['task_id', 'user_id']);
            $table->index('user_id');
        });

        DB::table('task_assignees')->insertUsing(
            ['task_id', 'user_id'],
            DB::table('tasks')->whereNotNull('default_assignee_id')->select('id', 'default_assignee_id'),
        );

        Schema::table('task_occurrences', function (Blueprint $table) {
            $table->dropIndex(['assignee_id', 'due_date']);
            $table->dropForeign(['assignee_id']);
            $table->dropColumn('assignee_id');
        });
        $this->restorePartialIndex();

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['default_assignee_id']);
            $table->dropForeign(['default_assignee_id']);
            $table->dropColumn('default_assignee_id');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('default_assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('default_assignee_id');
        });

        Schema::table('task_occurrences', function (Blueprint $table) {
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['assignee_id', 'due_date']);
        });
        $this->restorePartialIndex();

        // Only one person fits back in; keep the lowest id.
        DB::statement('UPDATE tasks SET default_assignee_id = (SELECT MIN(user_id) FROM task_assignees WHERE task_assignees.task_id = tasks.id)');
        DB::statement('UPDATE task_occurrences SET assignee_id = (SELECT default_assignee_id FROM tasks WHERE tasks.id = task_occurrences.task_id)');

        Schema::dropIfExists('task_assignees');
    }

    /** SQLite's table rebuild for a dropped/added column loses the WHERE of this partial index. */
    private function restorePartialIndex(): void
    {
        DB::statement('DROP INDEX IF EXISTS task_occurrences_open_idx');
        DB::statement('CREATE INDEX task_occurrences_open_idx ON task_occurrences (due_date) WHERE completed_at IS NULL AND is_skipped = 0');
    }
};
