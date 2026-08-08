<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateScheduledTaskLogsTable extends Migration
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
            'task_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'command' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'output' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'executed_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('scheduled_task_logs', true);
    }

    public function down()
    {
        $this->forge->dropTable('scheduled_task_logs', true);
    }
}
