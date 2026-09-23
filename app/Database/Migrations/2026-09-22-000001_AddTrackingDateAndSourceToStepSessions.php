<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Phase 5 (steps/live tracking rework): step_sessions becomes the
 * historical/saved log of discrete, additive completed sessions (manual
 * entries via POST /api/steps/sessions, and finalized live-tracking
 * sessions). `tracking_date` is the local calendar date this session counts
 * toward (client-supplied where available, so activity near midnight is
 * attributed to the user's day rather than the server's UTC day) and
 * `source` records which write path produced the row, for auditability.
 *
 * Deliberately NOT a unique key on (user_id, tracking_date): multiple rows
 * per user per day are valid by design now (several distinct sessions can
 * happen in one day), so there is no "existing duplicates would break this
 * migration" risk to reconcile — see the implementation report for why a
 * single-row-per-day unique constraint was not used here.
 */
class AddTrackingDateAndSourceToStepSessions extends Migration
{
    public function up()
    {
        $this->forge->addColumn('step_sessions', [
            'tracking_date' => [
                'type'       => 'DATE',
                'null'       => true,
                'after'      => 'started_at',
            ],
            'source' => [
                'type'       => 'ENUM',
                'constraint' => ['manual', 'auto', 'live'],
                'null'       => false,
                'default'    => 'manual',
                'after'      => 'tracking_date',
            ],
        ]);

        // Backfill existing rows from their own started_at so historical
        // data keeps working with the new date-based queries immediately.
        $this->db->query('UPDATE step_sessions SET tracking_date = DATE(started_at) WHERE tracking_date IS NULL');

        $this->db->query('CREATE INDEX step_sessions_user_id_tracking_date ON step_sessions (user_id, tracking_date)');
    }

    public function down()
    {
        // Dropping the columns first (rather than dropping the index
        // explicitly beforehand) lets MySQL shrink/retarget the index on
        // its own; the user_id foreign key still needs *an* index on
        // user_id at every step, and doing this the other way around
        // ("DROP INDEX" while tracking_date still exists) fails with
        // "needed in a foreign key constraint" because our composite index
        // is currently the only one satisfying it.
        $this->forge->dropColumn('step_sessions', ['tracking_date', 'source']);
    }
}
