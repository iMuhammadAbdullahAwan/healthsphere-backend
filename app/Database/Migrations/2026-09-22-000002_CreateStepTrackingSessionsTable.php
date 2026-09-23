<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Phase 5 (steps/live tracking rework): the ephemeral "live tracking
 * session" entity, kept separate from step_sessions (the persisted/saved
 * daily log). A session starts 'active', receives live updates that only
 * apply to it (never to another session or to the saved log directly), and
 * is reconciled into step_sessions exactly once when finalized.
 *
 * `active_owner_id` implements a nullable partial-unique-index: it holds
 * this row's user_id while status='active' and is set back to NULL on
 * finalize. Because SQL unique indexes treat NULL as distinct from every
 * other NULL, a UNIQUE key on this single column enforces "at most one
 * active session per user" at the database level (two concurrent
 * "start tracking" requests for the same user race on this constraint;
 * the loser's insert fails and the caller falls back to reading the
 * winner's session — see StepTrackingSessionModel::startOrGetActive()),
 * while still allowing unlimited finalized (NULL) rows per user for history.
 */
class CreateStepTrackingSessionsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'user_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['active', 'finalized'],
                'null'       => false,
                'default'    => 'active',
            ],
            'tracking_date' => [
                'type' => 'DATE',
            ],
            'started_at' => [
                'type' => 'DATETIME',
            ],
            'last_update_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'steps' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'distance_km' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,3',
                'default'    => 0,
            ],
            'duration_seconds' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'calories' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'default'    => 0,
            ],
            'finalized_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'finalized_step_session_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'The step_sessions row this session was reconciled into',
            ],
            // NULL unless status='active', in which case it equals user_id.
            'active_owner_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'tracking_date']);
        $this->forge->addUniqueKey('active_owner_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('finalized_step_session_id', 'step_sessions', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('step_tracking_sessions');
    }

    public function down()
    {
        $this->forge->dropTable('step_tracking_sessions');
    }
}
