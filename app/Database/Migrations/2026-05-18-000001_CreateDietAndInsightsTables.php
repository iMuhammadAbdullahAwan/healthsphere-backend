<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateDietAndInsightsTables extends Migration
{
    public function up()
    {
        // 1. health_profiles table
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
            'age' => [
                'type'       => 'INT',
                'constraint' => 3,
                'null'       => true,
            ],
            'gender' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'other',
            ],
            'height' => [
                'type'       => 'FLOAT',
                'null'       => true, // in cm
            ],
            'weight' => [
                'type'       => 'FLOAT',
                'null'       => true, // in kg
            ],
            'bmi' => [
                'type'       => 'FLOAT',
                'null'       => true,
            ],
            'activity_level' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'default'    => 'moderate',
            ],
            'health_goals' => [
                'type'       => 'TEXT',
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
        $this->forge->addKey('user_id');
        $this->forge->createTable('health_profiles', true);

        // 2. diet_plans table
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
            'plan_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'start_date' => [
                'type' => 'DATE',
            ],
            'end_date' => [
                'type' => 'DATE',
            ],
            'calorie_target' => [
                'type'       => 'INT',
                'constraint' => 11,
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'default'    => 'active',
            ],
            'generated_by' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'default'    => 'AI',
            ],
            'meals_breakdown' => [
                'type' => 'TEXT',
                'null' => true,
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
        $this->forge->addKey('user_id');
        $this->forge->createTable('diet_plans', true);

        // 3. user_insights table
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
            'type' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'severity' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'default'    => 'info', // positive, warning, alert, info
            ],
            'message' => [
                'type'       => 'TEXT',
            ],
            'suggestion' => [
                'type'       => 'TEXT',
                'null'       => true,
            ],
            'is_read' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('user_id');
        $this->forge->createTable('user_insights', true);
    }

    public function down()
    {
        $this->forge->dropTable('health_profiles', true);
        $this->forge->dropTable('diet_plans', true);
        $this->forge->dropTable('user_insights', true);
    }
}
